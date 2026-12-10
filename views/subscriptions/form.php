<?php
/**
 * Create / edit subscription form.
 *
 * Field visibility follows the signed-in token's scope:
 *  - Super User      → picks domain (required) and reseller
 *  - any other scope → reseller/domain hidden, domain taken from the token
 *  - user blank → "*", geo support fixed to "yes"; expiry and preferred
 *    server are not collected (hidden from the form entirely).
 *
 * @var 'create'|'edit'          $mode
 * @var array<string, mixed>     $data      Record (edit) or []
 * @var array<string, mixed>     $old       Previously submitted values
 * @var array<string, string>    $errors    Field errors
 * @var string|null              $apiError  API rejection message (shown as a toast)
 * @var list<string>             $models
 * @var array<string, mixed>|null $current  Original record in edit mode
 */

$isEdit = $mode === 'edit';
$current = $current ?? null;
$errors = $errors ?? [];

$tokenUser = Auth::sessionUser();
$tokenScope = trim((string) ($tokenUser['scope'] ?? ''));
$tokenDomain = trim((string) ($tokenUser['domain'] ?? ''));
$isSuper = $tokenScope === 'Super User';

/** Prefer the re-submitted value, then the stored record. */
$fill = static function (string $key, string $default = '') use ($old, $data): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    return isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : $default;
};

$action = $isEdit && isset($current['id'])
    ? subscription_url((string) $current['id'], '/edit')
    : '/subscriptions/create';
?>
<div class="page-head">
  <div>
    <a class="back-link" href="<?= $isEdit && isset($current['id']) ? e(subscription_url((string) $current['id'])) : '/' ?>">&larr; <?= $isEdit ? 'Subscription' : 'Subscriptions' ?></a>
    <h1><?= $isEdit ? 'Edit subscription' : 'New subscription' ?></h1>
    <p class="muted">
      <?= $isEdit
          ? 'Update how events are delivered. Scope filters are fixed at creation.'
          : 'Choose which events are posted, and where.' ?>
    </p>
  </div>
</div>

<?php if (!empty($apiError)): ?>
  <div class="toast toast-error" data-toast role="alert">
    <span class="toast-msg"><?= e($apiError) ?></span>
    <button type="button" class="toast-close" data-toast-close aria-label="Dismiss">&times;</button>
  </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="form form-wide">
  <?= csrf_field() ?>

  <div class="grid-2">
    <section class="card">
      <h2 class="card-title">Event delivery</h2>

      <label class="field">
        <span class="field-label">Event model <span class="req">*</span></span>
        <select name="model" class="input <?= isset($errors['model']) ? 'input-error' : '' ?>" required>
          <option value="">Select a model…</option>
          <?php foreach ($models as $model): ?>
            <option value="<?= e($model) ?>" <?= $fill('model') === $model ? 'selected' : '' ?>><?= e($model) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['model'])): ?><span class="field-error"><?= e($errors['model']) ?></span><?php endif; ?>
        <span class="field-hint">One subscription per model — create extras if you need several.</span>
      </label>

      <label class="field">
        <span class="field-label">Post URL <span class="req">*</span></span>
        <input type="url" name="post-url" class="mono <?= isset($errors['post-url']) ? 'input-error' : '' ?>"
               placeholder="https://example.com/webhook" required
               value="<?= e($fill('post-url')) ?>">
        <?php if (isset($errors['post-url'])): ?><span class="field-error"><?= e($errors['post-url']) ?></span><?php endif; ?>
        <span class="field-hint">HTTPS is recommended; the certificate must be valid.</span>
      </label>
    </section>

    <section class="card">
      <?php if ($isEdit && is_array($current)): ?>
        <h2 class="card-title">Scope (read-only)</h2>
        <dl class="details">
          <div><dt>User scope</dt><dd><?= e((string) ($current['user-scope'] ?? '—')) ?></dd></div>
          <div><dt>Reseller</dt><dd class="mono"><?= e((string) ($current['reseller'] ?? '*')) ?></dd></div>
          <div><dt>Domain</dt><dd class="mono"><?= e((string) ($current['domain'] ?? '*')) ?></dd></div>
          <div><dt>User</dt><dd class="mono"><?= e((string) ($current['user'] ?? '*')) ?></dd></div>
          <div><dt>Subscription id</dt><dd class="mono break"><?= e((string) ($current['id'] ?? '')) ?></dd></div>
        </dl>
        <p class="muted small">Filters are defined when a subscription is created and cannot be changed afterwards via the API.</p>

        <h2 class="card-title separated">Post counters</h2>
        <label class="check-field">
          <input type="checkbox" name="reset_errors" value="1">
          <span>Reset error count to 0</span>
        </label>
        <label class="check-field">
          <input type="checkbox" name="reset_posts" value="1">
          <span>Reset posts count to 0</span>
        </label>
        <p class="muted small">Only <code>0</code> is accepted when resetting counters.</p>

      <?php elseif ($isSuper): ?>
        <h2 class="card-title">Scope filters</h2>
        <p class="muted small">Signed in as <strong>Super User</strong> — you choose which domain events are delivered for.</p>

        <label class="field">
          <span class="field-label">Domain <span class="req">*</span></span>
          <input type="text" name="domain" class="mono <?= isset($errors['domain']) ? 'input-error' : '' ?>"
                 placeholder="e.g. acme.example.com" required
                 value="<?= e($fill('domain')) ?>">
          <?php if (isset($errors['domain'])): ?><span class="field-error"><?= e($errors['domain']) ?></span><?php endif; ?>
        </label>

        <label class="field">
          <span class="field-label">Reseller</span>
          <input type="text" name="reseller" class="mono" placeholder="* (all resellers)"
                 value="<?= e($fill('reseller', '*')) ?>">
        </label>

        <label class="field">
          <span class="field-label">User</span>
          <input type="text" name="user" class="mono" placeholder="* (all users)"
                 value="<?= e($fill('user', '*')) ?>">
          <span class="field-hint">Leave blank to default to * (all users).</span>
        </label>

      <?php else: ?>
        <h2 class="card-title">Scope filters</h2>
        <dl class="details">
          <div><dt>Account scope</dt><dd><?= e($tokenScope !== '' ? $tokenScope : '—') ?></dd></div>
          <div><dt>Domain</dt><dd class="mono"><?= e($tokenDomain !== '' ? $tokenDomain : '*') ?></dd></div>
        </dl>
        <p class="muted small">Reseller and domain come from your token and cannot be changed here.</p>

        <label class="field">
          <span class="field-label">User</span>
          <input type="text" name="user" class="mono" placeholder="* (all users)"
                 value="<?= e($fill('user', '*')) ?>">
          <span class="field-hint">Leave blank to default to * (all users).</span>
        </label>
      <?php endif; ?>
    </section>
  </div>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create subscription' ?></button>
    <a class="btn btn-secondary" href="<?= $isEdit && isset($current['id']) ? e(subscription_url((string) $current['id'])) : '/' ?>">Cancel</a>
  </div>
</form>
