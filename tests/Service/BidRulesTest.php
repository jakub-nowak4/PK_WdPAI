<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Model\Money;
use App\Service\BidRules;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BidRulesTest extends TestCase
{
    private BidRules $rules;

    protected function setUp(): void
    {
        $this->rules = new BidRules();
    }

    public function testFirstBidMustReachStartingPrice(): void
    {
        self::assertSame(1_000_000, $this->rules->minNextBid(ModelFactory::auction(1_000_000, 50_000), null));
    }

    public function testNextBidIsLeadingAmountPlusIncrement(): void
    {
        $min = $this->rules->minNextBid(ModelFactory::auction(1_000_000, 50_000), ModelFactory::bid(1_200_000));

        self::assertSame(1_250_000, $min);
    }

    public function testMinNextBidIsCappedAtMaxGrosze(): void
    {
        $min = $this->rules->minNextBid(ModelFactory::auction(1_000_000, 50_000), ModelFactory::bid(Money::MAX_GROSZE - 10));

        self::assertSame(Money::MAX_GROSZE, $min);
    }

    public function testMaxAllowedLeavesRoomForNextIncrement(): void
    {
        self::assertSame(Money::MAX_GROSZE - 50_000, $this->rules->maxAllowed(ModelFactory::auction(1_000_000, 50_000)));
    }

    public function testMaxAllowedIsNeverNegative(): void
    {
        self::assertSame(0, $this->rules->maxAllowed(ModelFactory::auction(1_000_000, Money::MAX_GROSZE)));
    }

    /** @return array<string, array{string, bool}> */
    public static function extensionCases(): array
    {
        return [
            '31 s before end: no extension' => ['+31 seconds', false],
            '30 s before end: extension' => ['+30 seconds', true],
            '1 s before end: extension' => ['+1 second', true],
            'exactly at end: extension' => ['+0 seconds', true],
            'long before end: no extension' => ['+2 hours', false],
        ];
    }

    #[DataProvider('extensionCases')]
    public function testShouldExtendOnlyInLastThirtySeconds(string $endsOffset, bool $expected): void
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));

        self::assertSame($expected, $this->rules->shouldExtend($now->modify($endsOffset), $now));
    }
}
