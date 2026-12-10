<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Support\MailText;
use PHPUnit\Framework\TestCase;

final class MailTextTest extends TestCase
{
    public function testControlCharactersBecomeSingleSpace(): void
    {
        $this->assertSame('BMW 320d Bcc: x@example.com', MailText::singleLine("BMW 320d\r\n\r\nBcc: x@example.com"));
    }

    public function testPlainTextIsKeptAndTrimmed(): void
    {
        $this->assertSame('Przebito: Audi A4', MailText::singleLine("  Przebito: Audi A4\t"));
    }
}
