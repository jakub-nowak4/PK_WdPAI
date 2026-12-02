<?php

declare(strict_types=1);

namespace App\Exception;

/*
Operacja administratora na koncie odrzucona regułą (docs/api.md 3.4): 404 user_not_found, 409 user_has_history,
422 own_account / admin_account / is_blocked_invalid. Niesie status HTTP, kod z JSON-a, przetłumaczony komunikat
i opcjonalne pole formularza (field). UserApiController zamienia go na odpowiedź JSON.
*/
final class UserAdminException extends \RuntimeException
{
    public function __construct(
        private readonly int $statusCode,
        private readonly string $errorCode,
        string $message,
        private readonly ?string $field = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function field(): ?string
    {
        return $this->field;
    }
}
