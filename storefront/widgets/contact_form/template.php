<?php
/**
 * Widget "Contact form" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 * @var array{uuid: string} $cmsPage
 * @var string|null $formToken
 * @var array{errors: array<string, string>, values: array<string, string>, message: string|null}|null $formState
 * @var bool $sent
 */
$errors = $formState['errors'] ?? [];
$values = $formState['values'] ?? [];
$field = function (string $name, string $label, string $type, bool $required, string $autocomplete) use ($errors, $values, $widget): string {
    $id = $widget['id'] . '-' . $name;
    $error = $errors[$name] ?? null;
    $value = (string)($values[$name] ?? '');
    $attrs = sprintf(
        'id="%s" name="%s" class="form-control%s" autocomplete="%s"%s%s',
        h($id),
        h($name),
        $error !== null ? ' is-invalid' : '',
        h($autocomplete),
        $required ? ' required' : '',
        $error !== null ? ' aria-invalid="true" aria-describedby="' . h($id) . '-error"' : '',
    );
    $input = $type === 'textarea'
        ? '<textarea ' . $attrs . ' rows="5" maxlength="5000">' . h($value) . '</textarea>'
        : '<input type="' . $type . '" ' . $attrs . ' value="' . h($value) . '" maxlength="' . ($name === 'email' ? 254 : 100) . '">';

    return '<div class="mb-3"><label class="form-label" for="' . h($id) . '">' . h($label)
        . ($required ? '' : ' <span class="sf-muted small">(optional)</span>') . '</label>' . $input
        . ($error !== null ? '<div class="invalid-feedback" id="' . h($id) . '-error">' . h($error) . '</div>' : '') . '</div>';
};
?>
<div class="sf-form-widget">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading"><?= h($s['heading']) ?></h2>
<?php endif; ?>
<?php if ($sent) : ?>
    <div class="alert alert-success" role="status"><?= h($s['success_message']) ?></div>
<?php else : ?>
<?php if ($s['intro'] !== '') : ?>
    <p><?= nl2br(h($s['intro'])) ?></p>
<?php endif; ?>
<?php if (($formState['message'] ?? null) !== null || $errors !== []) : ?>
    <div class="alert alert-danger" role="alert"><?= h($formState['message'] ?? 'Please check the highlighted fields.') ?></div>
<?php endif; ?>
    <form method="post" action="/forms/contact" class="sf-form" novalidate>
        <input type="hidden" name="page" value="<?= h($cmsPage['uuid']) ?>">
        <input type="hidden" name="widget" value="<?= h($widget['id']) ?>">
        <input type="hidden" name="_ft" value="<?= h((string)$formToken) ?>">
        <div class="sf-hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <?= $field('name', 'Your name', 'text', true, 'name') ?>
        <?= $field('email', 'Email', 'email', true, 'email') ?>
<?php if ($s['ask_phone']) : ?>
        <?= $field('phone', 'Phone', 'tel', false, 'tel') ?>
<?php endif; ?>
        <?= $field('message', 'Message', 'textarea', true, 'off') ?>
        <button type="submit" class="btn btn-sf-primary"><?= h($s['button_label']) ?></button>
    </form>
<?php endif; ?>
</div>
