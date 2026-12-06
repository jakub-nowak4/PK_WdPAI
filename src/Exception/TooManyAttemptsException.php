<?php

declare(strict_types=1);

namespace App\Exception;

/*
Zbyt wiele nieudanych prób logowania (docs/api.md, 2.4). Komunikat jest już przetłumaczony i taki sam
dla istniejącego i nieistniejącego konta. Kontroler odpowiada 429 z nagłówkiem Retry-After (sekundy).
*/
final class TooManyAttemptsException extends \RuntimeException
{
    public function __construct(string $message, private readonly int $retryAfterSeconds)
    {
        parent::__construct($message, 429);
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
