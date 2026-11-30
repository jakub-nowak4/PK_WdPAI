<?php
/**
 * Przelacznik jezyka i motywu (jasny, ciemny, systemowy) (naglowek i stopka).
 * @var callable $t
 * @var callable $e
 * @var string $lang
 * @var string $csrfToken
 * @var string $currentPath
 */
?>
<form class="segmented" method="post" action="/language" aria-label="<?= $e($t('nav.language', 'Język')) ?>">
    <input type="hidden" name="csrfToken" value="<?= $e($csrfToken) ?>">
    <input type="hidden" name="back" value="<?= $e($currentPath) ?>">
    <?php foreach (['pl' => 'PL', 'en' => 'EN'] as $code => $label): ?>
        <button class="segmented__item<?= $lang === $code ? ' segmented__item--active' : '' ?>"
                type="submit" name="lang" value="<?= $e($code) ?>"
                lang="<?= $e($code) ?>" aria-pressed="<?= $lang === $code ? 'true' : 'false' ?>">
            <?= $e($label) ?>
        </button>
    <?php endforeach; ?>
</form>

<div class="segmented" role="group" aria-label="<?= $e($t('theme.toggle', 'Zmień motyw')) ?>">
    <?php foreach (['light' => 'Jasny', 'dark' => 'Ciemny', 'system' => 'Systemowy'] as $mode => $fallback): ?>
        <button class="segmented__item" type="button" data-theme-option="<?= $e($mode) ?>" aria-pressed="false">
            <?= $e($t('theme.' . $mode, $fallback)) ?>
        </button>
    <?php endforeach; ?>
</div>
