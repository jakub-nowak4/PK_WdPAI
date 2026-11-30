<?php

declare(strict_types=1);

namespace App\Exception;

/*
Konto zablokowane przez administratora, rzucane po poprawnym haśle (docs/api.md, 2.4 i 3.4).
Komunikat jest już przetłumaczony. Kontroler odpowiada statusem 403 i ponownie wyświetla formularz.
*/
final class AccountBlockedException extends \RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 403);
    }
}
