<?php
/**
 * Alert formularza (komunikat ogolny, np. zly e-mail lub haslo, wygasla sesja).
 * @var callable $t
 * @var callable $e
 * @var string|null $formError komunikat bledu (role="alert"); pusty = brak
 * @var string|null $formInfo komunikat informacyjny (role="status"); pusty = brak
 */
$formError = (string) ($formError ?? '');
$formInfo = (string) ($formInfo ?? '');
$summaryErrors = array_filter((array) ($errors ?? []), static fn (mixed $message): bool => (string) $message !== '');
?>
<?php if ($summaryErrors !== []): ?>
    <?php /* Jeden zbiorczy alert z odnosnikami do pol; komunikaty przy polach nie maja role="alert". */ ?>
    <section class="alert alert--error" role="alert" aria-labelledby="form-errors-title">
        <p id="form-errors-title"><?= $e($t('form.errors_title', 'Popraw błędy w formularzu:')) ?></p>
        <ul>
            <?php foreach ($summaryErrors as $fieldName => $message): ?>
                <li><a href="#field-<?= $e((string) $fieldName) ?>"><?= $e((string) $message) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php if ($formError !== ''): ?>
    <p class="alert alert--error" role="alert"><?= $e($formError) ?></p>
<?php endif; ?>
<?php if ($formInfo !== ''): ?>
    <p class="alert alert--info" role="status"><?= $e($formInfo) ?></p>
<?php endif; ?>
