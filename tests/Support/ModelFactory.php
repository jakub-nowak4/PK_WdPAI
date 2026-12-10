<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Model\Auction;
use App\Model\AuctionStatus;
use App\Model\Bid;
use App\Model\Fuel;
use App\Model\Money;
use App\Model\Role;
use App\Model\Transmission;
use App\Model\User;

/*
Budowanie modeli do testów reguł bez bazy. Kwoty w groszach.
*/
final class ModelFactory
{
    public static function auction(int $startingGrosze = 1_000_000, int $incrementGrosze = 50_000, int $companyId = 1): Auction
    {
        $time = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));

        return new Auction(
            1, $companyId, 1, 'BMW 320d', '320d', 2019, 120000, Fuel::Diesel, Transmission::Automatic, 'DE', null,
            'Opis', new Money($startingGrosze), new Money($incrementGrosze), $time, $time->modify('+1 day'),
            $time->modify('+1 day'), AuctionStatus::Active, null, null, $time,
        );
    }

    public static function bid(int $amountGrosze, int $userId = 5): Bid
    {
        return new Bid(1, 1, $userId, new Money($amountGrosze), new \DateTimeImmutable('2026-12-10 12:30:00', new \DateTimeZone('UTC')));
    }

    public static function user(Role $role = Role::Buyer, bool $blocked = false): User
    {
        return new User(7, 'jan@example.com', 'hash', 'Jan', $role, 'pl', new \DateTimeImmutable('2026-01-01'), $blocked);
    }

    /** SQLite bez tabel: każde zapytanie rzuca wyjątek, więc test pilnuje, że serwis nie sięgnął do bazy. */
    public static function emptyPdo(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);

        return $pdo;
    }
}
