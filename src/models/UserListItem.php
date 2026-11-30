<?php

declare(strict_types=1);

namespace App\Model;

// Wiersz listy kont w panelu administratora (docs/api.md 3.4): bez hasha hasła i bez SQL.
final class UserListItem
{
    public function __construct(
        private readonly int $id,
        private readonly string $name,
        private readonly string $email,
        private readonly Role $role,
        private readonly bool $blocked,
        private readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function isBlocked(): bool
    {
        return $this->blocked;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
