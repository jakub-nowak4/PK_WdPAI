<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Role;
use App\Model\User;
use App\Model\UserListItem;
use DateTimeImmutable;

// Konta użytkowników (tabela users). Cały SQL dla kont jest tutaj; walidację robi AuthService.
final class UserRepository extends BaseRepository
{
    private const COLUMNS = 'id, email, password_hash, name, role, locale, created_at, is_blocked';
    // Lista dla administratora: celowo bez password_hash (docs/api.md 3.4).
    private const LIST_COLUMNS = 'id, name, email, role, is_blocked, created_at';
    private const LOCALES = ['pl', 'en'];

    public function findById(int $id): ?User
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $this->mapRow($row);
    }

    // Porównanie bez względu na wielkość liter, zgodnie z indeksem users_email_lower_uq.
    public function findByEmail(string $email): ?User
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE LOWER(email) = LOWER(:email)'
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();

        return $row === false ? null : $this->mapRow($row);
    }

    // $passwordHash to wynik password_hash() z serwisu; $email jest już znormalizowany (małe litery).
    // Duplikat e-maila kończy się PDOException z SQLSTATE 23505, którą obsługuje serwis (409).
    public function create(string $email, string $passwordHash, string $name, Role $role, string $locale): User
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (email, password_hash, name, role, locale)
             VALUES (:email, :password_hash, :name, :role, :locale)
             RETURNING ' . self::COLUMNS
        );
        $statement->execute([
            'email' => $email,
            'password_hash' => $passwordHash,
            'name' => $name,
            'role' => $role->value,
            'locale' => $locale,
        ]);

        return $this->mapRow($statement->fetch());
    }

    // Zapamiętuje język konta (język e-maili wysyłanych bez sesji, np. przez CRON).
    // Dozwolone wartości są zgodne z CHECK users_locale_chk; zwraca false, gdy konta nie ma.
    public function updateLocale(int $userId, string $locale): bool
    {
        if (!in_array($locale, self::LOCALES, true)) {
            throw new \InvalidArgumentException('Unsupported locale: ' . $locale);
        }

        $statement = $this->pdo->prepare('UPDATE users SET locale = :locale WHERE id = :id');
        $statement->execute(['locale' => $locale, 'id' => $userId]);

        return $statement->rowCount() > 0;
    }

    /**
     * Wszystkie konta dla panelu administratora, od najstarszego (bez hasha hasła).
     *
     * @return list<UserListItem>
     */
    public function findAllForAdmin(): array
    {
        $statement = $this->pdo->query(
            'SELECT ' . self::LIST_COLUMNS . ' FROM users ORDER BY created_at, id'
        );
        $items = [];

        foreach ($statement->fetchAll() as $row) {
            $items[] = new UserListItem(
                (int) $row['id'],
                (string) $row['name'],
                (string) $row['email'],
                Role::from((string) $row['role']),
                (bool) $row['is_blocked'],
                new DateTimeImmutable((string) $row['created_at']),
            );
        }

        return $items;
    }

    // Blokada nie dotyczy administratorów (role <> 'ADMIN'); false, gdy konta nie ma albo to ADMIN.
    public function setBlocked(int $id, bool $blocked): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE users SET is_blocked = :blocked WHERE id = :id AND role <> 'ADMIN'"
        );
        $statement->bindValue('blocked', $blocked, \PDO::PARAM_BOOL);
        $statement->bindValue('id', $id, \PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    // Samo DELETE bez reguł; sprawdzenie historii i transakcję prowadzi serwis (docs/api.md 3.4).
    // Konto z ofertami lub aukcjami zatrzymuje FK RESTRICT (PDOException 23001/23503).
    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapRow(array $row): User
    {
        return new User(
            (int) $row['id'],
            (string) $row['email'],
            (string) $row['password_hash'],
            (string) $row['name'],
            Role::from((string) $row['role']),
            (string) $row['locale'],
            new DateTimeImmutable((string) $row['created_at']),
            (bool) $row['is_blocked'],
        );
    }
}
