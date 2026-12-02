<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\UserAdminException;
use App\Model\Role;
use App\Model\User;
use App\Model\UserListItem;
use App\Repository\UserRepository;

/*
Zarządzanie kontami przez administratora (docs/api.md 3.4): lista, blokada i usunięcie. Konta ADMIN są
chronione (własne: own_account, cudze: admin_account, oba 422). Usunięcie to transakcja: blokada wiersza konta
(FOR UPDATE), sprawdzenie historii (oferty albo firma z aukcjami -> 409), DELETE. Równoległa oferta lub aukcja
zatrzyma się na kluczu obcym RESTRICT (SQLSTATE 23001/23503), co też kończy się 409.
*/
final class UserAdminService
{
    // $pdo to to samo połączenie, na którym działa repozytorium: transakcję prowadzi serwis (docs/api.md, 1.8).
    public function __construct(
        private readonly UserRepository $users,
        private readonly \PDO $pdo,
        private readonly Translator $translator,
    ) {
    }

    /**
     * @return list<UserListItem>
     */
    public function list(): array
    {
        return $this->users->findAllForAdmin();
    }

    /**
     * Idempotentne: ustawienie tej samej wartości też się udaje.
     *
     * @throws UserAdminException 404 user_not_found, 422 own_account / admin_account
     */
    public function setBlocked(int $actingAdminId, int $userId, bool $blocked): void
    {
        $user = $this->users->findById($userId) ?? throw $this->notFound();
        $this->assertManageable($actingAdminId, $user);

        // false: konto zniknęło między odczytem a UPDATE (albo UPDATE odrzucił rolę ADMIN).
        if (!$this->users->setBlocked($userId, $blocked)) {
            throw $this->notFound();
        }
    }

    /**
     * @throws UserAdminException 404 user_not_found, 409 user_has_history, 422 own_account / admin_account
     */
    public function delete(int $actingAdminId, int $userId): void
    {
        $this->pdo->beginTransaction();

        try {
            $user = $this->users->findByIdForUpdate($userId) ?? throw $this->notFound();
            $this->assertManageable($actingAdminId, $user);

            if ($this->users->hasHistory($userId)) {
                throw $this->hasHistory();
            }

            if (!$this->users->delete($userId)) {
                throw $this->notFound();
            }

            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            // Ostatnia linia obrony: FK RESTRICT (23001 restrict_violation, 23503 foreign_key_violation).
            if ($exception instanceof \PDOException && in_array((string) $exception->getCode(), ['23001', '23503'], true)) {
                throw $this->hasHistory();
            }

            throw $exception;
        }
    }

    // Konta administratorów nie podlegają blokadzie ani usunięciu; własne konto ma osobny komunikat.
    private function assertManageable(int $actingAdminId, User $user): void
    {
        if ($user->getId() === $actingAdminId) {
            throw new UserAdminException(
                422,
                'own_account',
                $this->translator->translate('admin.users.error.own_account'),
            );
        }

        if ($user->getRole() === Role::Admin) {
            throw new UserAdminException(
                422,
                'admin_account',
                $this->translator->translate('admin.users.error.admin_account'),
            );
        }
    }

    private function notFound(): UserAdminException
    {
        return new UserAdminException(
            404,
            'user_not_found',
            $this->translator->translate('admin.users.error.not_found'),
        );
    }

    private function hasHistory(): UserAdminException
    {
        return new UserAdminException(
            409,
            'user_has_history',
            $this->translator->translate('admin.users.error.has_history'),
        );
    }
}
