<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\ValidationException;
use App\Repository\BrandRepository;
use App\Service\AuctionFormValidator;
use App\Service\Translator;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuctionFormValidatorTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));
    }

    /** SQLite bez tabeli brands: każde zapytanie o markę rzuca wyjątek, więc błędy "sprzed bazy" nie mogą jej dotknąć. */
    private function validator(bool $withBrands = true, string $language = 'pl'): AuctionFormValidator
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        if ($withBrands) {
            $pdo->exec('CREATE TABLE brands (id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL)');
            $pdo->exec("INSERT INTO brands (id, name, slug) VALUES (7, 'BMW', 'bmw')");
        }

        return new AuctionFormValidator(
            new BrandRepository($pdo),
            new Translator(dirname(__DIR__, 2) . '/lang', $language),
        );
    }

    /** @return array<string, mixed> */
    private function valid(): array
    {
        return [
            'title' => 'BMW 320d xDrive',
            'brand' => 'bmw',
            'model' => '320d',
            'year' => '2019',
            'mileageKm' => '120000',
            'fuel' => 'diesel',
            'transmission' => 'automatic',
            'originCountry' => 'DE',
            'vin' => 'wba8e11050a123456',
            'description' => "Pierwszy wlasciciel.\nSerwisowany.",
            'startingPrice' => '25000',
            'minIncrement' => '500',
            'startsAt' => '',
            'endsAt' => '2026-12-12T13:00',
        ];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, string>
     */
    private function errorsFor(array $override, int $photos = 3, bool $withBrands = true): array
    {
        try {
            $this->validator($withBrands)->validate(array_merge($this->valid(), $override), 5, $photos, $this->now);
        } catch (ValidationException $e) {
            self::assertSame(422, $e->statusCode());

            return $e->errors();
        }
        self::fail('Expected ValidationException');
    }

    public function testValidInputBuildsNewAuction(): void
    {
        $auction = $this->validator()->validate($this->valid(), 5, 3, $this->now);

        self::assertSame(5, $auction->companyId);
        self::assertSame(7, $auction->brandId);
        self::assertSame('BMW 320d xDrive', $auction->title);
        self::assertSame(2019, $auction->year);
        self::assertSame('WBA8E11050A123456', $auction->vin);
        self::assertSame(2_500_000, $auction->startingPrice->grosze());
        self::assertSame(50_000, $auction->minIncrement->grosze());
        self::assertEquals($this->now, $auction->startsAt);
        // 13:00 w Warszawie (CET, +01:00) to 12:00 UTC.
        self::assertSame('2026-12-12 12:00', $auction->endsAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i'));
    }

    public function testEmptyVinBecomesNull(): void
    {
        $auction = $this->validator()->validate(array_merge($this->valid(), ['vin' => '']), 5, 1, $this->now);

        self::assertNull($auction->vin);
    }

    public function testEmptyFormReportsRequiredFieldsWithoutTouchingDatabase(): void
    {
        $errors = $this->errorsFor(array_fill_keys(array_keys($this->valid()), ''), 0, false);

        foreach (['title', 'brand', 'model', 'year', 'mileageKm', 'fuel', 'transmission', 'originCountry', 'startingPrice', 'minIncrement', 'endsAt'] as $field) {
            self::assertSame('To pole jest wymagane.', $errors[$field], $field);
        }
        self::assertSame('Wybierz co najmniej jedno zdjęcie.', $errors['photos']);
        self::assertArrayNotHasKey('vin', $errors);
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function invalidFields(): array
    {
        return [
            'title too short' => [['title' => 'abcd'], 'title', 'Minimalna liczba znaków: 5.'],
            'title too long' => [['title' => str_repeat('a', 121)], 'title', 'Maksymalna liczba znaków: 120.'],
            'title control char' => [['title' => "Auto\x07auto"], 'title', 'Niepoprawny format.'],
            'title as array' => [['title' => ['x']], 'title', 'To pole jest wymagane.'],
            'year before 1950' => [['year' => '1949'], 'year', 'Wartość nie może być mniejsza niż 1950.'],
            'year after next year' => [['year' => '2028'], 'year', 'Wartość nie może być większa niż 2027.'],
            'year not a number' => [['year' => '20x9'], 'year', 'Podaj poprawną liczbę.'],
            'year leading zero' => [['year' => '02019'], 'year', 'Podaj poprawną liczbę.'],
            'mileage negative' => [['mileageKm' => '-1'], 'mileageKm', 'Podaj poprawną liczbę.'],
            'mileage too big' => [['mileageKm' => '2000001'], 'mileageKm', 'Wartość nie może być większa niż 2000000.'],
            'unknown fuel' => [['fuel' => 'steam'], 'fuel', 'Wybierz wartość z listy.'],
            'unknown transmission' => [['transmission' => 'cvt'], 'transmission', 'Wybierz wartość z listy.'],
            'country outside list' => [['originCountry' => 'PL'], 'originCountry', 'Wybierz wartość z listy.'],
            'country lowercase' => [['originCountry' => 'de'], 'originCountry', 'Wybierz wartość z listy.'],
            'vin too short' => [['vin' => 'WBA8E11050A12345'], 'vin', 'Niepoprawny format.'],
            'vin with letter I' => [['vin' => 'IBA8E11050A123456'], 'vin', 'Niepoprawny format.'],
            'description too long' => [['description' => str_repeat('a', 5001)], 'description', 'Maksymalna liczba znaków: 5000.'],
            'description control char' => [['description' => "a\x00b"], 'description', 'Niepoprawny format.'],
            'price below minimum' => [['startingPrice' => '99'], 'startingPrice', 'Wartość nie może być mniejsza niż 100.'],
            'price above maximum' => [['startingPrice' => '10000001'], 'startingPrice', 'Wartość nie może być większa niż 10000000.'],
            'increment outside list' => [['minIncrement' => '300'], 'minIncrement', 'Wybierz wartość z listy.'],
            'increment below minimum' => [['minIncrement' => '50'], 'minIncrement', 'Wartość nie może być mniejsza niż 100.'],
            'increment above maximum' => [['minIncrement' => '2001'], 'minIncrement', 'Wartość nie może być większa niż 2000.'],
        ];
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('invalidFields')]
    public function testInvalidFieldIsRejected(array $override, string $field, string $message): void
    {
        $errors = $this->errorsFor($override);

        self::assertSame($message, $errors[$field]);
        self::assertSame([$field], array_keys($errors));
    }

    /** @return array<string, array{string, string}> */
    public static function boundaryValues(): array
    {
        return [
            'title min' => ['title', 'abcde'],
            'title max' => ['title', str_repeat('a', 120)],
            'year min' => ['year', '1950'],
            'year next year' => ['year', '2027'],
            'mileage zero' => ['mileageKm', '0'],
            'mileage max' => ['mileageKm', '2000000'],
            'price min' => ['startingPrice', '100'],
            'price max' => ['startingPrice', '10000000'],
            'increment min' => ['minIncrement', '100'],
            'increment max' => ['minIncrement', '2000'],
            'description max' => ['description', str_repeat('a', 5000)],
        ];
    }

    #[DataProvider('boundaryValues')]
    public function testBoundaryValueIsAccepted(string $field, string $value): void
    {
        $auction = $this->validator()->validate(array_merge($this->valid(), [$field => $value]), 5, 1, $this->now);

        self::assertSame(5, $auction->companyId);
    }

    public function testUnknownBrandSlugIsInvalidChoice(): void
    {
        self::assertSame('Wybierz wartość z listy.', $this->errorsFor(['brand' => 'audi'])['brand']);
    }

    public function testMalformedBrandSlugNeverReachesDatabase(): void
    {
        // Pusta SQLite rzuciłaby wyjątek przy zapytaniu; wzorzec slug odrzuca wartość wcześniej.
        $errors = $this->errorsFor(['brand' => "bmw' OR 1=1"], 1, false);

        self::assertSame('Wybierz wartość z listy.', $errors['brand']);
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function invalidDates(): array
    {
        return [
            'start unparsable' => [['startsAt' => 'jutro'], 'startsAt', 'Podaj poprawną datę i godzinę.'],
            'start not in calendar' => [['startsAt' => '2026-02-30T10:00'], 'startsAt', 'Podaj poprawną datę i godzinę.'],
            'start more than 5 min ago' => [['startsAt' => '2026-12-10T12:54'], 'startsAt', 'Początek aukcji nie może być w przeszłości.'],
            'end missing' => [['endsAt' => ''], 'endsAt', 'To pole jest wymagane.'],
            'end unparsable' => [['endsAt' => '12.12.2026'], 'endsAt', 'Podaj poprawną datę i godzinę.'],
            'end under 1 hour' => [['endsAt' => '2026-12-10T13:59'], 'endsAt', 'Aukcja musi trwać co najmniej godzinę.'],
            'end over 30 days' => [['endsAt' => '2027-01-09T13:01'], 'endsAt', 'Aukcja może trwać najwyżej 30 dni.'],
        ];
    }

    /** @param array<string, string> $override */
    #[DataProvider('invalidDates')]
    public function testInvalidDateIsRejected(array $override, string $field, string $message): void
    {
        self::assertSame($message, $this->errorsFor($override)[$field]);
    }

    public function testDurationBoundariesAreInclusive(): void
    {
        // now = 13:00 w Warszawie; dokładnie 1 godzina i dokładnie 30 dni są dozwolone.
        $min = $this->validator()->validate(array_merge($this->valid(), ['endsAt' => '2026-12-10T14:00']), 5, 1, $this->now);
        $max = $this->validator()->validate(array_merge($this->valid(), ['endsAt' => '2027-01-09T13:00']), 5, 1, $this->now);

        self::assertSame('2026-12-10 14:00', $min->endsAt->setTimezone(new \DateTimeZone('Europe/Warsaw'))->format('Y-m-d H:i'));
        self::assertSame('2027-01-09 13:00', $max->endsAt->setTimezone(new \DateTimeZone('Europe/Warsaw'))->format('Y-m-d H:i'));
    }

    public function testStartWithinFiveMinutesInThePastIsAccepted(): void
    {
        $auction = $this->validator()->validate(array_merge($this->valid(), ['startsAt' => '2026-12-10T12:55']), 5, 1, $this->now);

        self::assertSame('2026-12-10 11:55', $auction->startsAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i'));
    }

    public function testEndIsNotComparedWithBrokenStart(): void
    {
        // Zły początek: błąd tylko przy startsAt, koniec nie jest porównywany z nim.
        $errors = $this->errorsFor(['startsAt' => '2026-12-01T10:00', 'endsAt' => '2026-12-10T13:30']);

        self::assertSame(['startsAt'], array_keys($errors));
    }

    public function testPhotoCountLimits(): void
    {
        self::assertSame('Wybierz co najmniej jedno zdjęcie.', $this->errorsFor([], 0)['photos']);
        self::assertSame('Możesz dodać najwyżej 8 zdjęć.', $this->errorsFor([], 9)['photos']);
        self::assertSame(5, $this->validator()->validate($this->valid(), 5, 8, $this->now)->companyId);
    }

    public function testMessagesFollowTranslatorLanguage(): void
    {
        try {
            $this->validator(true, 'en')->validate(array_merge($this->valid(), ['title' => 'abc']), 5, 1, $this->now);
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame('Minimum number of characters: 5.', $e->errors()['title']);
        }
    }
}
