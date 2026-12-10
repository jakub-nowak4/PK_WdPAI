<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\BidException;
use App\Model\Money;
use App\Model\Role;
use App\Repository\AuctionRepository;
use App\Repository\BidRepository;
use App\Repository\CompanyRepository;
use App\Repository\NotificationRepository;
use App\Service\BidService;
use App\Service\Translator;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
Ścieżki placeBid() przed BEGIN. Baza to SQLite bez tabel: gdyby serwis sięgnął do niej przed walidacją,
test skończyłby się błędem PDO zamiast BidException.
*/
final class BidServiceGuardTest extends TestCase
{
    private function service(): BidService
    {
        $pdo = ModelFactory::emptyPdo();

        return new BidService(
            new AuctionRepository($pdo),
            new BidRepository($pdo),
            new CompanyRepository($pdo),
            new NotificationRepository($pdo),
            $pdo,
            new Translator(dirname(__DIR__, 2) . '/lang', 'pl'),
        );
    }

    private function assertRejected(mixed $amount, Role $role, bool $blocked, int $status, string $code): void
    {
        try {
            $this->service()->placeBid(1, ModelFactory::user($role, $blocked), $amount);
            self::fail('BidException expected');
        } catch (BidException $exception) {
            self::assertSame($status, $exception->statusCode());
            self::assertSame($code, $exception->errorCode());
        }
    }

    /** @return array<string, array{Role}> */
    public static function nonBuyerRoles(): array
    {
        return ['dealer' => [Role::Dealer], 'admin' => [Role::Admin]];
    }

    #[DataProvider('nonBuyerRoles')]
    public function testNonBuyerRoleGets403(Role $role): void
    {
        $this->assertRejected(100_000, $role, false, 403, 'forbidden_role');
    }

    public function testBlockedBuyerGets403(): void
    {
        $this->assertRejected(100_000, Role::Buyer, true, 403, 'account_blocked');
    }

    public function testRoleIsCheckedBeforeBlockedFlag(): void
    {
        $this->assertRejected(100_000, Role::Dealer, true, 403, 'forbidden_role');
    }

    public function testBlockedIsCheckedBeforeAmount(): void
    {
        $this->assertRejected(0, Role::Buyer, true, 403, 'account_blocked');
    }

    /** @return array<string, array{mixed}> */
    public static function badAmounts(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'above max' => [Money::MAX_GROSZE + 1],
            'string' => ['1000'],
            'float' => [10.5],
            'null' => [null],
        ];
    }

    #[DataProvider('badAmounts')]
    public function testInvalidAmountGets422BeforeDatabase(mixed $amount): void
    {
        $this->assertRejected($amount, Role::Buyer, false, 422, 'amount_invalid');
    }

    public function testValidAmountPassesGuardsAndReachesDatabase(): void
    {
        // Poprawna kwota przechodzi walidację i dopiero wtedy serwis rusza bazę (tu: brak tabel => błąd PDO).
        $this->expectException(\PDOException::class);

        $this->service()->placeBid(1, ModelFactory::user(), 100_000);
    }
}
