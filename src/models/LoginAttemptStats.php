<?php

declare(strict_types=1);

namespace App\Model;

/*
Nieudane próby logowania w oknie czasowym (docs/api.md, 2.4): ile ich było dla pary e-mail + IP
i dla samego IP oraz za ile sekund wygaśnie najstarsza z nich (null, gdy prób brak). Bez SQL.
*/
final class LoginAttemptStats
{
    public function __construct(
        private readonly int $pairCount,
        private readonly int $ipCount,
        private readonly ?int $pairSecondsToExpiry,
        private readonly ?int $ipSecondsToExpiry,
    ) {
    }

    public function getPairCount(): int
    {
        return $this->pairCount;
    }

    public function getIpCount(): int
    {
        return $this->ipCount;
    }

    public function getPairSecondsToExpiry(): ?int
    {
        return $this->pairSecondsToExpiry;
    }

    public function getIpSecondsToExpiry(): ?int
    {
        return $this->ipSecondsToExpiry;
    }
}
