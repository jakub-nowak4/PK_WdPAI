<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Pilnuje, zeby hash w CSP (docker/nginx/security-headers.conf) zgadzal sie z inline-skryptem
 * motywu w layoucie (T-122). Inaczej przegladarka blokuje skrypt i pojawia sie blysk motywu.
 */
final class ThemeScriptCspHashTest extends TestCase
{
    private const LAYOUT = __DIR__ . '/../public/views/layout.html.php';
    private const CSP = __DIR__ . '/../docker/nginx/security-headers.conf';

    private function inlineScriptHash(): string
    {
        $layout = (string) file_get_contents(self::LAYOUT);
        self::assertSame(
            1,
            preg_match_all('#<script>(.*?)</script>#s', $layout, $matches),
            'Layout ma miec dokladnie jeden inline-skrypt bez atrybutow.'
        );

        // Tekst jak w repozytorium (LF); CRLF z checkoutu na Windows nie zmienia wyniku tego testu.
        $script = str_replace("\r\n", "\n", $matches[1][0]);

        return 'sha256-' . base64_encode(hash('sha256', $script, true));
    }

    public function testCspContainsHashOfInlineThemeScript(): void
    {
        $csp = (string) file_get_contents(self::CSP);

        self::assertStringContainsString(
            "'" . $this->inlineScriptHash() . "'",
            $csp,
            'Zmieniono inline-skrypt motywu: zaktualizuj hash w docker/nginx/security-headers.conf.'
        );
    }

    public function testLayoutFileUsesLfLineEndings(): void
    {
        $layout = (string) file_get_contents(self::LAYOUT);

        self::assertStringNotContainsString(
            "\r",
            $layout,
            'Layout ma CRLF: serwowane bajty nie zgodza sie z hashem CSP (patrz .gitattributes).'
        );
    }
}
