# MotoBid

Platforma aukcji samochodów sprowadzanych z zagranicy, z ceną i czasem do końca aktualizowanymi na żywo.
Projekt indywidualny z przedmiotu Projektowanie Aplikacji Internetowych (Politechnika Krakowska):
PHP 8.3 bez frameworka, własny MVC, PostgreSQL, Docker Compose.

## Dokumentacja

- W tym pliku: [problem](#problem), [funkcje](#funkcje), [szybki start](#szybki-start),
  [konfiguracja](#konfiguracja-env), [usługi Docker](#usługi-docker-compose), [baza danych](#baza-danych-import-i-reset),
  [konta demo](#konta-demo), [CRON](#cron-zamykanie-aukcji), [poczta](#poczta-e-mail), [architektura](#architektura),
  [routing i API](#routing-i-api), [ERD](#model-danych-erd), [testy](#testy), [Security Bingo](#security-bingo),
  [raport WCAG](#raport-wcag), [zrzuty ekranu](#zrzuty-ekranu), [wdrożenie](#wdrożenie).
- Opis dla agentów AI i konwencje kodu: [`AGENTS.md`](AGENTS.md).
- Schemat bazy i dane demo: [`docker/db/01-schema.sql`](docker/db/01-schema.sql), [`docker/db/02-demo-data.sql`](docker/db/02-demo-data.sql).
- Dokumentacja użytych narzędzi: [PHP](https://www.php.net/manual/pl/), [PostgreSQL](https://www.postgresql.org/docs/),
  [Docker Compose](https://docs.docker.com/compose/), [Mailpit](https://mailpit.axllent.org/docs/),
  [PHPUnit](https://docs.phpunit.de/), [Mermaid `erDiagram`](https://mermaid.js.org/syntax/entityRelationshipDiagram.html).

## Problem

Kupujący auta sprowadzane z zagranicy muszą dziś śledzić oferty na wielu stronach i licytować bez pewności,
że widzą aktualną cenę. MotoBid zbiera aukcje zweryfikowanych firm w jednym miejscu i pokazuje cenę oraz czas
do końca na żywo, a serwer pilnuje uczciwości licytacji: koniec aukcji liczy czas serwera, oferta jest
zapisywana w transakcji z blokadą wiersza, a oferta w ostatnich 30 sekundach przedłuża aukcję.

W serwisie są trzy role zapisane w bazie:

- **kupujący** (`BUYER`): przegląda aukcje, licytuje, widzi swoje oferty, powiadomienia i wygrane;
- **firma** (`DEALER`): wystawia auta i zarządza swoimi aukcjami; konto działa dopiero po zatwierdzeniu
  przez administratora;
- **administrator** (`ADMIN`): zatwierdza i odrzuca konta firm, blokuje i usuwa konta użytkowników.

Gość może przeglądać aukcje, ale żeby licytować, musi się zalogować.

Odpowiedzi na pytania z laboratorium „Wstęp”:

| Pytanie | Odpowiedź |
|---|---|
| Jaki problem rozwiązuje? | Licytowanie aut sprowadzanych z zagranicy bez pewności, że widzi się aktualną cenę i rzeczywisty czas do końca. |
| Dla kogo? | Dla osób prywatnych kupujących auto oraz dla firm, które sprowadzają i sprzedają auta. |
| Jak ludzie radzą sobie dziś? | Śledzą oferty na wielu stronach i licytują bez pewności, że widzą aktualną cenę. |
| Dlaczego MotoBid jest lepszy? | Aukcje są w jednym miejscu, sprzedają tylko firmy zatwierdzone przez administratora, cena i czas odświeżają się same, przebity dostaje powiadomienie i e-mail, a o wyniku decyduje serwer, nie przeglądarka. |
| Jak działa? | Firma (po zatwierdzeniu) dodaje aukcję ze zdjęciami. Kupujący licytują na stronie aukcji: oferta idzie przez Fetch API, stan odświeża się co 3 s. Oferta w ostatnich 30 s przedłuża aukcję. CRON co minutę zamyka aukcje po czasie, ustala zwycięzcę i wysyła e-mail „Wygrałeś”. |
| Jakie technologie? | PHP 8.3 (własny MVC), PostgreSQL, Nginx, JavaScript (Fetch API), Docker Compose, Mailpit, CRON; szczegóły w [Tech stack](#tech-stack). |
| Jakie zagrożenia i jak je ograniczamy? | Dwie równoczesne oferty: transakcja z `SELECT ... FOR UPDATE` i `UNIQUE (auction_id, amount)`. Zmiana czasu w przeglądarce: koniec aukcji liczy baza. Podbijanie w ostatniej sekundzie: anti-sniping. Fałszywy sprzedawca: firma działa dopiero po zatwierdzeniu, administrator może zablokować konto. Złośliwy plik: kontrola rzeczywistego MIME i losowa nazwa. Przejęcie konta: bcrypt, limit prób logowania, regeneracja sesji, CSRF. Wstrzykiwanie SQL i XSS: zapytania parametryzowane i escapowanie w widokach. Szczegóły: [Security Bingo](#security-bingo). |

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
| Motyw | przełącznik jasny / ciemny / systemowy (`data-theme` na `<html>`, zapis w `localStorage`, „systemowy” idzie za `prefers-color-scheme`, skrypt w `<head>` bez migania) | działa |
| Strony błędów | 400, 403, 404 i 500 jako strony HTML, a dla `/api/*` jako JSON | działa |
| Zarządzanie kontami | administrator na `/admin/users` blokuje i usuwa konta przez Fetch API (`GET /api/users`, `PATCH /api/users/{id}/block`, `DELETE /api/users/{id}`); usunąć można tylko konto bez historii, konta administratorów są chronione | działa |
| Bezpieczeństwo | limit nieudanych prób logowania (blokada 15 min, 429, log `auth=failed`), nagłówki bezpieczeństwa z CSP, tabela [Security Bingo](#security-bingo) | działa; HTTPS lokalnie (T-099) i rejestracja bez ujawniania zajętego e-maila (T-100) opcjonalne, czekają na decyzję |
| Testy i dostępność | 170 testów jednostkowych PHPUnit, scenariusze bezpieczeństwa `curl`, raport WCAG (axe-core) | działa (sekcje [Testy](#testy) i [Raport WCAG](#raport-wcag)) |
| Zrzuty i wdrożenie | zrzuty ekranu web i mobile, wdrożenie na serwer z HTTPS | zrzuty w toku (T-056); wdrożenie odłożone (T-057, T-058), dziś uruchomienie lokalne po `git clone` |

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

Wymagania: Git i Docker z Docker Compose v2 (`docker compose`). PHP, Composer ani PostgreSQL na hoście nie są potrzebne,
wszystko działa w kontenerach.

```bash
git clone https://github.com/jakub-nowak4/PK_WdPAI.git
cd PK_WdPAI
cp .env.example .env
docker compose up --build -d
docker compose ps
```

Ręczne `composer install` nie jest potrzebne. Katalog `vendor/` nie jest w repozytorium, więc przy pierwszym
starcie instaluje go sam kontener: skrypt `docker/php/entrypoint.sh` (wspólny dla usług `php` i `cron`) sprawdza,
czy istnieje `vendor/autoload.php`, i jeśli nie, uruchamia `composer install`. Blokada pliku (`flock`) pilnuje,
żeby obie usługi nie instalowały naraz. Po zbudowaniu obrazów instalacja zależności i import bazy trwają zwykle
30–60 s: aplikacja jest gotowa, gdy `docker compose ps` pokazuje `server`, `php` i `db` jako `healthy`. Postęp instalacji widać w `docker compose logs php`.

Adresy usług (porty domyślne z `.env.example`):

| Usługa | Adres |
|---|---|
| Aplikacja (`server`) | http://localhost:8080 (`APP_PORT`) |
| Mailpit, podgląd poczty | http://localhost:8025 (`MAILPIT_PORT`) |
| pgAdmin | http://localhost:5050 (`PGADMIN_PORT`) |
| PostgreSQL z hosta | `localhost:5433` (`POSTGRES_PORT`); w sieci Dockera `db:5432` |

Kod projektu jest montowany jako bind mount, dlatego zmiany lokalnych plików są
widoczne w kontenerach bez przebudowy obrazów. Dane PostgreSQL przechowuje named volume
`<projekt>_app` (np. `pk_wdpai_app` dla katalogu `PK_WdPAI`), więc nie giną po usunięciu kontenera.

Compose nadaje nazwom wolumenu i sieci prefiks projektu (katalog albo opcja `-p`), więc kilka kopii projektu
nie dzieli bazy. Wolumen `app` bez prefiksu pochodzi ze starszej wersji projektu i nie jest używany
(można go usunąć: `docker volume rm app`).

## Konfiguracja (.env)

Konfiguracja jest w zmiennych środowiskowych: `docker-compose.yaml` przekazuje je kontenerom, a `config.php`
czyta je przez `getenv()`. Plik `.env` nie jest w repozytorium; szablon z bezpiecznymi wartościami to `.env.example`.
Przed pierwszym uruchomieniem zmień hasła `change-me`.

| Zmienna | Domyślnie (`.env.example`) | Znaczenie |
|---|---|---|
| `APP_ENV` | `development` | nazwa środowiska; `config.php` ją odczytuje, ale dziś żadna część aplikacji od niej nie zależy |
| `APP_URL` | `http://localhost:8080` | adres aplikacji używany w linkach w e-mailach |
| `APP_PORT` | `8080` | port Nginx na hoście |
| `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` | `app`, `app`, `change-me` | baza, użytkownik i hasło PostgreSQL |
| `POSTGRES_PORT` | `5433` | port bazy na hoście (np. dla pgAdmin lub `psql` z hosta) |
| `DB_HOST`, `DB_PORT` | `db`, `5432` | połączenie z kontenera `php` po nazwie usługi w sieci Dockera |
| `SMTP_HOST`, `SMTP_PORT` | `mailpit`, `1025` | serwer SMTP (lokalnie Mailpit) |
| `SMTP_FROM`, `SMTP_FROM_NAME` | `no-reply@motobid.local`, `MotoBid` | nadawca e-maili |
| `SMTP_USER`, `SMTP_PASSWORD` | puste | zarezerwowane; Mailpit nie wymaga logowania, `MailService` ich nie używa |
| `MAILPIT_PORT` | `8025` | panel Mailpit na hoście |
| `PGADMIN_DEFAULT_EMAIL`, `PGADMIN_DEFAULT_PASSWORD`, `PGADMIN_PORT` | `admin@example.com`, `change-me`, `5050` | logowanie do pgAdmin i jego port |

## Usługi Docker Compose

| Usługa | Obraz | Rola | Port na hoście |
|---|---|---|---|
| `server` | `docker/nginx/Dockerfile` (`nginx:stable-alpine`) | Nginx, document root `public/`, PHP tylko przez `index.php`, nagłówki bezpieczeństwa | `APP_PORT` → 80 |
| `php` | `docker/php/Dockerfile` (`php:8.3-fpm-alpine`) | PHP-FPM 8.3 z `pdo_pgsql`, `gd`, `zip`, `bcmath`, `opcache` i Composerem | – |
| `cron` | `docker/php/Dockerfile` | ten sam kod co `php`, zamiast PHP-FPM BusyBox `crond` z `docker/cron/crontab` | – |
| `db` | `docker/db/Dockerfile` (`postgres:18`) | PostgreSQL; skrypty z `docker/db/` wykonują się przy pierwszym starcie | `POSTGRES_PORT` → 5432 |
| `mailpit` | `axllent/mailpit:v1.22.3` | lokalny serwer SMTP i podgląd poczty | `MAILPIT_PORT` → 8025 |
| `pgadmin-wdpai` | `dpage/pgadmin4:9.4` | podgląd bazy | `PGADMIN_PORT` → 80 |

Kontenery rozmawiają po nazwach usług we wspólnej sieci `app-network` (`db:5432`, `mailpit:1025`, `php:9000`).
Kod jest montowany z katalogu projektu, a dane bazy są w wolumenie `<projekt>_app`. Uploady zdjęć trafiają
do `public/uploads/` (poza repozytorium).

Healthchecki (`docker compose ps`, kolumna `STATUS`):

| Usługa | Test | Co znaczy `healthy` |
|---|---|---|
| `db` | `pg_isready` co 5 s | PostgreSQL przyjmuje połączenia |
| `php` | wbudowany ping PHP-FPM (`/ping` → `pong`, `docker/php/healthcheck-pool.conf`) co 10 s | PHP-FPM odpowiada; test nie wykonuje kodu aplikacji ani nie łączy się z bazą |
| `server` | `wget` pliku statycznego `/css/style.css` co 10 s | Nginx obsługuje żądania |

`php` i `cron` startują dopiero, gdy `db` jest `healthy`, a `php` przechodzi test dopiero po zakończeniu
`composer install` z entrypointu. `cron`, `mailpit` i `pgadmin-wdpai` nie mają healthchecka (status `running`).
Ping PHP-FPM jest dostępny tylko wewnątrz kontenera; `http://localhost:8080/ping` to zwykła nieznana trasa (404).

## Baza danych: import i reset

Schemat (`docker/db/01-schema.sql`: tabele, klucze, `CHECK`, indeksy, widok `auction_summary`, słownik marek)
i dane demo (`docker/db/02-demo-data.sql`) to aktualny eksport `.sql`. PostgreSQL wykonuje je automatycznie
(w kolejności nazw) przy pierwszym starcie pustego wolumenu. Dane demo są fikcyjne (adresy `@example.com`).

```bash
# Wczytanie od nowa (kasuje wszystkie dane bazy, także konta założone ręcznie):
docker compose down -v
docker compose up --build -d
# Podgląd bazy z wiersza poleceń:
docker compose exec db psql -U app -d app -c "\dt"
```

Zdjęcia aut z danych demo leżą w śledzonym katalogu `public/img/demo/` (w bazie tylko ścieżki `/img/demo/...`),
więc są w każdym klonie i nie znikają przy resecie. Zdjęcia dodane przez firmę w aplikacji trafiają do
`public/uploads/auctions/` na dysku hosta (bind mount), a nie do wolumenu, dlatego `docker compose down -v`
ich **nie** usuwa: po resecie bazy zostają pliki bez wierszy w `auction_images`. Pełne wyczyszczenie to
dodatkowo ręczne usunięcie plików z `public/uploads/auctions/` (bez `.gitkeep` w `public/uploads/`).

## Konta demo

| E-mail | Rola | Hasło | Uwagi |
|---|---|---|---|
| `admin@example.com` | ADMIN | `Admin123!` | zatwierdza konta firm, blokuje i usuwa konta (`/admin/users`) |
| `firma1@example.com` | DEALER (firma) | `Firma123!` | firma zatwierdzona, właściciel wszystkich aukcji demo |
| `firma2@example.com` | DEALER (firma) | `Firma123!` | konto czeka na zatwierdzenie |
| `kupujacy1@example.com` | BUYER | `Kupuj123!` | język PL |
| `kupujacy2@example.com` | BUYER | `Kupuj123!` | język PL |
| `kupujacy3@example.com` | BUYER | `Kupuj123!` | język EN |
| `zablokowany.kupujacy@example.com` | BUYER | `Kupuj123!` | konto zablokowane (`is_blocked`): poprawne hasło daje 403 „Konto jest zablokowane.”; bez ofert, administrator może je odblokować na `/admin/users` |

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

Log (jedna linia na zdarzenie, czas ISO 8601) trafia do logów kontenera. Czas w logu jest w UTC (`+00:00`,
domyślna strefa PHP w kontenerze); interfejs pokazuje daty w czasie polskim (`App\Support\LocalTime`):

```bash
docker compose logs -f cron
# [2026-11-26T14:01:00+00:00] INFO auction=closed id=8 winnerId=6 winningBidId=11 finalPrice=7250000
# [2026-11-26T14:01:00+00:00] INFO run=done closed=1 withWinner=1 skipped=0 failed=0 activated=0 mailsSent=1 mailsFailed=0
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

## Poczta (e-mail)

Poczta idzie przez własny klient SMTP `App\Service\MailService` (`fsockopen`, sprawdzanie kodów odpowiedzi serwera,
nagłówki kodowane `=?UTF-8?B?...?=`, treść quoted-printable z „dot-stuffingiem”, limit 2 s na połączenie), bez
zewnętrznej biblioteki. Adres serwera i nadawcy pochodzi ze zmiennych `SMTP_*`; lokalnie to Mailpit.

| E-mail | Kiedy | Kto wysyła |
|---|---|---|
| powitalny | po rejestracji kupującego lub firmy, gdy konto jest już zapisane | `WelcomeMailService` (z `AuthService`) |
| „Zostałeś przebity” | po `COMMIT` oferty, już po wysłaniu odpowiedzi 201 (`fastcgi_finish_request()`) | `OutbidNotifier` (z `BidApiController`) |
| „Wygrałeś” | po `COMMIT` zamknięcia aukcji przez CRON, tylko gdy powiadomienie `won` powstało w tym przebiegu | `WonNotifier` (z `AuctionCloser`) |

Błąd poczty nigdy nie cofa operacji (konta, oferty, wyniku aukcji): w logu jest jedna linia
`mail=failed type=welcome|outbid|won userId=... reason=...` bez adresu odbiorcy i treści, a po rejestracji
użytkownik widzi krótki komunikat. Jak sprawdzić: zarejestruj konto na `http://localhost:8080/register` i otwórz
Mailpit `http://localhost:8025`; awarię pokazuje `docker compose stop mailpit`, ponowna rejestracja i
`docker compose logs php`.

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
| Router | `src/Routing.php` | `App` | `GET`, `POST`, `PATCH`, `DELETE` + ścieżka → regex; `{id}` tylko `^[1-9][0-9]{0,9}$` i ≤ 2147483647 (inaczej 400); brak trasy 404 |
| Żądanie | `src/Request.php` | `App` | niezmienny obiekt żądania: query, POST, pliki, nagłówki, ciasteczka, ciało JSON |
| Kontrolery | `src/controllers/` | `App\Controller` | wejście, logowanie i rola (401/403), CSRF, wywołanie serwisu, widok lub JSON |
| Serwisy | `src/services/` | `App\Service` | reguły biznesowe i transakcje (`BidService`, `AuthService`, `AuctionCreationService`, `AuctionDeletionService`, `CompanyReviewService`, `UserAdminService`, `AuctionCloser`), czyste reguły oferty bez bazy (`BidRules`: minimalna i maksymalna kwota, anti-sniping), poczta, upload, tłumaczenia |
| Repozytoria | `src/repositories/` | `App\Repository` | cały SQL (PDO, zapytania parametryzowane), mapowanie wierszy na modele; `LoginAttemptRepository` dla limitu prób logowania |
| Modele | `src/models/` | `App\Model` | encje, value objecty (`Money`) i enumy (`Role`, `AuctionStatus`), bez SQL |
| Wyjątki | `src/Exception/` | `App\Exception` | `HttpException` (400/401/403/404), `ValidationException` (409/422), `BidException`, `UserAdminException`, `TooManyAttemptsException` (429), `AccountBlockedException`, `InvalidCredentialsException`, `MailException` |
| Pomocnicze | `src/Support/` | `App\Support` | strefa czasu aplikacji (`LocalTime`), wspólne formatowanie treści e-maili (`MailText`) |
| Testy | `tests/` | `App\Tests` | testy jednostkowe PHPUnit bez bazy; atrapy i fabryki modeli w `tests/Support/` |
| Połączenie i konfiguracja | `src/Database.php`, `config.php` | `App` | jedno leniwe połączenie PDO; ustawienia ze zmiennych środowiskowych |
| Widoki | `public/views/` | – | szablony `*.html.php` wstawiane do `layout.html.php`, wspólne części w `partials/` |
| Style i skrypty | `public/css/`, `public/js/` | – | tokeny motywu w zmiennych CSS; moduły licytacji w `public/js/bidding/` |
| Tłumaczenia | `lang/` | – | `pl.php`, `en.php` |
| Skrypty CLI | `bin/` | – | `close-auctions.php` dla CRON |
| Docker i baza | `docker/`, `docker-compose.yaml` | – | obrazy Nginx, PHP, PostgreSQL; `docker/db/01-schema.sql` i `02-demo-data.sql` |

Lokalne wartości konfiguracyjne są w `.env` (poza repozytorium); bezpieczny szablon to `.env.example`.

### Przepływ żądania: złożenie oferty

Główny proces aplikacji to licytacja: firma dodaje aukcję, kupujący składają oferty, CRON zamyka aukcję i ustala
zwycięzcę. Najważniejszy krok, złożenie oferty, przechodzi przez wszystkie warstwy:

1. Przeglądarka (`public/js/bidding/api.js`) wysyła `POST /api/auctions/42/bids` z ciałem `{"amount": 4600000}`
   i nagłówkiem `X-CSRF-Token`.
2. Nginx przekazuje żądanie do `public/index.php`; `Routing` dopasowuje wzorzec `/api/auctions/{id}/bids`,
   sprawdza `{id}` (zły format: 400) i woła `BidApiController::placeBid(42, $request)`.
3. Kontroler sprawdza sesję (401), token CSRF (403), rolę kupującego (403) i ciało JSON (400), a potem woła
   `BidService::placeBid()`.
4. `BidService` sprawdza blokadę konta i format kwoty, po czym otwiera transakcję. Repozytoria wykonują:

   ```sql
   BEGIN;
   SELECT ... FROM auctions WHERE id = :id FOR UPDATE;          -- blokada wiersza aukcji
   SELECT clock_timestamp();                                    -- czas serwera po uzyskaniu blokady
   SELECT ... FROM bids WHERE auction_id = :auction_id
       ORDER BY amount DESC, id ASC LIMIT 1;                    -- obecny prowadzący
   INSERT INTO bids (auction_id, user_id, amount) VALUES (:auction_id, :user_id, :amount) RETURNING ...;
   UPDATE auctions SET ends_at = ends_at + ... WHERE id = :id;  -- tylko w ostatnich 30 s (anti-sniping)
   INSERT INTO notifications (user_id, auction_id, type) VALUES (:user_id, :auction_id, 'outbid');
   COMMIT;
   ```

   W skrócie pominięte są dwa zapytania pomocnicze z tej samej transakcji: sprawdzenie, czy kupujący nie jest
   właścicielem aukcji, i oznaczenie jego starego powiadomienia `outbid` dla tej aukcji jako przeczytanego.
   Złamana reguła (aukcja nieaktywna, już prowadzisz, za niska kwota) kończy się `ROLLBACK` i JSON 409 lub 422.
5. Kontroler odpowiada 201 z nowym stanem aukcji (cena z widoku `auction_summary`), a po wysłaniu odpowiedzi
   `OutbidNotifier` wysyła e-mail do przebitego.
6. Inne przeglądarki widzą nową cenę przy następnym odpytaniu `GET /api/auctions/42/state` (co 3 s).

## Routing i API

Trasy są białą listą w `public/index.php` (`$routing->get(...)`, `post(...)`, `patch(...)`, `delete(...)`);
nazwy kontrolera nigdy nie bierzemy z adresu. Router obsługuje `GET`, `POST`, `PATCH` i `DELETE` (dwie ostatnie
tylko w API `/api/users`) i dopasowuje ścieżkę w dwóch krokach: najpierw kształt (każdy `{parametr}` to jeden
segment, wyrażenie regularne budowane z wzorca trasy), potem wartość parametru (`{id}`: `^[1-9][0-9]{0,9}$`
i ≤ 2147483647, czyli zakres `INTEGER` w PostgreSQL). Metoda niezarejestrowana dla ścieżki daje 404.
Trasy statyczne są rejestrowane przed trasami z parametrem. Każde żądanie zmieniające stan (`POST`, `PATCH`,
`DELETE`) wymaga tokenu CSRF (pole `csrfToken` w formularzu albo nagłówek `X-CSRF-Token` w Fetch API);
formularz HTML po sukcesie przekierowuje kodem 303 (Post/Redirect/Get).

### Kody błędów

| Kod | Kiedy | Przykład |
|---|---|---|
| 400 | zły format parametru ścieżki lub query, niepoprawny UTF-8 albo JSON, nieobsługiwany język | `/auctions/abc`, `/auctions/0`, `/auctions/007`, `/auctions?sort=cheap` |
| 401 | brak zalogowania; w HTML przekierowanie 303 na `/login`, w API JSON `login_required`; nieudane logowanie to formularz z kodem 401 | `/my-bids` jako gość, `POST /api/auctions/1/bids` bez sesji |
| 403 | zalogowany bez prawa, zły lub brak tokenu CSRF, firma niezatwierdzona, usunięcie aukcji z ofertami, konto zablokowane przez administratora | `/admin` jako kupujący, `/company` dla firmy czekającej na zatwierdzenie |
| 404 | nieznany adres, zła metoda dla istniejącej ścieżki albo nieistniejący zasób | `/aukcje`, `/auctions/5/foo`, `GET /logout`, `/auctions/999999` |
| 409 | konflikt ze stanem: aukcja nieaktywna, już prowadzisz, firma już rozpatrzona, zajęty e-mail, usuwanie konta z historią | drugie zatwierdzenie tej samej firmy |
| 422 | poprawny format, ale złamane reguły: za niska oferta, za krótkie hasło, zły plik zdjęcia, blokada własnego konta lub konta administratora | oferta poniżej minimalnej |
| 429 | za dużo nieudanych prób logowania (od 4. próby tej samej pary e-mail + IP albo od 20. z jednego IP w ciągu 15 min); formularz z komunikatem i nagłówek `Retry-After` w sekundach | czwarte złe hasło z rzędu dla tego samego konta na `/login` |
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
| GET, POST | `/login` | `SecurityController::login` | gość | 200, 303, 401, 403, 422, 429 |
| POST | `/logout` | `SecurityController::logout` | zalogowany | 303, 403 |
| GET, POST | `/register` | `SecurityController::register` | gość | 200, 303, 403, 409, 422 |
| GET, POST | `/register/company` | `SecurityController::registerCompany` | gość | 200, 303, 403, 409, 422 |
| GET | `/account/pending` | `AccountController::pending` | firma | 200, 303, 403 |
| GET | `/my-bids?status=` | `AccountController::myBids` | kupujący | 200, 303, 400, 403 |
| GET | `/notifications` | `AccountController::notifications` | kupujący, firma | 200, 303, 403 |
| POST | `/notifications/read` | `AccountController::readNotifications` | kupujący, firma | 303, 403 |
| GET | `/company` | `CompanyController::index` | firma zatwierdzona | 200, 303, 403 |
| GET | `/company/auctions/new` | `CompanyController::create` | firma zatwierdzona | 200, 303, 403 |
| POST | `/company/auctions` | `CompanyController::store` | firma zatwierdzona | 303, 403, 422 |
| GET | `/company/auctions/{id}/delete` | `CompanyController::confirmDelete` | firma-właściciel | 200, 303, 400, 403, 404 |
| POST | `/company/auctions/{id}/delete` | `CompanyController::delete` | firma-właściciel | 303, 400, 403, 404 |
| GET | `/admin?status=` | `AdminController::index` | administrator | 200, 303, 400, 403 |
| GET | `/admin/users` | `AdminController::users` | administrator | 200, 303, 403 |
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
| GET | `/api/users` | `UserApiController::index` | administrator | 200, 401, 403 |
| PATCH | `/api/users/{id}/block` | `UserApiController::block` | administrator | 200, 400, 401, 403, 404, 422 |
| DELETE | `/api/users/{id}` | `UserApiController::delete` | administrator | 204, 400, 401, 403, 404, 409, 422 |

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

Zarządzanie kontami (`public/js/users.js` na stronie `/admin/users`): `GET /api/users` zwraca
`{"data": [{"id", "name", "email", "role", "isBlocked", "createdAt"}]}` bez hasła i hasha.
`PATCH /api/users/{id}/block` przyjmuje `{"isBlocked": true}` albo `false` i odpowiada 200
`{"data": {"id": 7, "isBlocked": true}}`. `DELETE /api/users/{id}` odpowiada 204 bez ciała; usuwa tylko konto
bez ofert i bez firmy z aukcjami (transakcja z `SELECT ... FOR UPDATE`, ostatnia linia obrony to `ON DELETE RESTRICT`).
Kody błędów: 400 `invalid_id` / `invalid_json`, 401 `login_required`, 403 `csrf_invalid` / `forbidden`,
404 `user_not_found`, 409 `user_has_history`, 422 `own_account` / `admin_account` / `is_blocked_invalid`.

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
        boolean is_blocked "NOT NULL, DEFAULT false"
        timestamptz created_at "NOT NULL"
    }

    login_attempts {
        integer id PK "IDENTITY"
        char email_hash "NOT NULL, SHA-256 hex, bez FK"
        inet ip "NOT NULL, REMOTE_ADDR"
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
| `login_attempts` | bez relacji | brak (celowo) | nieudana próba może dotyczyć nieistniejącego konta, więc tabela trzyma tylko skrót SHA-256 e-maila i IP, bez klucza obcego do `users` |

`users.is_blocked` ustawia administrator (`PATCH /api/users/{id}/block`): zablokowane konto nie loguje się,
traci sesję przy następnym żądaniu i nie może licytować.

Aktualnej ceny nie przechowujemy: widok `auction_summary` liczy ją z najwyższej oferty (albo ceny wywoławczej)
razem z liczbą ofert, prowadzącym, minimalną kolejną ofertą i okładką. Z widoku korzystają lista, szczegóły
aukcji i panel firmy.

## Testy

Testy jednostkowe (PHPUnit 12, konfiguracja `phpunit.xml.dist`, katalog `tests/`) działają bez bazy danych,
na atrapach i czystych klasach. Obejmują przypadki poprawne i błędne (np. zły format, przekroczony zakres, zła rola).

| Plik | Co sprawdza |
|---|---|
| `tests/RoutingTest.php` | router: trasy statyczne i z parametrem, `{id}` jako `int`, 400 dla złego `{id}`, 404 dla nieznanej trasy i niezarejestrowanej metody, `PATCH` i `DELETE` |
| `tests/RequestTest.php` | `App\Request`: query, niepoprawny UTF-8 (400), ciało JSON, IP tylko z `REMOTE_ADDR` |
| `tests/Model/MoneyTest.php` | `Money`: przeliczenie zł na grosze, granice zakresu, formatowanie w zł |
| `tests/Service/BidRulesTest.php` | `BidRules`: pierwsza oferta, krok, granica `Money::MAX_GROSZE`, anti-sniping 31/30/0 s |
| `tests/Service/BidServiceGuardTest.php` | `BidService` przed transakcją: rola, blokada konta, zła kwota |
| `tests/Service/AuthServiceValidationTest.php` | `AuthService`: walidacja rejestracji kupującego i firmy oraz logowania przed dostępem do bazy (baza to SQLite bez tabel, więc każde zbędne zapytanie wywaliłoby test) |
| `tests/Service/AuctionFormValidatorTest.php` | reguły formularza aukcji |
| `tests/Service/UploadServiceTest.php` | upload: rozmiar, rzeczywisty MIME, rozszerzenie, losowa nazwa (obrazy generowane przez GD, katalog tymczasowy sprzątany w `tearDown()`) |
| `tests/Service/TranslatorTest.php` | tłumaczenia PL/EN, parametry, brakujący klucz, te same klucze w `lang/pl.php` i `lang/en.php` |
| `tests/Support/MailTextTest.php` | `MailText`: znaki sterujące w treści e-maila zamieniane na spację |
| `tests/ThemeScriptCspHashTest.php` | hash skryptu motywu w `<head>` zgadza się z nagłówkiem CSP, layout ma końce linii LF (T-122) |

Atrapy i fabryki modeli: `tests/Support/`. PHPUnit jest zależnością deweloperską w `vendor/`, który instaluje
entrypoint kontenera przy pierwszym starcie (patrz [Szybki start](#szybki-start)); testy nie potrzebują bazy
ani działającego stosu:

```bash
docker compose run --rm --no-deps php vendor/bin/phpunit
```

Wynik z 10.12.2026 (gałąź `main` po T-054 i T-103): `OK (170 tests, 471 assertions)`; ten sam wynik 13.12.2026
na czystym klonie `main` (bez ręcznego `composer install`).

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

Czego nie sprawdzono tym zestawem: limitu prób logowania (istnieje od T-098; sprawdzony osobno `curl`-em w T-053,
patrz pole A4 w [Security Bingo](#security-bingo)), HTTPS (jeszcze nie istnieje, T-099), zachowania przeglądarki
(przycisk „Wstecz”, wykonanie skryptów w DOM), awarii Mailpit i rejestracji firmy.

## Security Bingo

Karta „PHP SECURITY BINGO” z laboratorium 12 (plansza 5×5, pola A1–E5). Dla każdego pola: status, miejsce w kodzie
i dowód. Status oznacza: **zrealizowane** (jest w kodzie i potwierdzone testem), **częściowo** (kod jest, ale
działa tylko w części środowisk), **otwarte** (brak, z numerem karty i decyzją). Stan na `main` z 10.12.2026.

Źródła dowodów:

- **T-051**: wiersz tabeli „Testy scenariuszy i bezpieczeństwa” wyżej (nazwa wiersza w cudzysłowie);
- **PHPUnit**: `docker compose run --rm --no-deps php vendor/bin/phpunit`, 13.12.2026 (czysty klon `main`): `OK (170 tests, 471 assertions)`;
- **T-053**: kontrola `curl` 10.12.2026 na osobnym stosie (`docker compose -p motobid-t053 up -d server php db mailpit`,
  port 8093, świeża baza demo) dla pól, których T-051 nie obejmował (limit prób logowania powstał w T-098 przed
  scaleniem T-051, ale tabela T-051 go nie sprawdzała).

Wynik: 22 pola zrealizowane, 1 częściowo (D3), 2 otwarte (E1, C4).

| Pole | Wymaganie z karty | Status | Gdzie w kodzie | Dowód |
|---|---|---|---|---|
| A1 | zapytania przygotowane, bez sklejania SQL z danymi | zrealizowane | wszystkie repozytoria (`src/repositories/`) używają `prepare()` z parametrami nazwanymi; dynamiczne są tylko stałe fragmenty: `ORDER BY` z `match` na enumie `AuctionSort`, `WHERE` ze stałych warunków w `AuctionRepository::buildListFilter()` (fraza `q` jako parametr, `%` i `_` zamaskowane); `Database`: `EMULATE_PREPARES => false` | T-051 „SQL injection” (m.in. `' OR 1=1--`, `UNION SELECT`, `sort=price_asc;DROP`, login `' OR '1'='1`): 200 bez wyników / 400 / 422, tabela `bids` nietknięta |
| B1 | logowanie nie zdradza, czy e-mail istnieje | zrealizowane | `AuthService::login()`: jeden komunikat `auth.invalid_credentials`, `password_verify()` także dla nieistniejącego konta (`DUMMY_HASH`, ten sam czas pracy); komunikat blokady konta (`auth.account_blocked`) dopiero po poprawnym haśle | T-051 „Złe hasło przy logowaniu”: 401, jeden komunikat; T-053: „Nieprawidłowy e-mail lub hasło.” |
| C1 | walidacja formatu e-maila na serwerze | zrealizowane | `AuthService::validateRegistration()` i `login()`: `filter_var(..., FILTER_VALIDATE_EMAIL)`, adres przycięty i małymi literami | PHPUnit `AuthServiceValidationTest::testBadEmailFormat`, `testLoginWithBadEmailFormat` (422 przed bazą) |
| D1 | repozytorium użytkowników przez singleton lub DI | zrealizowane (DI) | `public/index.php`: `UserRepository`, `LoginAttemptRepository` i serwisy tworzone w leniwych fabrykach przekazanych do `Routing`, wstrzykiwane przez konstruktor; jedno połączenie PDO w `App\Database::getConnection()` (`new PDO` tylko tam) | przegląd kodu: `git grep -n "new PDO"` daje jedno trafienie (`src/Database.php`) |
| E1 | logowanie i rejestracja tylko przez HTTPS (443, certyfikat, przekierowanie z HTTP) | **otwarte** | Nginx słucha tylko na porcie 80 (`docker/nginx/nginx.conf`, na hoście `APP_PORT`); brak certyfikatu i przekierowania | T-053: `curl https://localhost/login` → brak połączenia na 443; `http://localhost:8093/login` → 200 bez przekierowania. Plan: T-099 (lokalny Nginx z certyfikatem i portem 443 oraz przekierowaniem z HTTP), produkcja: Caddy w T-057 |
| A2 | dane logowania i rejestracji tylko z POST, GET tylko pokazuje formularz | zrealizowane | biała lista metod w `Routing` (`get()`/`post()`/`patch()`/`delete()`; inna metoda dla ścieżki → 404) zamiast adnotacji „AllowMethods”; `SecurityController::login()`/`register()`/`registerCompany()` przy GET tylko renderują, dane czytają wyłącznie z ciała POST (`Request::post()`) | PHPUnit `RoutingTest::testUnregisteredMethodGives404` (PATCH, DELETE, PUT, OPTIONS); T-051 „404” (`GET /logout`, `PUT`/`DELETE`/`PATCH`); T-053: `PUT`/`DELETE`/`PATCH /login` → 404, `GET /login?email=...&password=...` → 200 z formularzem, sesja dalej gościa (`/my-bids` → 303 na `/login`) |
| B2 | CSRF w formularzu logowania | zrealizowane | `AppController::verifyCsrf()` (token z `random_bytes(32)` w sesji, porównanie `hash_equals`, tylko z pola formularza albo nagłówka `X-CSRF-Token`, nigdy z query) wołane w `SecurityController::login()` | T-051 „CSRF” (`/login` bez tokenu, z cudzym, tylko w query → 403) |
| C2 | CSRF w formularzu rejestracji | zrealizowane | `verifyCsrf()` w `SecurityController::register()` i `registerCompany()` | T-051 „CSRF” (`/register`, `/register/company` → 403) |
| D2 | limit długości danych wejściowych | zrealizowane | stałe `AuthService` (e-mail 254, imię 2–60, hasło 8–72 bajty, firma 2–120, miasto 2–80), `AuctionFormValidator` (tytuł 120, opis 5000), `AuctionListService` (`q` do 100 znaków); w bazie `CHECK` (np. `users_name_chk`) | PHPUnit `AuthServiceValidationTest::testTooLongAndTooShortName`, `testTooLongPasswordInBytes`, `AuctionFormValidatorTest` |
| E2 | hasła jako hash | zrealizowane | `AuthService`: `password_hash($password, PASSWORD_DEFAULT)` (bcrypt), weryfikacja `password_verify()` | T-051 „Hasła”: w bazie tylko `$2y$10$...` |
| A3 | hasła nigdy w logach i komunikatach błędów | zrealizowane | log nieudanego logowania ma tylko IP i 12 znaków SHA-256 e-maila (`AuthService::logFailedLogin()`); log 500 (`public/index.php`) zapisuje klasę, komunikat, plik, metodę i ścieżkę bez ciała POST i query; błędy poczty bez adresu i treści | T-051 „Hasła” (brak haseł w logach); T-053: po 5 błędnych logowaniach `docker compose logs php server` nie zawiera użytych haseł (0 trafień) |
| B3 | `session_regenerate_id(true)` po zalogowaniu | zrealizowane | `AppController::logInUser()`: nowy identyfikator, usunięcie starego tokenu CSRF, w sesji tylko `userId` i `role`; `session.use_strict_mode = 1` w `public/index.php` | T-051 „Fiksacja sesji” (obcy `PHPSESSID` odrzucony); T-053: identyfikator sesji przed i po logowaniu różny |
| C3 | ciasteczko sesji HttpOnly | zrealizowane | `session_set_cookie_params(['httponly' => true, ...])` w `public/index.php` | T-051 „Nagłówki”; T-053: `Set-Cookie: PHPSESSID=...; path=/; HttpOnly; SameSite=Lax` |
| D3 | ciasteczko sesji Secure | **częściowo** | `'secure' => $request->isSecure()` w `public/index.php` (nagłówkowi `X-Forwarded-Proto` nie ufamy); flaga pojawi się, gdy aplikacja będzie działać po HTTPS | T-053: lokalnie (HTTP) `Set-Cookie` bez `Secure`, zgodnie z kodem. Zamknie się razem z E1 (T-099, T-057) |
| E3 | ciasteczko sesji SameSite | zrealizowane | `'samesite' => 'Lax'` w `public/index.php`; dodatkowo POST bez ciasteczka sesji nie zakłada sesji (T-112), więc kończy się 403 CSRF | T-051 „Nagłówki” (`SameSite=Lax`); T-053 jak w C3 |
| A4 | limit prób logowania (opóźnienie, blokada czasowa lub CAPTCHA) | zrealizowane | `AuthService::login()` + `LoginAttemptRepository` + tabela `login_attempts` (`docker/db/01-schema.sql`): blokada od 4. nieudanej próby pary e-mail + IP albo od 20. z jednego IP w oknie 15 min; sprawdzenie przed `password_verify()`; odpowiedź 429 z `Retry-After`; e-mail zapisany jako SHA-256; IP tylko z `REMOTE_ADDR` (`Request::clientIp()`), więc `X-Forwarded-For` nie obchodzi limitu | T-053: próby 1–3 → 401, 4 i 5 → 429 `Retry-After: 900` („Zbyt wiele nieudanych prób logowania. Spróbuj ponownie za 15 min.”), poprawne hasło w trakcie blokady → 429, inny e-mail z tego IP → 303; PHPUnit `RequestTest::testClientIpUsesOnlyRemoteAddr` |
| B4 | walidacja złożoności hasła (minimalna długość) | zrealizowane | `AuthService::PASSWORD_MIN = 8`, `PASSWORD_MAX = 72` bajty (limit bcrypt), odrzucony bajt `\0`; bez wymogu klas znaków (cyfra, wielka litera) | PHPUnit `AuthServiceValidationTest::testTooShortPassword`, `testNulByteInPasswordIsRejected` |
| C4 | rejestracja sprawdza e-mail w bazie, ale komunikat tego nie zdradza | **otwarte** | `AuthService::registerBuyer()`/`registerCompany()` zwracają 409 z `validation.email_taken`, a udana rejestracja od razu loguje, więc odpowiedzi dla wolnego i zajętego adresu się różnią | T-053: `POST /register` z `kupujacy1@example.com` → 409 „Konto z tym adresem e-mail już istnieje.” Plan: T-100, wariant C' (bez automatycznego logowania, zawsze 303 na `/login` z tym samym komunikatem, zajęty adres dostaje e-mail „Masz już konto”) |
| D4 | kodowanie wyjścia w widokach (XSS) | zrealizowane | `$e()` = `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` w `public/views/layout.html.php` i we wszystkich widokach; bez escapowania wychodzą tylko liczby rzutowane na `int`, stałe klasy CSS i `json_encode(..., JSON_HEX_TAG \| JSON_HEX_AMP)`; CSP bez `unsafe-inline` dla skryptów | T-051 „XSS” (zawsze `&lt;`); PHPUnit `ThemeScriptCspHashTest` (hash jedynego skryptu inline w CSP) |
| E4 | brak śladu stosu i wersji dla użytkownika | zrealizowane | `docker/php/Dockerfile`: `display_errors = Off`, `log_errors = On`, `expose_php = Off`; `ErrorController::handleServerError()` (500 bez szczegółów); Nginx `server_tokens off`, `fastcgi_hide_header X-Powered-By` | T-051 „Błąd 500 (zatrzymana baza)”, „Nagłówki” (brak wersji nginx i `X-Powered-By`) |
| A5 | sensowne kody HTTP | zrealizowane | `HttpException` + `ErrorController` (400, 401 → 303 na `/login` w HTML, 403, 404, 500), `ValidationException` (409, 422), `BidException` (JSON 403/404/409/422), 429 przy blokadzie logowania | T-051 wiersze „303 na /login”, „401 JSON”, „403”, „400”, „404”; PHPUnit `RoutingTest::testInvalidIdGives400`, `testUnknownRouteGives404`, `RequestTest::testInvalidUtf8InQueryAndPostIsBadRequest` |
| B5 | hasło nie trafia do widoku ani `var_dump` | zrealizowane | `public/views/partials/form-field.html.php`: pole `type="password"` ma zawsze pustą wartość; kontrolery przekazują do widoku tylko `old` bez haseł; w kodzie brak `var_dump`/`print_r` (`git grep`) | T-051 „Hasła” (brak wartości hasła w formularzu po błędzie) |
| C5 | z bazy tylko potrzebne kolumny | zrealizowane | repozytoria mają listy kolumn (`COLUMNS`, `columns()`, `summaryColumns()`) | przegląd kodu: `git grep -n -i "select \*" -- src bin public` bez trafień |
| D5 | poprawne wylogowanie | zrealizowane | `POST /logout` z CSRF, `AppController::logOutUser()`: `$_SESSION = []`, ciasteczko z datą w przeszłości, `session_destroy()`; strony chronione z `Cache-Control: no-store` | T-051 „Wylogowanie”; T-053: po wylogowaniu stare ciasteczko na `/my-bids` → 303 na `/login` |
| E5 | log nieudanych logowań (bez haseł) i blokada po więcej niż 3 próbach | zrealizowane | `AuthService::logFailedLogin()`: jedna linia `WARNING auth=failed ip=... email_hash=... reason=bad_credentials\|locked`; blokada jak w A4 (od 4. próby pary) | T-053: w `docker compose logs php` 4 linie `reason=bad_credentials` i 2 `reason=locked`, bez hasła i jawnego e-maila; tabela `login_attempts` ma 4 wiersze (próby odrzucone blokadą nie wydłużają blokady) |

### Bezpieczeństwo spoza karty (kryterium 27)

| Obszar | Gdzie w kodzie | Dowód |
|---|---|---|
| Autoryzacja po stronie serwera | `AppController::requireLogin()`/`requireRole()` na początku chronionych akcji; `CompanyController::requireApprovedCompany()`; właściciel aukcji sprawdzany w `AuctionDeletionService`, zwycięzca w `WonAuctionService::forWinner()`; rola i blokada konta w `BidService` | T-051 „Gość na…”, „Kupujący na `/admin`…”, „Usunięcie cudzej aukcji”, „IDOR”, „Mass assignment”; PHPUnit `BidServiceGuardTest::testNonBuyerRoleGets403` |
| Bezpieczny upload zdjęć | `UploadService`: kod błędu PHP, rozmiar do 5 MB, rzeczywisty MIME z `finfo`, rozszerzenie zgodne z MIME, `getimagesize()`, `is_uploaded_file()`, losowa nazwa `bin2hex(random_bytes(16))`, w bazie tylko ścieżka; Nginx wykonuje PHP tylko przez `/index.php` | T-051 „Upload” (dwa wiersze); PHPUnit `UploadServiceTest` (m.in. `testRejectsWrongRealMimeDespiteImageNameAndClientType`, `testClientNameDoesNotLeakIntoStoredName`) |
| Nagłówki bezpieczeństwa | `docker/nginx/security-headers.conf`: `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, CSP (`script-src 'self'` + hash, `frame-ancestors 'none'`, `form-action 'self'`) | T-051 „Nagłówki”; T-053 `curl -I` |
| Otwarte przekierowanie | `LanguageService::safeBackPath()` i `SecurityController::safeNext()`: tylko ścieżka lokalna | T-051 „Otwarty redirect” |
| Pliki poza `public/` | Nginx: `root /app/public`, inne pliki `.php` → 404, pliki ukryte `deny all` | T-051 „Pliki poza `public/`” |

Otwarte pola mają decyzje: E1 i D3 zamknie T-099 (lokalny HTTPS) oraz T-057 (Caddy w produkcji), C4 zamknie T-100.

## Zasady developmentu

- Każde zadanie z tablicy zadań (`T-NNN`) na własnej gałęzi: `feature/T-…`, `fix/T-…`, `docs/T-…`, `test/T-…`,
  `refactor/T-…`, `chore/T-…`; nigdy bezpośrednio na `main`.
- Małe, logiczne commity po angielsku z prefiksem i numerem zadania, np. `feat: add bid repository (T-016)`.
- Zmiany trafiają do `main` przez Pull Request scalany opcją „Create a merge commit” (bez squash i bez
  `push --force`); PR ma opis, kroki „Jak sprawdzić” i listę rzeczy niesprawdzonych.
- Przed PR: `php -l` zmienionych plików, testy PHPUnit, sprawdzenie w przeglądarce przypadku poprawnego,
  błędnego i nieistniejącej trasy oraz logów `docker compose logs`.
- Sekrety wyłącznie w `.env` (poza repozytorium); nowe zmienne opisane w `.env.example`.
- Backend wyłącznie obiektowy, bez zewnętrznych bibliotek PHP (Composer tylko do autoloadu i PHPUnit);
  kolory i odstępy tylko jako zmienne CSS.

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
| 1 | Zapisany motyw nie jest odtwarzany po przeładowaniu strony: `<html>` nie dostaje `data-theme`, strona jest jasna, a przełącznik pokazuje „Ciemny" ([zrzut](readme-assets/wcag/bug-theme-not-restored-on-load.jpg)). Przyczyna: skrypt anti-FOUC w `layout.html.php` został zmieniony w T-091, a hash w nagłówku CSP (`docker/nginx/security-headers.conf`, T-106) dotyczy starej treści, więc przeglądarka blokuje skrypt. Hash aktualnej treści (LF): `sha256-KoHTB3XXQIUuQfLUjtuqNtGPrvJRHY6tHvmrk4Z9xKU=` | 1.4.1/1.4.3 (preferencje użytkownika), kryterium 16 | Wybierz „Ciemny", przeładuj dowolną stronę | Podmienić hash w CSP na aktualny; dodatkowo `theme.js` powinien przy starcie wywołać `applyMode(getMode())` jako zabezpieczenie | poprawione 10.12.2026 w T-122 (nowy hash w `docker/nginx/security-headers.conf`, końce linii LF w `.gitattributes`, test `ThemeScriptCspHashTest` pilnuje zgodności hasha), sprawdzone ręcznie w Chrome |
| 2 | `/company`: miniatury aukcji mają `alt` identyczny z tytułem aukcji obok (axe `image-redundant-alt`, minor, 10 elementów) | best-practice (H67) | Zaloguj się jako `firma1@example.com`, otwórz `/company` | Ustawić `alt=""` na miniaturze w wierszu, gdzie tytuł jest już tekstem linku | otwarte |
| 3 | Zmiana motywu przełącznikiem wywołuje przejścia CSS; w trakcie animacji narzędzia mierzące kontrast dają fałszywe wyniki | – | – | brak działania, tylko uwaga do metody pomiaru | zamknięte (nie jest błędem) |

Poprawka problemu 1 (T-122) została sprawdzona ręcznie; ponownego przebiegu axe-core po poprawce nie wykonano,
więc liczby w tabeli wyżej pochodzą z audytu z 10.12.2026 sprzed T-122. Problem 2 czeka na poprawkę w widoku
panelu firmy.

### Czego raport nie obejmuje

Lighthouse, widoków mobilnych, widoków `/my-bids`, `/notifications`, `/auctions/{id}/won` i stron błędów, testu
czytnikiem ekranu oraz pełnej ręcznej kontroli kontrastu pól formularza i tekstu pomocniczego (axe oznaczył część
elementów jako „do oceny"; poza opisanymi wyżej nie było takich przypadków). Wynik axe nie zastępuje testów
z technologiami asystującymi.

## Zrzuty ekranu

Do uzupełnienia w T-056: co najmniej 5 zrzutów wersji web i 5 wersji mobilnej z działającej aplikacji
(w katalogu `readme-assets/`). Do tego czasu jedyne zrzuty realnej aplikacji to zrzuty z audytu WCAG
(wersja web, motyw jasny i ciemny) w [`readme-assets/wcag/`](readme-assets/wcag/), podlinkowane w
[raporcie WCAG](#raport-wcag).

## Wdrożenie

Do uzupełnienia w T-057 (konfiguracja produkcyjna) i T-058 (wdrożenie na serwer): aplikacja nie ma jeszcze
publicznego adresu ani pliku konfiguracji produkcyjnej. Plan zgodny z laboratorium „Deploy”: osobny plik
Compose dla produkcji z Caddy (automatyczny HTTPS i przekierowanie z HTTP), baza bez publicznego portu,
konfiguracja wyłącznie ze zmiennych środowiskowych. Link i opis trafią tutaj po wdrożeniu.

## Autorzy

- Jakub Nowak