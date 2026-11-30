<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\HttpException;
use App\Exception\UserAdminException;
use App\Model\Role;
use App\Model\UserListItem;
use App\Request;
use App\Service\Translator;
use App\Service\UserAdminService;
use App\Support\LocalTime;

/*
Zarządzanie kontami przez Fetch API (docs/api.md 3.4): GET /api/users, PATCH /api/users/{id}/block,
DELETE /api/users/{id}. Tylko ADMIN. Kolejność sprawdzeń jak w 3.2: sesja (401), CSRF w nagłówku
X-CSRF-Token (403, tylko PATCH i DELETE), rola (403), potem ciało (400/422) i reguły w UserAdminService.
Kontroler nie zawiera SQL ani reguł; błędy 400/401/403 zgłasza HttpException (ErrorController zamienia je na JSON
dla /api/*), a reguły kont to UserAdminException zamieniany tu na JSON.
*/
final class UserApiController extends AppController
{
    public function __construct(
        Translator $translator,
        private readonly UserAdminService $userAdmin,
    ) {
        parent::__construct($translator);
    }

    public function index(): void
    {
        $this->requireRole(Role::Admin);

        $this->json(200, [
            'data' => array_map($this->serialize(...), $this->userAdmin->list()),
        ]);
    }

    public function block(int $id, Request $request): void
    {
        $adminId = $this->requireAdminWithCsrf($request);
        $body = $request->jsonBody();

        if (!array_key_exists('isBlocked', $body)) {
            throw HttpException::badRequest('Missing isBlocked', 'invalid_json');
        }

        // Tylko prawdziwy bool: "true" i 1 to 422, żeby błąd klienta nie zablokował konta przez przypadek.
        if (!is_bool($body['isBlocked'])) {
            $this->jsonError(new UserAdminException(
                422,
                'is_blocked_invalid',
                $this->translator->translate('admin.users.error.is_blocked_invalid'),
                'isBlocked',
            ));

            return;
        }

        try {
            $this->userAdmin->setBlocked($adminId, $id, $body['isBlocked']);
        } catch (UserAdminException $exception) {
            $this->jsonError($exception);

            return;
        }

        $this->json(200, ['data' => ['id' => $id, 'isBlocked' => $body['isBlocked']]]);
    }

    public function delete(int $id, Request $request): void
    {
        $adminId = $this->requireAdminWithCsrf($request);

        try {
            $this->userAdmin->delete($adminId, $id);
        } catch (UserAdminException $exception) {
            $this->jsonError($exception);

            return;
        }

        $this->noContent();
    }

    // Sesja (401) -> CSRF (403 csrf_invalid) -> rola ADMIN (403 forbidden); zwraca id administratora.
    private function requireAdminWithCsrf(Request $request): int
    {
        $userId = $this->requireLogin();
        $this->verifyCsrf($request);

        if ($this->currentRole() !== Role::Admin) {
            throw HttpException::forbidden();
        }

        return $userId;
    }

    // Bez password_hash: model listy go nie zawiera (docs/api.md 3.4).
    private function serialize(UserListItem $user): array
    {
        return [
            'id' => $user->getId(),
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'role' => $user->getRole()->value,
            'isBlocked' => $user->isBlocked(),
            'createdAt' => LocalTime::iso($user->getCreatedAt()),
        ];
    }

    private function jsonError(UserAdminException $exception): void
    {
        $error = ['code' => $exception->errorCode(), 'message' => $exception->getMessage()];

        if ($exception->field() !== null) {
            $error['field'] = $exception->field();
        }

        $this->json($exception->statusCode(), ['error' => $error]);
    }
}
