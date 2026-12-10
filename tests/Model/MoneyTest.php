<?php

declare(strict_types=1);

namespace App\Tests\Model;

use App\Model\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testFromZlotyConvertsToGrosze(): void
    {
        $this->assertSame(4_550_000, Money::fromZloty(45_500)->grosze());
    }

    public function testBoundariesAreAccepted(): void
    {
        $this->assertSame(0, (new Money(0))->grosze());
        $this->assertSame(Money::MAX_GROSZE, (new Money(Money::MAX_GROSZE))->grosze());
    }

    public function testNegativeAmountIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Money(-1);
    }

    public function testAmountAboveLimitIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Money(Money::MAX_GROSZE + 1);
    }

    public function testFromZlotyRejectsOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::fromZloty(1_000_000_001);
    }

    public function testAddReturnsNewObject(): void
    {
        $a = new Money(1000);
        $sum = $a->add(new Money(250));
        $this->assertSame(1250, $sum->grosze());
        $this->assertSame(1000, $a->grosze());
    }

    public function testAddOverLimitThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Money(Money::MAX_GROSZE))->add(new Money(1));
    }

    public function testComparisons(): void
    {
        $low = new Money(100);
        $high = new Money(200);
        $this->assertTrue($high->isGreaterThan($low));
        $this->assertFalse($low->isGreaterThan($low));
        $this->assertTrue($low->isGreaterThanOrEqual($low));
        $this->assertFalse($low->isGreaterThanOrEqual($high));
        $this->assertTrue($low->equals(new Money(100)));
        $this->assertFalse($low->equals($high));
    }

    public function testFormatWholeZloty(): void
    {
        $this->assertSame("45\u{00A0}500\u{00A0}zł", Money::fromZloty(45_500)->format());
        $this->assertSame("0\u{00A0}zł", (new Money(0))->format());
    }

    public function testFormatShowsGroszeOnlyWhenNonZero(): void
    {
        $this->assertSame("45\u{00A0}500,50\u{00A0}zł", (new Money(4_550_050))->format());
        $this->assertSame("1,05\u{00A0}zł", (new Money(105))->format());
    }
}
