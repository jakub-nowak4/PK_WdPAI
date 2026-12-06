<?php

declare(strict_types=1);

use App\Controller\AccountController;
use App\Controller\AdminController;
use App\Controller\AuctionController;
use App\Controller\BidApiController;
use App\Controller\CompanyController;
use App\Controller\DefaultController;
use App\Controller\ErrorController;
use App\Controller\LanguageController;
use App\Controller\SecurityController;
use App\Controller\UserApiController;
use App\Exception\HttpException;
use App\Database;
use App\Repository\AuctionImageRepository;
use App\Repository\AuctionRepository;
use App\Repository\BidRepository;
use App\Repository\BrandRepository;
use App\Repository\CompanyRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Request;
use App\Routing;
use App\Service\AuctionCreationService;
use App\Service\AuctionDeletionService;
use App\Service\AuctionDetailsService;
use App\Service\AuctionFormValidator;
use App\Service\AuctionListService;
use App\Service\AuctionStateService;
use App\Service\AuthService;
use App\Service\BidService;
use App\Service\CompanyPanelService;
use App\Service\CompanyReviewService;
use App\Service\CurrentUserProvider;
use App\Service\LanguageService;
use App\Service\MailService;
use App\Service\MyBidsService;
use App\Service\NotificationService;
use App\Service\OutbidNotifier;
use App\Service\Translator;
use App\Service\UploadService;
use App\Service\UserAdminService;
use App\Service\WelcomeMailService;
use App\Service\WonAuctionService;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$request = Request::fromGlobals();

// Sesja: konfigurowana raz tutaj (HttpOnly, SameSite=Lax, Secure na HTTPS).
// Secure zależy tylko od HTTPS widzianego przez PHP (Request::isSecure); nagłówka
// X-Forwarded-Proto nie ufamy, bo klient mógłby go podstawić.
// Ciasteczko sesyjne (lifetime 0) znika z zamknięciem przeglądarki, a po stronie
// serwera nieużywana sesja wygasa po 2 godzinach (gc_maxlifetime).
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', '7200');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $request->isSecure(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
// Sesję uruchamiamy, gdy przeglądarka przysłała ciasteczko sesji albo gdy to GET strony HTML.
// POST bez ciasteczka (np. z obcej strony) nie tworzy sesji i nie wysyła Set-Cookie, więc nie
// nadpisze ofierze ciasteczka. Bez sesji CSRF kończy się 403, a gość jest gościem (T-112).
if ($request->cookie(session_name()) !== null || $request->mayStartSession()) {
    session_start();
}

// Baza: Database łączy się leniwie. Serwisy z bazą to fabryki, wywoływane dopiero
// przy pierwszym kontrolerze, który ich potrzebuje (makiety i strony błędów nie łączą się z bazą).
$config = require dirname(__DIR__) . '/config.php';
$database = new Database($config['database']);

// Język: sesja -> ciasteczko -> pl. Zależności są tworzone tu i wstrzykiwane kontrolerom.
// Zapis users.locale zalogowanego idzie przez fabrykę, więc gość nie otwiera połączenia z bazą.
$languageService = new LanguageService(
    static fn (): UserRepository => new UserRepository($database->getConnection()),
);
$translator = new Translator(dirname(__DIR__) . '/lang', $languageService->resolve($request));

// Poczta: MailService łączy się z SMTP dopiero przy wysyłce, więc samo utworzenie obiektu nic nie kosztuje.
$mailer = new MailService(
    $config['mail']['host'],
    $config['mail']['port'],
    $config['mail']['from'],
    $config['mail']['fromName'],
);
$welcomeMail = new WelcomeMailService(
    $mailer,
    dirname(__DIR__) . '/lang',
    $config['app']['url'],
);

// Użytkownik dla layoutu: czyta bazę dopiero dla zalogowanego (getConnection(...) to tylko referencja).
$currentUserProvider = new CurrentUserProvider($database->getConnection(...));

$routing = new Routing([
    Translator::class => $translator,
    LanguageService::class => $languageService,
    CurrentUserProvider::class => $currentUserProvider,
    CompanyRepository::class => static fn (): CompanyRepository => new CompanyRepository($database->getConnection()),
    AuthService::class =>static fn (): AuthService => new AuthService(
        new UserRepository($database->getConnection()),
        new CompanyRepository($database->getConnection()),
        $database->getConnection(),
        $translator,
        $welcomeMail,
        new LoginAttemptRepository($database->getConnection()),
    ),
    AuctionListService::class => static fn (): AuctionListService => new AuctionListService(
        new AuctionRepository($database->getConnection()),
        new BrandRepository($database->getConnection()),
    ),
    AuctionDetailsService::class => static fn (): AuctionDetailsService => new AuctionDetailsService(
        new AuctionRepository($database->getConnection()),
        new AuctionImageRepository($database->getConnection()),
        new BidRepository($database->getConnection()),
    ),
    // Ekran "Aukcja wygrana": tylko odczyt wyniku ustawionego przez CRON (aukcja i zwycięska oferta).
    WonAuctionService::class => static fn (): WonAuctionService => new WonAuctionService(
        new AuctionRepository($database->getConnection()),
        new BidRepository($database->getConnection()),
    ),
    UserRepository::class => static fn (): UserRepository => new UserRepository($database->getConnection()),
    BrandRepository::class => static fn (): BrandRepository => new BrandRepository($database->getConnection()),
    // Dodanie aukcji: walidacja, zapis zdjęć do public/uploads/auctions/ i aukcja ze zdjęciami w jednej transakcji.
    AuctionCreationService::class => static fn (): AuctionCreationService => new AuctionCreationService(
        new AuctionFormValidator(new BrandRepository($database->getConnection()), $translator),
        new AuctionRepository($database->getConnection()),
        new AuctionImageRepository($database->getConnection()),
        new UploadService(__DIR__ . '/uploads', $translator),
        $database->getConnection(),
    ),
    // Usunięcie aukcji bez ofert: transakcja z blokadą aukcji, potem kasowanie plików zdjęć z public/uploads/auctions/.
    AuctionDeletionService::class => static fn (): AuctionDeletionService => new AuctionDeletionService(
        new AuctionRepository($database->getConnection()),
        new AuctionImageRepository($database->getConnection()),
        new BidRepository($database->getConnection()),
        new UploadService(__DIR__ . '/uploads', $translator),
        $database->getConnection(),
    ),
    // Panel firmy: aukcje firmy z widoku auction_summary (jedno zapytanie, bez N+1).
    CompanyPanelService::class => static fn (): CompanyPanelService => new CompanyPanelService(
        new AuctionRepository($database->getConnection()),
    ),
    // Oferta: BidService prowadzi transakcję na tym samym PDO, na którym działają repozytoria (docs/api.md 1.8).
    BidService::class => static fn (): BidService => new BidService(
        new AuctionRepository($database->getConnection()),
        new BidRepository($database->getConnection()),
        new CompanyRepository($database->getConnection()),
        new NotificationRepository($database->getConnection()),
        $database->getConnection(),
        $translator,
    ),
    // E-mail o przebiciu idzie po COMMIT oferty, w języku konta przebitego (users.locale).
    OutbidNotifier::class => static fn (): OutbidNotifier => new OutbidNotifier(
        $mailer,
        new UserRepository($database->getConnection()),
        new AuctionRepository($database->getConnection()),
        dirname(__DIR__) . '/lang',
        $config['app']['url'],
    ),
    MyBidsService::class => static fn (): MyBidsService => new MyBidsService(
        new BidRepository($database->getConnection()),
        new AuctionRepository($database->getConnection()),
    ),
    // Powiadomienia: lista 50 najnowszych z aukcjami (2 zapytania) i oznaczanie jako przeczytane.
    NotificationService::class => static fn (): NotificationService => new NotificationService(
        new NotificationRepository($database->getConnection()),
        new AuctionRepository($database->getConnection()),
    ),
    AuctionStateService::class => static fn (): AuctionStateService => new AuctionStateService(
        new AuctionDetailsService(
            new AuctionRepository($database->getConnection()),
            new AuctionImageRepository($database->getConnection()),
            new BidRepository($database->getConnection()),
        ),
        new BidRepository($database->getConnection()),
        new CompanyRepository($database->getConnection()),
        new NotificationRepository($database->getConnection()),
        $translator,
    ),
    CompanyReviewService::class => static fn (): CompanyReviewService => new CompanyReviewService(
        new CompanyRepository($database->getConnection()),
        new AuctionRepository($database->getConnection()),
        $database->getConnection(),
        $translator,
    ),
    // Konta dla administratora (GET/PATCH/DELETE /api/users): transakcja usuwania na tym samym PDO co repozytorium.
    UserAdminService::class => static fn (): UserAdminService => new UserAdminService(
        new UserRepository($database->getConnection()),
        $database->getConnection(),
        $translator,
    ),
]);

$routing->get('/auctions', AuctionController::class, 'index');
$routing->get('/auctions/{id}',AuctionController::class, 'show');
$routing->get('/auctions/{id}/won', AuctionController::class, 'won');
$routing->get('/my-bids', AccountController::class, 'myBids');
$routing->get('/notifications', AccountController::class, 'notifications');
$routing->get('/login',SecurityController::class, 'login');
$routing->get('/register', SecurityController::class, 'register');
$routing->get('/register/company', SecurityController::class, 'registerCompany');
$routing->get('/account/pending', AccountController::class, 'pending');
$routing->get('/company', CompanyController::class, 'index');
$routing->get('/company/auctions/new', CompanyController::class, 'create');
$routing->get('/company/auctions/{id}/delete', CompanyController::class, 'confirmDelete');
$routing->get('/admin', AdminController::class, 'index');
$routing->get('/admin/users', AdminController::class, 'users');
$routing->get('/', DefaultController::class, 'index');
// Polling co 3 s tylko czyta sesję (id i rola): router zwalnia jej blokadę przed połączeniem z bazą.
$routing->get('/api/auctions/{id}/state', BidApiController::class, 'state', releaseSession: true);
$routing->post('/api/auctions/{id}/bids', BidApiController::class, 'placeBid');
// Zarządzanie kontami przez Fetch API (docs/api.md 3.4): PATCH i DELETE tylko dla tras /api/*.
$routing->get('/api/users', UserApiController::class, 'index');
$routing->patch('/api/users/{id}/block', UserApiController::class, 'block');
$routing->delete('/api/users/{id}', UserApiController::class, 'delete');
$routing->post('/notifications/read', AccountController::class, 'readNotifications');
$routing->post('/company/auctions', CompanyController::class, 'store');
$routing->post('/company/auctions/{id}/delete', CompanyController::class, 'delete');
$routing->post('/admin/companies/{id}/approve', AdminController::class, 'approve');
$routing->post('/admin/companies/{id}/reject', AdminController::class, 'reject');
$routing->post('/register', SecurityController::class, 'register');
$routing->post('/register/company', SecurityController::class, 'registerCompany');
$routing->post('/login',SecurityController::class, 'login');
$routing->post('/logout', SecurityController::class, 'logout');
$routing->post('/language', LanguageController::class, 'change');

// Nieoczekiwany błąd (np. PDOException): jedna linia w logu, bez sesji, formularza i
// query (mogą zawierać hasła), potem ogólna odpowiedź 500 bez treści wyjątku.
// handleServerError() nie dotyka bazy, więc nie rzuca dalej (brak pętli).
$failWithServerError = static function (\Throwable $exception) use ($request, $translator): void {
    error_log(sprintf(
        'Unhandled %s: %s in %s:%d [%s %s]',
        $exception::class,
        preg_replace('/\s+/', ' ', $exception->getMessage()),
        $exception->getFile(),
        $exception->getLine(),
        $request->method(),
        $request->path(),
    ));

    if (!headers_sent()) {
        (new ErrorController($translator))->handleServerError($request);
    }
};

try {
    $routing->dispatch($request);
} catch (HttpException $exception) {
    // Wyjątek z catch nie trafia do sąsiedniego catch (\Throwable), więc render strony
    // błędu (np. layout czytający bazę zalogowanego) ma własny try/catch.
    try {
        (new ErrorController($translator, $currentUserProvider))->handle($exception, $request);
    } catch (\Throwable $inner) {
        $failWithServerError($inner);
    }
} catch (\Throwable $exception) {
    $failWithServerError($exception);
}
