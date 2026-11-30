<?php
/**
 * Panel administratora, zakladka „Uzytkownicy": GET /admin/users.
 * Zmienne od AdminController::users(): $activeTab ('users'), $t, $e. Lista kont nie jest
 * renderowana w PHP: laduje ja przegladarka przez GET /api/users (docs/api.md, 3.4).
 */
$e = $e ?? static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$t = $t ?? static fn (string $key, string $default = ''): string => $default;
$activeTab = (string) ($activeTab ?? 'users');
?>
<main class="page page--admin" id="main-content" data-active-tab="<?= $e($activeTab) ?>">
    <header class="page__header">
        <div>
            <p class="page__eyebrow"><?= $e($t('admin.eyebrow', 'Administrator')) ?></p>
            <h1 class="page__title"><?= $e($t('admin.users.title', 'Użytkownicy')) ?></h1>
        </div>
    </header>

    <nav class="tabs" aria-label="<?= $e($t('admin.tabs.nav', 'Sekcje panelu administratora')) ?>">
        <a class="tabs__item" href="/admin"><?= $e($t('admin.tab.companies', 'Firmy')) ?></a>
        <a class="tabs__item tabs__item--active" href="/admin/users" aria-current="page"><?= $e($t('admin.tab.users', 'Użytkownicy')) ?></a>
    </nav>

    <section class="card" aria-labelledby="admin-users-title"
             data-users-root
             data-url="/api/users"
             data-msg-loading="<?= $e($t('admin.users.loading', 'Ładowanie użytkowników…')) ?>"
             data-msg-empty="<?= $e($t('admin.users.empty', 'Brak użytkowników.')) ?>"
             data-msg-network="<?= $e($t('admin.users.error.network', 'Brak połączenia z serwerem. Spróbuj ponownie.')) ?>"
             data-msg-generic="<?= $e($t('admin.users.error.generic', 'Nie udało się wykonać operacji.')) ?>"
             data-msg-blocked-ok="<?= $e($t('admin.users.blocked_ok', 'Konto zostało zablokowane.')) ?>"
             data-msg-unblocked-ok="<?= $e($t('admin.users.unblocked_ok', 'Konto zostało odblokowane.')) ?>"
             data-msg-deleted-ok="<?= $e($t('admin.users.deleted_ok', 'Konto zostało usunięte.')) ?>"
             data-label-active="<?= $e($t('admin.users.status.active', 'Aktywne')) ?>"
             data-label-blocked="<?= $e($t('admin.users.status.blocked', 'Zablokowane')) ?>"
             data-label-block="<?= $e($t('admin.users.block_label', 'Zablokuj użytkownika {email}')) ?>"
             data-label-unblock="<?= $e($t('admin.users.unblock_label', 'Odblokuj użytkownika {email}')) ?>"
             data-label-delete="<?= $e($t('admin.users.delete_label', 'Usuń użytkownika {email}')) ?>"
             data-label-protected="<?= $e($t('admin.users.protected', 'Konto administratora jest chronione')) ?>"
             data-confirm-text="<?= $e($t('admin.users.confirm_text', 'Czy na pewno usunąć konto {email}? Tej operacji nie można cofnąć.')) ?>"
             data-role-admin="<?= $e($t('admin.users.role.admin', 'Administrator')) ?>"
             data-role-buyer="<?= $e($t('admin.users.role.buyer', 'Kupujący')) ?>"
             data-role-dealer="<?= $e($t('admin.users.role.dealer', 'Firma')) ?>">
        <h2 class="card__title" id="admin-users-title"><?= $e($t('admin.users.list_title', 'Konta użytkowników')) ?></h2>

        <p class="alert alert--info" role="status" aria-live="polite" data-users-status hidden></p>
        <p class="alert alert--error" role="alert" data-users-error hidden></p>

        <table class="data-table" data-users-table hidden>
            <caption class="visually-hidden"><?= $e($t('admin.users.caption', 'Lista użytkowników')) ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?= $e($t('admin.users.col.name', 'Użytkownik')) ?></th>
                    <th scope="col"><?= $e($t('admin.users.col.email', 'E-mail')) ?></th>
                    <th scope="col"><?= $e($t('admin.users.col.role', 'Rola')) ?></th>
                    <th scope="col"><?= $e($t('admin.users.col.status', 'Status')) ?></th>
                    <th scope="col"><?= $e($t('admin.users.col.actions', 'Akcje')) ?></th>
                </tr>
            </thead>
            <tbody data-users-body></tbody>
        </table>
    </section>

    <dialog class="dialog" id="user-delete-dialog" aria-labelledby="user-delete-title" aria-describedby="user-delete-desc" data-users-dialog>
        <form method="dialog" class="dialog__form">
            <header class="dialog__header">
                <h2 id="user-delete-title"><?= $e($t('admin.users.confirm_title', 'Usunąć użytkownika?')) ?></h2>
            </header>
            <p id="user-delete-desc" data-users-dialog-text></p>
            <footer class="dialog__footer">
                <button class="button button--secondary" type="submit" value="cancel" formnovalidate><?= $e($t('common.cancel', 'Anuluj')) ?></button>
                <button class="button button--danger" type="submit" value="confirm" formnovalidate><?= $e($t('admin.users.confirm_delete', 'Usuń')) ?></button>
            </footer>
        </form>
    </dialog>
</main>
<script src="/js/users.js" defer></script>
