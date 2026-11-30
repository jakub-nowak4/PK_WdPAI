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

    <?php /* treść: T-096 frontend (zakładki, tabela, region komunikatu, <script src="/js/users.js" defer>) */ ?>
</main>
