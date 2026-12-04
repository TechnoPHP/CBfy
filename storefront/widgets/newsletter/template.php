<?php
/**
 * Widget "Newsletter sign-up" (Phase 06). Variables (renderer contract, PageRenderer):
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
$id = $widget['id'];
$bg = $s['background'] !== 'none' ? ' sf-bg-' . $s['background'] : '';
?>
<div class="sf-newsletter<?= h($bg) ?>">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading"><?= h($s['heading']) ?></h2>
<?php endif; ?>
<?php if ($sent) : ?>
    <p class="mb-0" role="status"><?= h($s['success_message']) ?></p>
<?php else : ?>
<?php if ($s['text'] !== '') : ?>
    <p><?= nl2br(h($s['text'])) ?></p>
<?php endif; ?>
<?php if (($formState['message'] ?? null) !== null) : ?>
    <div class="alert alert-danger" role="alert"><?= h($formState['message']) ?></div>
<?php endif; ?>
    <form method="post" action="/forms/newsletter" class="sf-form" novalidate>
        <input type="hidden" name="page" value="<?= h($cmsPage['uuid']) ?>">
        <input type="hidden" name="widget" value="<?= h($id) ?>">
        <input type="hidden" name="_ft" value="<?= h((string)$formToken) ?>">
        <div class="sf-hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="row g-2">
<?php if ($s['ask_name']) : ?>
            <div class="col-sm">
                <label class="visually-hidden" for="<?= h($id) ?>-name">Your name</label>
                <input type="text" id="<?= h($id) ?>-name" name="name" class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>" placeholder="Your name" autocomplete="name" maxlength="100" value="<?= h($values['name'] ?? '') ?>">
            </div>
<?php endif; ?>
            <div class="col-sm">
                <label class="visually-hidden" for="<?= h($id) ?>-email">Email</label>
                <input type="email" id="<?= h($id) ?>-email" name="email" required class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" placeholder="Your email" autocomplete="email" maxlength="254" value="<?= h($values['email'] ?? '') ?>"<?= isset($errors['email']) ? ' aria-invalid="true" aria-describedby="' . h($id) . '-email-error"' : '' ?>>
<?php if (isset($errors['email'])) : ?>
                <div class="invalid-feedback" id="<?= h($id) ?>-email-error"><?= h($errors['email']) ?></div>
<?php endif; ?>
            </div>
            <div class="col-sm-auto">
                <button type="submit" class="btn btn-sf-primary w-100"><?= h($s['button_label']) ?></button>
            </div>
        </div>
        <div class="form-check mt-2">
            <input class="form-check-input<?= isset($errors['consent']) ? ' is-invalid' : '' ?>" type="checkbox" value="1" name="consent" id="<?= h($id) ?>-consent" required<?= isset($errors['consent']) ? ' aria-invalid="true" aria-describedby="' . h($id) . '-consent-error"' : '' ?>>
            <label class="form-check-label small" for="<?= h($id) ?>-consent"><?= h($s['consent_text']) ?></label>
<?php if (isset($errors['consent'])) : ?>
            <div class="invalid-feedback" id="<?= h($id) ?>-consent-error"><?= h($errors['consent']) ?></div>
<?php endif; ?>
        </div>
    </form>
<?php endif; ?>
</div>
