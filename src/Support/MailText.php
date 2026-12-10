<?php

declare(strict_types=1);

namespace App\Support;

/*
Pomocnik dla tekstów trafiających do nagłówków e-maila (temat). Wspólny dla OutbidNotifier
i WonNotifier, które składają temat z tytułu aukcji wpisanego przez firmę.
*/
final class MailText
{
    private function __construct()
    {
    }

    // Zamienia łamania linii i inne znaki sterujące na spację, żeby temat był jedną linią.
    public static function singleLine(string $text): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
    }
}
