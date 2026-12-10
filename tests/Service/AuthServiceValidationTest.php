<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\ValidationException;
use App\Repository\CompanyRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Service\Translator;
use App\Service\WelcomeMailService;
use App\Tests\Support\FakeMailer;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
Walidacja AuthService przed bazą: SQLite bez tabel rzuciłby PDOException, gdyby serwis sięgnął do repozytorium.
*/
final class AuthServiceValidationTest extends TestCase
{
    private FakeMailer $mailer;

    private function service(): AuthService
    {
        $pdo = ModelFactory::emptyPdo();
        $this->mailer = new FakeMailer();
        $lang = dirname(__DIR__, 2) . '/lang';

        return new AuthService(
            new UserRepository($pdo),
            new CompanyRepository($pdo),
            $pdo,
            new Translator($lang, 'pl'),
            new WelcomeMailService($this->mailer, $lang, 'http://localhost:8080'),
            new LoginAttemptRepository($pdo),
        );
    }

    /**
     * @param callable(AuthService): mixed $call
     * @return array<string, string>
     */
    private function errors(callable $call): array
    {
        try {
            $call($this->service());
            self::fail('ValidationException expected');
        } catch (ValidationException $exception) {
            self::assertSame(422, $exception->statusCode());
            self::assertSame(0, $this->mailer->sent);

            return $exception->errors();
        }
    }

    /** @return list<string> */
    private function buyerFields(string $name = 'Jan Kowalski', string $email = 'jan@example.com', string $pass = 'secret123', string $repeat = 'secret123'): array
    {
        return array_keys($this->errors(fn (AuthService $s) => $s->registerBuyer($name, $email, $pass, $repeat, 'pl')));
    }

    /** @return list<string> */
    private function companyFields(string $company = 'Auto Sp. z o.o.', string $city = 'Krakow', string $phone = '+48 123 456 789'): array
    {
        return array_keys($this->errors(fn (AuthService $s) => $s->registerCompany(
            'Jan Kowalski', 'firma@example.com', 'secret123', 'secret123', $company, $city, $phone, 'pl',
        )));
    }

    public function testEmptyBuyerFormReportsEveryField(): void
    {
        self::assertSame(['name', 'email', 'password', 'passwordRepeat'], $this->buyerFields('', '', '', ''));
    }

    /** @return array<string, array{string}> */
    public static function badEmails(): array
    {
        return [
            'no at' => ['jan.example.com'],
            'no domain' => ['jan@'],
            'spaces inside' => ['jan kowalski@example.com'],
            'too long' => [str_repeat('a', 250) . '@example.com'],
        ];
    }

    #[DataProvider('badEmails')]
    public function testBadEmailFormat(string $email): void
    {
        self::assertSame(['email'], $this->buyerFields(email: $email));
    }

    public function testTooShortPassword(): void
    {
        self::assertSame(['password'], $this->buyerFields(pass: 'abc', repeat: 'abc'));
    }

    public function testTooLongPasswordInBytes(): void
    {
        $long = str_repeat('a', AuthService::PASSWORD_MAX + 1);

        self::assertSame(['password'], $this->buyerFields(pass: $long, repeat: $long));
    }

    public function testPasswordsDiffer(): void
    {
        self::assertSame(['passwordRepeat'], $this->buyerFields(repeat: 'other-secret'));
    }

    public function testTooLongAndTooShortName(): void
    {
        self::assertSame(['name'], $this->buyerFields(name: str_repeat('a', AuthService::NAME_MAX + 1)));
        self::assertSame(['name'], $this->buyerFields(name: 'J'));
    }

    /** @return array<string, array{string}> */
    public static function controlCharacterNames(): array
    {
        return ['newline' => ["Jan\nBcc: x"], 'nul' => ["Ja\0n"], 'tab' => ["Ja\tn"], 'del' => ["Ja\x7Fn"]];
    }

    #[DataProvider('controlCharacterNames')]
    public function testControlCharactersInNameAreRejected(string $name): void
    {
        self::assertSame(['name'], $this->buyerFields(name: $name));
    }

    public function testNulByteInPasswordIsRejected(): void
    {
        self::assertSame(['password'], $this->buyerFields(pass: "secret\x00123", repeat: "secret\x00123"));
    }

    public function testCompanyFieldsAreValidated(): void
    {
        self::assertSame(['companyName'], $this->companyFields(company: ''));
        self::assertSame(['companyName'], $this->companyFields(company: str_repeat('a', AuthService::COMPANY_NAME_MAX + 1)));
        self::assertSame(['city'], $this->companyFields(city: "Kra\nkow"));
        self::assertSame(['city'], $this->companyFields(city: str_repeat('a', AuthService::CITY_MAX + 1)));
        self::assertSame(['phone'], $this->companyFields(phone: 'abc'));
    }

    public function testAccountAndCompanyErrorsAreMerged(): void
    {
        $errors = $this->errors(fn (AuthService $s) => $s->registerCompany('', 'zly', 'x', '', '', '', '', 'pl'));

        self::assertEqualsCanonicalizing(['name', 'email', 'password', 'passwordRepeat', 'companyName', 'city'], array_keys($errors));
    }

    public function testLoginWithEmptyFields(): void
    {
        $errors = $this->errors(fn (AuthService $s) => $s->login('', '', '127.0.0.1'));

        self::assertSame(['email', 'password'], array_keys($errors));
    }

    public function testLoginWithBadEmailFormat(): void
    {
        $errors = $this->errors(fn (AuthService $s) => $s->login('not-an-email', 'secret123', '127.0.0.1'));

        self::assertSame(['email'], array_keys($errors));
    }

    public function testLoginWithValidFormatReachesDatabase(): void
    {
        $this->expectException(\PDOException::class);

        $this->service()->login('jan@example.com', 'secret123', '127.0.0.1');
    }

    public function testValidBuyerDataReachesDatabase(): void
    {
        $this->expectException(\PDOException::class);

        $this->service()->registerBuyer('Jan Kowalski', 'jan@example.com', 'secret123', 'secret123', 'pl');
    }
}
