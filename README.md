# MotoBid

Platforma aukcji samochodów sprowadzanych z zagranicy, z ceną i czasem do końca aktualizowanymi na żywo.
Projekt indywidualny z przedmiotu Projektowanie Aplikacji Internetowych (Politechnika Krakowska):
PHP 8.3 bez frameworka, własny MVC, PostgreSQL, Docker Compose.

## Problem

Kupujący auta sprowadzane z zagranicy muszą dziś śledzić oferty na wielu stronach i licytować bez pewności,
że widzą aktualną cenę. MotoBid zbiera aukcje zweryfikowanych firm w jednym miejscu i pokazuje cenę oraz czas
do końca na żywo, a serwer pilnuje uczciwości licytacji: koniec aukcji liczy czas serwera, oferta jest
zapisywana w transakcji z blokadą wiersza, a oferta w ostatnich 30 sekundach przedłuża aukcję.

W serwisie są trzy role zapisane w bazie:

- **kupujący** (`BUYER`): przegląda aukcje, licytuje, widzi swoje oferty, powiadomienia i wygrane;
- **firma** (`DEALER`): wystawia auta i zarządza swoimi aukcjami; konto działa dopiero po zatwierdzeniu
  przez administratora;
- **administrator** (`ADMIN`): zatwierdza i odrzuca konta firm.

Gość może przeglądać aukcje, ale żeby licytować, musi się zalogować.

## Funkcje

Stan na gałęzi `main`.

| Obszar | Co robi | Stan |
|---|---|---|
| Lista aukcji | `/` i `/auctions`: aukcje aktywne i zaplanowane z bazy, wyszukiwanie po frazie, filtr marki i ceny maksymalnej, sortowanie, 12 aukcji na stronę; filtry w adresie (`/auctions?brand=bmw&sort=ending`) | działa |
| Szczegóły aukcji | zdjęcia, dane auta, aktualna cena, minimalna kolejna oferta, historia ofert, odliczanie do końca | działa |
| Konta | rejestracja kupującego, rejestracja firmy (konto i firma w jednej transakcji), logowanie, wylogowanie (`POST` z tokenem CSRF), e-mail powitalny | działa |
| Licytacja na żywo | Fetch API: odpytywanie stanu aukcji co 3 s i składanie oferty bez przeładowania strony; oferta w transakcji z `SELECT ... FOR UPDATE`, czas serwera, przedłużenie o 30 s przy ofercie w końcówce | działa |
| Przebicie | powiadomienie w serwisie (w transakcji oferty) i e-mail do przebitego | działa |
| Moje oferty | oferty kupującego z filtrem statusu: prowadzisz, przebity, wygrana, przegrana | działa |
| Aukcja wygrana | ekran wyniku tylko dla zwycięzcy aukcji zamkniętej przez CRON | działa |
| Powiadomienia | 50 najnowszych powiadomień, oznaczanie wszystkich jako przeczytane | działa |
| Panel firmy | lista aukcji firmy, dodanie aukcji z 1–8 zdjęciami (rozmiar, rzeczywisty MIME, rozszerzenie, losowa nazwa, w bazie tylko ścieżka), usunięcie aukcji bez ofert (z ofertami: 403) | działa |
| Panel administratora | lista firm według statusu, zatwierdzanie i odrzucanie (decyzja w transakcji, ponowna decyzja: 409) | działa |
| CRON | co minutę zamyka aukcje po czasie, ustala zwycięzcę, tworzy powiadomienia i wysyła e-mail „Wygrałeś” (opis niżej) | działa |
| Język | przełącznik PL/EN, teksty i komunikaty walidacji z `lang/pl.php` i `lang/en.php` | działa |
| Motyw | przełącznik jasny/ciemny (`data-theme` na `<html>`, zapis w `localStorage`, skrypt w `<head>` bez migania) | działa; opcja „systemowy” w toku (T-091) |
| Strony błędów | 400, 403, 404 i 500 jako strony HTML, a dla `/api/*` jako JSON | działa |
| Zarządzanie kontami | administrator blokuje i usuwa konta przez Fetch API (`/admin/users`, `PATCH`/`DELETE /api/users/{id}`) | w toku (T-093–T-097) |
| Bezpieczeństwo | limit nieudanych prób logowania (T-098), HTTPS lokalnie (T-099), tabela Security Bingo (T-053) | w toku |
| Jakość i wdrożenie | testy jednostkowe (PHPUnit), raport WCAG, zrzuty ekranu, wdrożenie na serwer | w toku |

## Tech stack

| Warstwa | Technologie |
|---|---|
| Backend | PHP 8.3 (PHP-FPM), własny MVC, Composer (autoload PSR-4) |
| Frontend | HTML, CSS (zmienne CSS, Flexbox/Grid, mobile first), JavaScript bez frameworka (moduły, Fetch API) |
| Serwer HTTP | Nginx |
| Baza danych | PostgreSQL 18 (PDO, zapytania parametryzowane) |
| Poczta | własny klient SMTP (`App\Service\MailService`), lokalnie Mailpit |
| Zadania cykliczne | usługa `cron` (BusyBox `crond`) |
| Konteneryzacja | Docker Compose |

## Szybki start

```bash
git clone https://github.com/jakub-nowak4/PK_WdPAI.git
cd PK_WdPAI
cp .env.example .env
docker compose up --build -d
docker compose exec php composer install
```

Adresy usług (porty domyślne z `.env.example`):

| Usługa | Adres |
|---|---|
| Aplikacja (`server`) | http://localhost:8080 (`APP_PORT`) |
| Mailpit, podgląd poczty | http://localhost:8025 (`MAILPIT_PORT`) |
| pgAdmin | http://localhost:5050 (`PGADMIN_PORT`) |
| PostgreSQL z hosta | `localhost:5433` (`POSTGRES_PORT`); w sieci Dockera `db:5432` |

Katalog `vendor/` nie jest w repozytorium, więc na czystym klonie `composer install` jest
potrzebny do wygenerowania autoloadera.

Kod projektu jest montowany jako bind mount, dlatego zmiany lokalnych plików są
widoczne w kontenerach bez przebudowy obrazów. Dane PostgreSQL przechowuje named volume
`<projekt>_app` (np. `pk_wdpai_app` dla katalogu `PK_WdPAI`), więc nie giną po usunięciu kontenera.

Nazwy wolumenu i sieci nie są już sztywne (`name: app`), więc Compose nadaje im prefiks nazwy
projektu (katalogu lub opcji `-p`). Po tej zmianie stary wolumen `app` przestaje być używany,
a nowy startuje pusty, więc wykonają się `01-schema.sql` i `02-demo-data.sql`. Stary wolumen
można usunąć ręcznie (`docker volume rm app`) po sprawdzeniu, że nie jest już potrzebny.

## Konta demo

Schemat (`docker/db/01-schema.sql`) i dane demo (`docker/db/02-demo-data.sql`) ładują się
automatycznie przy pierwszym starcie pustego wolumenu bazy. Dane są fikcyjne (adresy `@example.com`).
Aby wczytać je od nowa: `docker compose down -v`, potem `docker compose up --build -d`.

| E-mail | Rola | Hasło | Uwagi |
|---|---|---|---|
| `admin@example.com` | ADMIN | `Admin123!` | zatwierdza konta firm |
| `firma1@example.com` | DEALER (firma) | `Firma123!` | firma zatwierdzona, właściciel wszystkich aukcji demo |
| `firma2@example.com` | DEALER (firma) | `Firma123!` | konto czeka na zatwierdzenie |
| `kupujacy1@example.com` | BUYER | `Kupuj123!` | język PL |
| `kupujacy2@example.com` | BUYER | `Kupuj123!` | język PL |
| `kupujacy3@example.com` | BUYER | `Kupuj123!` | język EN |

Hasła są zapisane w bazie wyłącznie jako hashe bcrypt. Dane demo zawierają 10 aukcji: 2 zaplanowane,
5 aktywnych (w tym jedna bez ofert), 3 zakończone (ze zwycięzcą, z przedłużeniem anty-snipingiem
i bez ofert) oraz przykładowe powiadomienia. Czasy są liczone względem momentu importu, więc aukcje
aktywne kończą się po kilku dniach od pierwszego startu bazy.

## CRON: zamykanie aukcji

Aukcja po czasie musi zostać zamknięta, a zwycięzca ustalony. Robi to skrypt `bin/close-auctions.php`
(klasa `App\Service\AuctionCloser`), uruchamiany co minutę przez usługę `cron` z `docker-compose.yaml`.
Harmonogram jest w `docker/cron/crontab`:

```text
* * * * * cd /app && /usr/local/bin/php bin/close-auctions.php >> /proc/1/fd/1 2>&1
```

Co robi jeden przebieg:

1. Wybiera aukcje, które nie są zakończone i mają `ends_at <= now()` (czas bazy, nie przeglądarki).
2. Każdą zamyka w osobnej transakcji: `SELECT ... FOR UPDATE` na aukcji, ponowne sprawdzenie czasu pod
   blokadą (oferta w ostatnich 30 s mogła ją przedłużyć), `status = 'ended'`, `closed_at` i `winning_bid_id`
   (najwyższa oferta; `NULL`, gdy ofert nie było).
3. W tej samej transakcji tworzy powiadomienia: `won` dla zwycięzcy, `auction_ended` dla pozostałych
   licytujących i dla firmy-właściciela.
4. Po zatwierdzeniu transakcji wysyła zwycięzcy e-mail „Wygrałeś" (Mailpit). Błąd poczty nie cofa wyniku:
   w logu jest linia `mail=failed type=won ...`.
5. Aktywuje aukcje zaplanowane, których `starts_at` już minął (inaczej nie przyjmą ofert).

Skrypt jest idempotentny: zakończone aukcje nie są wybierane, powiadomienia powstają przez
`INSERT ... ON CONFLICT DO NOTHING`, a e-mail idzie tylko wtedy, gdy powiadomienie `won` powstało teraz.
Dwa równoległe przebiegi nie zdublują wyniku (blokada wiersza). Błąd jednej aukcji nie blokuje pozostałych;
kod wyjścia to 0 (sukces), 1 (błąd przy części aukcji, spróbuje następny przebieg) albo 2 (błąd krytyczny,
np. baza niedostępna).

Log (jedna linia na zdarzenie, czas ISO 8601) trafia do logów kontenera:

```bash
docker compose logs -f cron
# [2026-11-26T15:01:00+01:00] INFO auction=closed id=8 winnerId=6 winningBidId=11 finalPrice=7250000
# [2026-11-26T15:01:00+01:00] INFO run=done closed=1 withWinner=1 skipped=0 failed=0 activated=0 mailsSent=1 mailsFailed=0
```

Jak sprawdzić ręcznie (zamiast czekać na koniec aukcji demo, przesuwamy ją w przeszłość; stos musi działać):

```bash
# 1. Przesuń aukcję "Mercedes-Benz C 220 d AMG Line" o 2 dni wstecz (start, koniec i koniec pierwotny razem).
docker compose exec db psql -U app -d app -c "UPDATE auctions SET starts_at = starts_at - INTERVAL '2 days', original_ends_at = original_ends_at - INTERVAL '2 days', ends_at = ends_at - INTERVAL '2 days' WHERE title = 'Mercedes-Benz C 220 d AMG Line';"
# 2. Uruchom skrypt ręcznie (albo poczekaj minutę na cron).
docker compose exec php php bin/close-auctions.php
# 3. Wynik: status ended, zwycięzca i powiadomienia.
docker compose exec db psql -U app -d app -c "SELECT id, status, closed_at, winning_bid_id FROM auctions WHERE title LIKE 'Mercedes%';"
docker compose exec db psql -U app -d app -c "SELECT u.email, n.type FROM notifications n JOIN users u ON u.id = n.user_id JOIN auctions a ON a.id = n.auction_id WHERE a.title LIKE 'Mercedes%' ORDER BY n.id;"
# 4. Idempotencja: drugie uruchomienie nic nie zmienia (closed=0), a w Mailpit (http://localhost:8025) jest jeden e-mail.
docker compose exec php php bin/close-auctions.php
```

Oczekiwany wynik: zwycięzca `kupujacy3@example.com` (powiadomienie `won`, e-mail w Mailpit), `kupujacy2@example.com`
i `firma1@example.com` dostają `auction_ended`. Zaplanowaną aukcję (np. „BMW 320d Touring xDrive") aktywujesz, ustawiając
`starts_at = now() - INTERVAL '1 hour'` i uruchamiając skrypt (`activated=1`). Cron na hoście bez usługi `cron` działa tak samo:
`* * * * * cd /ścieżka/do/projektu && docker compose exec -T php php bin/close-auctions.php`.

## Architektura

Modularny monolit we własnym MVC, bez frameworka. Każde żądanie przechodzi tę samą drogę:

```mermaid
flowchart LR
    B[Przeglądarka] --> N[Nginx]
    N --> I["public/index.php<br/>sesja, język, zależności, trasy"]
    I --> R["Routing<br/>metoda + ścieżka, regex, 400/404"]
    R --> C["Kontroler<br/>wejście, 401/403, CSRF"]
    C --> S["Serwis<br/>reguły, transakcje"]
    S --> P["Repozytorium<br/>SQL przez PDO"]
    P --> D[(PostgreSQL)]
    C --> V["Widok HTML<br/>layout + szablon"]
    C --> J["JSON<br/>/api/*"]
    S --> M["MailService<br/>SMTP, Mailpit"]
    T["cron: bin/close-auctions.php"] --> S
```

Nginx wykonuje PHP wyłącznie przez `public/index.php`. Front controller uruchamia sesję, ustala język,
składa zależności (serwisy korzystające z bazy są leniwymi fabrykami, więc strona bez bazy nie otwiera
połączenia) i przekazuje żądanie do routera. Router dopasowuje metodę i ścieżkę z białej listy tras,
waliduje parametr `{id}` i wywołuje akcję kontrolera. Kontroler jest cienki: sprawdza logowanie, rolę i token
CSRF, woła serwis i wybiera widok albo odpowiedź JSON. Logika i transakcje są w serwisach, a cały SQL
w repozytoriach. Wyjątki `HttpException` zamienia na strony błędów `ErrorController`, a każdy inny wyjątek
kończy się odpowiedzią 500 bez szczegółów (szczegóły tylko w logu).

| Warstwa | Katalog | Namespace | Odpowiedzialność |
|---|---|---|---|
| Front controller | `public/index.php` | – | sesja (HttpOnly, SameSite=Lax), składanie zależności, rejestracja tras, obsługa wyjątków |
| Router | `src/Routing.php` | `App` | metoda HTTP + ścieżka → regex; `{id}` tylko `^[1-9][0-9]{0,9}$` i ≤ 2147483647 (inaczej 400); brak trasy 404 |
| Żądanie | `src/Request.php` | `App` | niezmienny obiekt żądania: query, POST, pliki, nagłówki, ciasteczka, ciało JSON |
| Kontrolery | `src/controllers/` | `App\Controller` | wejście, logowanie i rola (401/403), CSRF, wywołanie serwisu, widok lub JSON |
| Serwisy | `src/services/` | `App\Service` | reguły biznesowe i transakcje (`BidService`, `AuthService`, `AuctionCreationService`, `AuctionDeletionService`, `CompanyReviewService`, `AuctionCloser`), poczta, upload, tłumaczenia |
| Repozytoria | `src/repositories/` | `App\Repository` | cały SQL (PDO, zapytania parametryzowane), mapowanie wierszy na modele |
| Modele | `src/models/` | `App\Model` | encje, value objecty (`Money`) i enumy (`Role`, `AuctionStatus`), bez SQL |
| Wyjątki | `src/Exception/` | `App\Exception` | `HttpException` (400/401/403/404), `ValidationException` (422), `BidException`, `MailException` |
| Pomocnicze | `src/Support/` | `App\Support` | strefa czasu aplikacji (`LocalTime`) |
| Połączenie i konfiguracja | `src/Database.php`, `config.php` | `App` | jedno leniwe połączenie PDO; ustawienia ze zmiennych środowiskowych |
| Widoki | `public/views/` | – | szablony `*.html.php` wstawiane do `layout.html.php`, wspólne części w `partials/` |
| Style i skrypty | `public/css/`, `public/js/` | – | tokeny motywu w zmiennych CSS; moduły licytacji w `public/js/bidding/` |
| Tłumaczenia | `lang/` | – | `pl.php`, `en.php` |
| Skrypty CLI | `bin/` | – | `close-auctions.php` dla CRON |
| Docker i baza | `docker/`, `docker-compose.yaml` | – | obrazy Nginx, PHP, PostgreSQL; `docker/db/01-schema.sql` i `02-demo-data.sql` |

Lokalne wartości konfiguracyjne są w `.env` (poza repozytorium); bezpieczny szablon to `.env.example`.

## Routing i API

Trasy są białą listą w `public/index.php` (`$routing->get(...)`, `$routing->post(...)`); nazwy kontrolera
nigdy nie bierzemy z adresu. Router obsługuje `GET` i `POST` i dopasowuje ścieżkę w dwóch krokach:
najpierw kształt (każdy `{parametr}` to jeden segment, wyrażenie regularne budowane z wzorca trasy),
potem wartość parametru (`{id}`: `^[1-9][0-9]{0,9}$` i ≤ 2147483647, czyli zakres `INTEGER` w PostgreSQL).
Trasy statyczne są rejestrowane przed trasami z parametrem. Każdy `POST` wymaga tokenu CSRF
(pole `csrfToken` w formularzu albo nagłówek `X-CSRF-Token` w Fetch API), a po sukcesie przekierowuje
kodem 303 (Post/Redirect/Get).

### Kody błędów

| Kod | Kiedy | Przykład |
|---|---|---|
| 400 | zły format parametru ścieżki lub query, niepoprawny UTF-8 albo JSON, nieobsługiwany język | `/auctions/abc`, `/auctions/0`, `/auctions/007`, `/auctions?sort=cheap` |
| 401 | brak zalogowania; w HTML przekierowanie 303 na `/login`, w API JSON `login_required`; nieudane logowanie to formularz z kodem 401 | `/my-bids` jako gość, `POST /api/auctions/1/bids` bez sesji |
| 403 | zalogowany bez prawa, zły lub brak tokenu CSRF, firma niezatwierdzona, usunięcie aukcji z ofertami | `/admin` jako kupujący, `/company` dla firmy czekającej na zatwierdzenie |
| 404 | nieznany adres, zła metoda dla istniejącej ścieżki albo nieistniejący zasób | `/aukcje`, `/auctions/5/foo`, `GET /logout`, `/auctions/999999` |
| 409 | konflikt ze stanem: aukcja nieaktywna, już prowadzisz, firma już rozpatrzona, zajęty e-mail | drugie zatwierdzenie tej samej firmy |
| 422 | poprawny format, ale złamane reguły: za niska oferta, za krótkie hasło, zły plik zdjęcia | oferta poniżej minimalnej |
| 500 | nieoczekiwany wyjątek; szczegóły tylko w logu | – |

### Lista aukcji: parametry query

Filtry żyją w adresie, więc wynik można zapisać i udostępnić, np. `/auctions?brand=bmw&sort=ending`
albo `/auctions?q=bmw+530d&brand=bmw&priceMax=80000&sort=ending&page=2`.

| Parametr | Format | Domyślnie | Znaczenie |
|---|---|---|---|
| `q` | tekst do 100 znaków | brak filtra | fraza w tytule lub marce, każde słowo musi pasować |
| `brand` | `^[a-z0-9-]{1,40}$` | brak filtra | marka ze słownika `brands` (np. `bmw`, `mercedes-benz`) |
| `priceMax` | liczba całkowita 1…100000000 (zł) | brak filtra | aktualna cena nie wyższa niż podana |
| `sort` | `ending`, `newest`, `price_asc`, `price_desc` | `ending` | kolejność: najbliższy koniec, najnowsze, cena rosnąco, cena malejąco |
| `page` | liczba całkowita 1…1000 | `1` | strona (12 aukcji) |

Zły format parametru daje 400, pusty parametr oznacza brak filtra, a brak wyników to 200 z pustą listą.

### Trasy HTML

| Metoda | Ścieżka | Kontroler::akcja | Dostęp | Kody |
|---|---|---|---|---|
| GET | `/` | `DefaultController::index` | publiczny | 200 |
| GET | `/auctions` | `AuctionController::index` | publiczny | 200, 400 |
| GET | `/auctions/{id}` | `AuctionController::show` | publiczny | 200, 400, 404 |
| GET | `/auctions/{id}/won` | `AuctionController::won` | zwycięzca aukcji | 200, 303, 400, 403, 404 |
| GET, POST | `/login` | `SecurityController::login` | gość | 200, 303, 401, 403, 422 |
| POST | `/logout` | `SecurityController::logout` | zalogowany | 303, 403 |
| GET, POST | `/register` | `SecurityController::register` | gość | 200, 303, 403, 409, 422 |
| GET, POST | `/register/company` | `SecurityController::registerCompany` | gość | 200, 303, 403, 409, 422 |
| GET | `/account/pending` | `AccountController::pending` | firma | 200, 303, 403 |
| GET | `/my-bids?status=` | `AccountController::myBids` | kupujący | 200, 303, 400, 403 |
| GET | `/notifications` | `AccountController::notifications` | zalogowany | 200, 303 |
| POST | `/notifications/read` | `AccountController::readNotifications` | zalogowany | 303, 403 |
| GET | `/company` | `CompanyController::index` | firma zatwierdzona | 200, 303, 403 |
| GET | `/company/auctions/new` | `CompanyController::create` | firma zatwierdzona | 200, 303, 403 |
| POST | `/company/auctions` | `CompanyController::store` | firma zatwierdzona | 303, 403, 422 |
| GET | `/company/auctions/{id}/delete` | `CompanyController::confirmDelete` | firma-właściciel | 200, 303, 400, 403, 404 |
| POST | `/company/auctions/{id}/delete` | `CompanyController::delete` | firma-właściciel | 303, 400, 403, 404 |
| GET | `/admin?status=` | `AdminController::index` | administrator | 200, 303, 400, 403 |
| POST | `/admin/companies/{id}/approve` | `AdminController::approve` | administrator | 303, 400, 403, 404, 409 |
| POST | `/admin/companies/{id}/reject` | `AdminController::reject` | administrator | 303, 400, 403, 404, 409 |
| POST | `/language` | `LanguageController::change` | publiczny | 303, 400, 403 |
| dowolna | nieznany adres | `ErrorController::handle` | publiczny | 404 |

Kod 303 na trasach chronionych to przekierowanie gościa na `/login`; na trasach `POST` to przekierowanie po sukcesie.

### Endpointy JSON (Fetch API)

| Metoda | Ścieżka | Kontroler::akcja | Dostęp | Kody |
|---|---|---|---|---|
| GET | `/api/auctions/{id}/state` | `BidApiController::state` | publiczny | 200, 400, 404 |
| POST | `/api/auctions/{id}/bids` | `BidApiController::placeBid` | kupujący | 201, 400, 401, 403, 404, 409, 422 |

`GET /api/auctions/{id}/state` zwraca stan aukcji odpytywany co 3 s (cena, liczba ofert, czas do końca
liczony przez serwer, ostatnie oferty i stan oglądającego; przykład skrócony):

```json
{
  "auction": { "id": 42, "status": "active", "currentPrice": 4550000, "currentPriceFormatted": "45 500 zł",
               "minNextBid": 4600000, "bidCount": 7, "endsAt": "2026-11-20T18:00:30+01:00",
               "secondsLeft": 754, "extended": true },
  "serverTime": "2026-11-20T17:47:56+01:00",
  "recentBids": [ { "amount": 4550000, "bidder": "Licytujący 3", "isYou": false } ],
  "viewer": { "loggedIn": true, "role": "BUYER", "status": "outbid", "canBid": true }
}
```

`POST /api/auctions/{id}/bids` przyjmuje `{"amount": 4600000}` (kwota w groszach) z nagłówkiem `X-CSRF-Token`
i odpowiada 201 z ofertą, komunikatem i nowym stanem (nagłówek `Location: /api/auctions/{id}/state`).
Błąd ma zawsze ten sam kształt; przy 409 i 422 dochodzi aktualny `state`, żeby JS od razu odświeżył cenę.
Przykład 422 (skrócony):

```json
{ "error": { "code": "bid_too_low", "message": "Oferta jest za niska. Minimalna oferta: 46 000 zł.",
             "field": "amount", "details": { "minNextBid": 4600000 } },
  "state": { "auction": { "currentPrice": 4550000 } } }
```

Kody błędów oferty: 400 `invalid_id` / `invalid_json`, 401 `login_required`, 403 `csrf_invalid` /
`forbidden_role` / `own_auction`, 404 `auction_not_found`, 409 `auction_not_active` / `already_leading`,
422 `amount_invalid` / `bid_too_low`. Nieznana ścieżka `/api/*` daje 404 `not_found` w JSON.

## Model danych (ERD)

Diagram odpowiada schematowi z `docker/db/01-schema.sql`. Kwoty są w groszach (`BIGINT`), czasy jako `TIMESTAMPTZ`,
statusy jako `VARCHAR` z `CHECK`. Opis relacji zawiera akcję `ON DELETE` klucza obcego.

```mermaid
erDiagram
    users ||--o| companies : "konto firmy 1:1, CASCADE"
    users |o--o{ companies : "rozpatruje, reviewed_by SET NULL"
    brands ||--o{ auctions : "marka, RESTRICT"
    companies ||--o{ auctions : "wystawia, RESTRICT"
    auctions ||--o{ auction_images : "zdjęcia, CASCADE"
    auctions ||--o{ bids : "oferty, RESTRICT"
    users ||--o{ bids : "składa, RESTRICT"
    auctions |o--o| bids : "zwycięska oferta, RESTRICT"
    users ||--o{ notifications : "dostaje, CASCADE"
    auctions ||--o{ notifications : "dotyczy, CASCADE"

    users {
        integer id PK "IDENTITY"
        varchar email UK "NOT NULL, max 254, UNIQUE LOWER(email)"
        varchar password_hash "NOT NULL, bcrypt"
        varchar name "NOT NULL, 2-60"
        varchar role "NOT NULL, BUYER DEALER ADMIN"
        char locale "NOT NULL, pl en"
        timestamptz created_at "NOT NULL"
    }

    companies {
        integer id PK "IDENTITY"
        integer user_id FK, UK "NOT NULL, users.id"
        varchar name "NOT NULL, 2-120"
        varchar city "NOT NULL, 2-80"
        varchar phone "NULL"
        varchar status "NOT NULL, pending approved rejected"
        integer reviewed_by FK "NULL, users.id (ADMIN)"
        timestamptz reviewed_at "NULL gdy pending"
        timestamptz created_at "NOT NULL"
    }

    brands {
        smallint id PK "IDENTITY"
        varchar name UK "NOT NULL"
        varchar slug UK "NOT NULL, a-z 0-9 -"
    }

    auctions {
        integer id PK "IDENTITY"
        integer company_id FK "NOT NULL, companies.id"
        smallint brand_id FK "NOT NULL, brands.id"
        varchar title "NOT NULL, 5-120"
        varchar model "NOT NULL, 1-60"
        smallint year "NOT NULL, 1950-2100"
        integer mileage_km "NOT NULL, 0-2000000"
        varchar fuel "NOT NULL, CHECK lista"
        varchar transmission "NOT NULL, manual automatic"
        char origin_country "NOT NULL, kod kraju z listy"
        char vin "NULL, 17 znaków"
        text description "NOT NULL, max 5000"
        bigint starting_price "NOT NULL, grosze"
        bigint min_increment "NOT NULL, grosze, 5 wartości"
        timestamptz starts_at "NOT NULL"
        timestamptz ends_at "NOT NULL, przesuwa anti-sniping"
        timestamptz original_ends_at "NOT NULL, koniec planowany"
        varchar status "NOT NULL, scheduled active ended"
        integer winning_bid_id FK "NULL, bids.id tej aukcji"
        timestamptz closed_at "NULL, ustawia CRON"
        timestamptz created_at "NOT NULL"
    }

    auction_images {
        integer id PK "IDENTITY"
        integer auction_id FK "NOT NULL, auctions.id"
        varchar path UK "NOT NULL, tylko ścieżka"
        smallint position "NOT NULL, 1-8, UNIQUE z auction_id"
        timestamptz created_at "NOT NULL"
    }

    bids {
        integer id PK "IDENTITY"
        integer auction_id FK "NOT NULL, auctions.id"
        integer user_id FK "NOT NULL, users.id"
        bigint amount "NOT NULL, grosze, UNIQUE z auction_id"
        timestamptz created_at "NOT NULL, clock_timestamp()"
    }

    notifications {
        integer id PK "IDENTITY"
        integer user_id FK "NOT NULL, users.id"
        integer auction_id FK "NOT NULL, auctions.id"
        varchar type "NOT NULL, outbid won auction_ended"
        timestamptz created_at "NOT NULL"
        timestamptz read_at "NULL = nieprzeczytane"
    }
```

| Relacja | Krotność | Klucz obcy | `ON DELETE` i uzasadnienie |
|---|---|---|---|
| `users` – `companies` | 1:1 (konto 0..1, firma dokładnie 1) | `companies.user_id` `UNIQUE` | CASCADE: profil firmy jest częścią konta |
| `users` (admin) – `companies` | 1:N, opcjonalna | `companies.reviewed_by` | SET NULL: usunięcie administratora nie blokuje firm |
| `companies` – `auctions` | 1:N | `auctions.company_id` | RESTRICT: firmy z aukcjami nie usuwamy |
| `brands` – `auctions` | 1:N | `auctions.brand_id` | RESTRICT: nie usuwamy marki używanej w aukcjach |
| `auctions` – `auction_images` | 1:N (do 8 zdjęć) | `auction_images.auction_id` | CASCADE: zdjęcie nie istnieje bez aukcji (pliki kasuje aplikacja po `COMMIT`) |
| `users` – `auctions` przez `bids` | N:M | `bids.user_id`, `bids.auction_id` | RESTRICT: aukcji z ofertami nie wolno usunąć (reguła biznesowa, 403 w aplikacji) |
| `auctions` – `bids` (zwycięzca) | 1:1 opcjonalna | złożony `(winning_bid_id, id)` → `bids(id, auction_id)` | RESTRICT: zwycięska oferta musi należeć do tej samej aukcji |
| `users` – `notifications` | 1:N | `notifications.user_id` | CASCADE: powiadomienia są częścią konta |
| `auctions` – `notifications` | 1:N | `notifications.auction_id` | CASCADE: powiadomienie o usuniętej aukcji nie ma sensu |

Aktualnej ceny nie przechowujemy: widok `auction_summary` liczy ją z najwyższej oferty (albo ceny wywoławczej)
razem z liczbą ofert, prowadzącym, minimalną kolejną ofertą i okładką. Z widoku korzystają lista, szczegóły
aukcji i panel firmy.

## Testy

Testy jednostkowe (PHPUnit, `tests/`) działają bez bazy danych, na atrapach i czystych klasach
(dotąd: router `App\Routing`, `App\Model\Money`, `Translator`, `AuctionFormValidator`,
`UploadService` (obrazy generowane w teście przez GD, katalog tymczasowy sprzątany w `tearDown()`),
`App\Request`, `BidRules` (pierwsza oferta, krok, granica `Money::MAX_GROSZE`, anti-sniping 31/30/0 s),
`BidService` (ścieżki sprzed transakcji: rola, blokada konta, zła kwota) oraz `AuthService`
(walidacja rejestracji kupującego i firmy oraz logowania przed dostępem do bazy; baza to SQLite bez tabel,
więc każde niepotrzebne zapytanie wywaliłoby test). Atrapy i fabryki modeli: `tests/Support/`. Po `composer install` uruchom:

```bash
docker compose run --rm --no-deps php vendor/bin/phpunit
```

### Testy scenariuszy i bezpieczeństwa (curl na działającej aplikacji)

Data: 2026-12-10. Osobny stos Compose na świeżej bazie demo (`docker compose -p motobid-t051 up -d server php db mailpit cron`,
porty 8091/5491/8092), każde konto ma własny plik cookie (`curl -b/-c`), token CSRF pobierany z `<meta name="csrf-token">`.
Wynik „OK” oznacza, że faktyczny kod i treść odpowiedzi zgadzają się z oczekiwanym.

| Scenariusz | Oczekiwane | Wynik |
|---|---|---|
| Gość na `/my-bids`, `/notifications`, `/company`, `/admin`, `/auctions/3/won` | 303 na `/login` | OK |
| Gość: `POST /api/auctions/9/bids` | 401 JSON `login_required` | OK |
| Złe hasło przy logowaniu | 401, jeden komunikat | OK |
| Kupujący na `/admin`, `/company`; firma na `/my-bids`, `/admin`; administrator na `/company`, `/notifications`; firma `pending` na `/company` | 403 | OK |
| `/auctions/abc`, `/0`, `/007`, `/99999999999`, `?sort=cheap`, `?page=0`, `?brand=BMW`, `?q=%FF`, `/api/auctions/abc/state` | 400 | OK |
| `/auctions/999999`, `/aukcje`, `/auctions/5/foo`, `GET /logout`, `PUT`/`DELETE`/`PATCH` na istniejącej trasie, `/api/nope` | 404 | OK |
| `/auctions/{id}/won`: zwycięzca / inny kupujący / aukcja trwająca / brak aukcji | 200 / 403 / 404 / 404 | OK |
| Oferta: za niska, `abc`, `1.5`, `0`, `-1`, `100000000001` | 422 `bid_too_low` / `amount_invalid` | OK |
| Oferta na aukcję zakończoną, zaplanowaną, nieistniejącą; prowadzący znów oferuje | 409 / 409 / 404 / 409 `already_leading` | OK |
| Oferta od firmy i administratora | 403 `forbidden_role` | OK |
| Własna aukcja kupującego | nie do sprawdzenia: właścicielem aukcji jest firma, kupujący nie może jej mieć (blokuje rola) | nie dotyczy |
| Anti-sniping: Golf kończy się za 20 s, oferta 55 000 zł | 201, `extended: true`, `ends_at - original_ends_at = 00:00:30` | OK |
| Dwie równoczesne oferty (kryterium 25): 6 rund, dwóch nieprowadzących kupujących wysyła tę samą kwotę naraz na aukcję 6 | w każdej rundzie jeden 201 i jeden 422 `bid_too_low`; zero zduplikowanych kwot; kwoty ściśle rosnące (`bool_and(amount > prev)` = `t`) | OK |
| To samo przy dwóch podwójnych kliknięciach tego samego użytkownika | 201 i 409 `already_leading`, jeden wiersz w bazie | OK |
| Przebity dostaje powiadomienie `outbid` | wiersz w `notifications` | OK |
| Usunięcie aukcji z ofertami (kryterium 22): GET i POST jako właściciel | 403 „Nie można usunąć aukcji, w której są oferty.”, aukcja zostaje | OK |
| Ten sam `DELETE FROM auctions` wprost w SQL | błąd `violates RESTRICT setting of foreign key constraint "bids_auction_fk"` | OK |
| Usunięcie aukcji bez ofert: GET / POST / drugi POST | 200 / 303 / 404; zdjęcia znikają z bazy i z dysku | OK |
| Usunięcie cudzej aukcji (zatwierdzona firma 2 na aukcji firmy 1), kupujący, brak tokenu | 403, aukcja nietknięta | OK |
| Zatwierdzanie firmy przez kupującego i przez firmę | 403, status firmy bez zmian | OK |
| CSRF: `POST` bez tokenu albo z tokenem z cudzej sesji: `/login`, `/register`, `/register/company`, `/logout`, `/language`, `/notifications/read`, `/company/auctions`, `/company/auctions/{id}/delete`, `/admin/companies/{id}/approve\|reject`; token tylko w query | 403 | OK |
| CSRF w API: oferta bez nagłówka `X-CSRF-Token` albo z cudzym | 403 `csrf_invalid` | OK |
| Upload: plik 6 MB, tekst z `.jpg`, PNG z `.jpg`, GIF, SVG ze skryptem, brak zdjęć | 422, brak plików na dysku, brak nowej aukcji | OK |
| Upload: poprawny JPEG, PNG oraz JPEG z doklejonym `<?php` i nazwa `shell.php.jpg` | 303; losowa nazwa `[0-9a-f]{32}.jpg\|png`; `Content-Type: image/jpeg`, `nosniff`; `/uploads/auctions/test.php` 404 | OK (plik z doklejonym kodem jest prawdziwym obrazem; PHP się nie wykonuje) |
| XSS: imię `<img src=x onerror=...>` w rejestracji, tytuł i opis aukcji (`<script>`), `?q=`, formularz po błędzie, `?next=` | zawsze `&lt;`, zero surowych znaczników w `/auctions`, szczegółach, panelu firmy, ekranie usuwania, nagłówku | OK |
| SQL injection: `?q=' OR 1=1--`, `'; DROP TABLE bids;--`, `UNION SELECT`, `brand=bmw'`, `sort=price_asc;DROP`, `priceMax=1 OR 1=1`, `/auctions/1%20OR%201=1`, `status=x'`, logowanie `' OR '1'='1` | 200 bez wyników (`q`) lub 400 / 422; tabela `bids` nietknięta (19 wierszy przed seriami ofert) | OK |
| Mass assignment: `role=ADMIN` w rejestracji; `companyId`, `status`, `winning_bid_id` w formularzu aukcji | rola `BUYER`; aukcja firmy z sesji, `active`, bez zwycięzcy | OK |
| IDOR: `/won` cudzej aukcji, cudze powiadomienia, cudze usuwanie | 403 / tylko własne / 403 | OK |
| Pliki poza `public/`: `/.env`, `/config.php`, `/composer.json`, `/vendor/autoload.php`, `/src/Routing.php`, `/.git/config`, `/index.php`, `/uploads/`, `..%2f` | 403, 404 lub 400, brak treści | OK |
| Otwarty redirect: `back` i `next` = `//evil.com`, `/\evil.com`, `https://evil.com` | zawsze lokalny adres (`/` lub `/auctions`) | OK |
| Fiksacja sesji: `Cookie: PHPSESSID=atakujacy123` | serwer wystawia nowy identyfikator | OK |
| Nagłówki: `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, CSP, `HttpOnly; SameSite=Lax`, brak wersji nginx i `X-Powered-By` | obecne | OK |
| Hasła: `$2y$10$` w bazie, brak wartości hasła w formularzu po błędzie, brak haseł w logach | jak obok | OK |
| Wylogowanie `POST /logout` i stary plik cookie | 303 na `/`, potem `/my-bids` 303 na `/login`; strony chronione mają `Cache-Control: no-store` | OK |
| Błąd 500 (zatrzymana baza): `/auctions`, `/my-bids`, `/api/auctions/8/state` | 500 bez PDO, SQLSTATE, ścieżek i stosu w treści; szczegóły tylko w logu | OK |

Czego nie sprawdzono tym zestawem: limitu prób logowania i HTTPS (jeszcze nie istnieją), zachowania przeglądarki
(przycisk „Wstecz”, wykonanie skryptów w DOM), awarii Mailpit i rejestracji firmy.

## Zasady developmentu

- Branch dla każdej funkcji.
- Małe, logiczne commity.
- Sekrety wyłącznie w .env.

## Raport WCAG

Audyt dostępności (WCAG 2.1/2.2 AA) wykonany 10.12.2026 narzędziem **axe-core 4.10.2** uruchomionym w Chrome
na lokalnej aplikacji (`http://localhost:18052`, dane demo, język PL). Reguły: tagi `wcag2a`, `wcag2aa`, `wcag21a`,
`wcag21aa`, `wcag22aa` oraz `best-practice`. Każdy widok sprawdzono w motywie jasnym i ciemnym (przełącznik motywu
w nagłówku; po przełączeniu odczekano 1,2 s na zakończenie przejść CSS). Lighthouse nie był użyty (brak Node.js
w środowisku testowym). axe-core został wstrzyknięty na czas audytu jako tymczasowy plik lokalny (CDN blokuje
Content-Security-Policy aplikacji); plik nie jest w repozytorium.

| Widok | Rola | Jasny: naruszenia | Ciemny: naruszenia | Do ręcznej oceny (axe `incomplete`) | Zrzuty |
|---|---|---|---|---|---|
| `/auctions` (lista) | gość/admin | 0 (49 reguł zaliczonych) | 0 | 0 | [jasny](readme-assets/wcag/auctions-list-light.jpg), [ciemny](readme-assets/wcag/auctions-list-dark.jpg) |
| `/auctions/1` (szczegóły) | gość/admin | 0 (44) | 0 | 0 | [jasny](readme-assets/wcag/auction-details-light.jpg), [ciemny](readme-assets/wcag/auction-details-dark.jpg) |
| `/login` | gość | 0 (43) | 0 | 1 (strzałka `aria-hidden`, fałszywy alarm) | [jasny](readme-assets/wcag/login-light.jpg), [ciemny](readme-assets/wcag/login-dark.jpg) |
| `/register` | gość | 0 (44) | 0 | 1 (jw.) | [jasny](readme-assets/wcag/register-light.jpg), [ciemny](readme-assets/wcag/register-dark.jpg) |
| `/register/company` | gość | 0 (43) | 0 | 1 (jw.) | brak osobnego zrzutu |
| `/company` (panel firmy) | firma | 1 (`image-redundant-alt`, minor, 10 elementów) | 1 (to samo) | 0 | [jasny](readme-assets/wcag/company-light.jpg), [ciemny](readme-assets/wcag/company-dark.jpg) |
| `/company/auctions/new` | firma | 0 (43) | 0 | 1 (`#field-description`, tło częściowo zasłonięte) | [jasny](readme-assets/wcag/company-new-auction-light.jpg), [ciemny](readme-assets/wcag/company-new-auction-dark.jpg) |
| `/admin` | administrator | 0 (44) | 0 | 0 | [jasny](readme-assets/wcag/admin-light.jpg), [ciemny](readme-assets/wcag/admin-dark.jpg) |

Wynik: 8 widoków, 0 naruszeń poziomów A/AA, 1 uwaga klasy `best-practice` (minor). Pierwszy przebieg ciemnego motywu
na `/auctions` pokazał błędny kontrast przycisków, ale był to artefakt pomiaru w trakcie animacji przejścia;
po odczekaniu na zakończenie przejścia wynik to 0 naruszeń.

Ręcznie sprawdzono też: link „Przejdź do treści" jest pierwszym elementem w kolejności Tab, fokus jest widoczny
(obrys 2 px w kolorze akcentu z białą obwódką), pola formularza rejestracji mają powiązane etykiety, strona ma
`lang="pl"` i landmarki `header`, `nav`, `main`, `footer`.

### Znalezione problemy i ich status

| # | Problem | Kryterium | Kroki | Proponowana poprawka | Status |
|---|---|---|---|---|---|
| 1 | Zapisany motyw nie jest odtwarzany po przeładowaniu strony: `<html>` nie dostaje `data-theme`, strona jest jasna, a przełącznik pokazuje „Ciemny" ([zrzut](readme-assets/wcag/bug-theme-not-restored-on-load.jpg)). Przyczyna: skrypt anti-FOUC w `layout.html.php` został zmieniony w T-091, a hash w nagłówku CSP (`docker/nginx/security-headers.conf`, T-106) dotyczy starej treści, więc przeglądarka blokuje skrypt. Hash aktualnej treści (LF): `sha256-KoHTB3XXQIUuQfLUjtuqNtGPrvJRHY6tHvmrk4Z9xKU=` | 1.4.1/1.4.3 (preferencje użytkownika), kryterium 16 | Wybierz „Ciemny", przeładuj dowolną stronę | Podmienić hash w CSP na aktualny; dodatkowo `theme.js` powinien przy starcie wywołać `applyMode(getMode())` jako zabezpieczenie | otwarte (zgłoszone do ról frontend/backend) |
| 2 | `/company`: miniatury aukcji mają `alt` identyczny z tytułem aukcji obok (axe `image-redundant-alt`, minor, 10 elementów) | best-practice (H67) | Zaloguj się jako `firma1@example.com`, otwórz `/company` | Ustawić `alt=""` na miniaturze w wierszu, gdzie tytuł jest już tekstem linku | otwarte |
| 3 | Zmiana motywu przełącznikiem wywołuje przejścia CSS; w trakcie animacji narzędzia mierzące kontrast dają fałszywe wyniki | – | – | brak działania, tylko uwaga do metody pomiaru | zamknięte (nie jest błędem) |

Poprawki naniesione w odpowiedzi na ten raport będą dopisane z datą ponownego audytu.

### Czego raport nie obejmuje

Lighthouse, widoków mobilnych, widoków `/my-bids`, `/notifications`, `/auctions/{id}/won` i stron błędów, testu
czytnikiem ekranu oraz pełnej ręcznej kontroli kontrastu pól formularza i tekstu pomocniczego (axe oznaczył część
elementów jako „do oceny"; poza opisanymi wyżej nie było takich przypadków). Wynik axe nie zastępuje testów
z technologiami asystującymi.

## Autorzy

- Jakub Nowak