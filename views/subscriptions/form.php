<?php
/**
 * Create / edit subscription form.
 *
 * @var 'create'|'edit'          $mode
 * @var array<string, mixed>     $data      Record (edit) or []
 * @var array<string, mixed>     $old       Previously submitted values
 * @var array<string, string>    $errors    Field errors
 * @var string|null              $apiError  API rejection message
 * @var list<string>             $models
 * @var list<string>             $scopes
 * @var array<string, mixed>|null $current  Original record in edit mode
 */

$isEdit = $mode === 'edit';
$current = $current ?? null;
$errors = $errors ?? [];

/** Prefer the re-submitted value, then the stored record. */
$fill = static function (string $key, string $default = '') use ($old, $data): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    return isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : $default;
};

/** Format an API timestamp for <input type="datetime-local">. */
$toLocalInput = static function (string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $value = str_replace(' ', 'T', $value);

    return substr($value, 0, 16);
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
  <div class="banner banner-danger"><strong>API rejected the request:</strong> <?= e($apiError) ?></div>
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

      <label class="field">
        <span class="field-label">Geo support</span>
        <select name="subscription-geo-support" class="input">
          <option value="yes" <?= $fill('subscription-geo-support', 'yes') === 'yes' ? 'selected' : '' ?>>yes</option>
          <option value="no" <?= $fill('subscription-geo-support', 'yes') === 'no' ? 'selected' : '' ?>>no</option>
        </select>
      </label>

      <label class="field">
        <span class="field-label">Preferred server</span>
        <input type="text" name="preferred-server" class="mono" placeholder="core1.example.com (optional)"
               value="<?= e($fill('preferred-server')) ?>">
        <span class="field-hint">Failover target once this server is stable for 60s.</span>
      </label>

      <label class="field">
        <span class="field-label">Expires</span>
        <input type="datetime-local" name="subscription-expires-datetime"
               value="<?= e($toLocalInput($fill('subscription-expires-datetime'))) ?>">
        <?php if (isset($errors['subscription-expires-datetime'])): ?><span class="field-error"><?= e($errors['subscription-expires-datetime']) ?></span><?php endif; ?>
        <span class="field-hint">Leave blank to inherit the token/API-key lifetime.</span>
      </label>
    </section>

    <section class="card">
      <h2 class="card-title"><?= $isEdit ? 'Scope (read-only)' : 'Scope filters' ?></h2>

      <?php if ($isEdit && is_array($current)): ?>
        <dl class="details">
          <div><dt>User scope</dt><dd><?= e((string) ($current['user-scope'] ?? '—')) ?></dd></div>
          <div><dt>Reseller</dt><dd class="mono"><?= e((string) ($current['reseller'] ?? '*')) ?></dd></div>
          <div><dt>Domain</dt><dd class="mono"><?= e((string) ($current['domain'] ?? '*')) ?></dd></div>
          <div><dt>User</dt><dd class="mono"><?= e((string) ($current['user'] ?? '*')) ?></dd></div>
          <div><dt>Subscription id</dt><dd class="mono break"><?= e((string) ($current['id'] ?? '')) ?></dd></div>
        </dl>
        <p class="muted small">Filters are defined when a subscription is created and cannot be changed afterwards via the API.</p>
      <?php else: ?>
        <label class="field">
          <span class="field-label">User scope <span class="req">*</span></span>
          <select name="user-scope" class="input <?= isset($errors['user-scope']) ? 'input-error' : '' ?>" required>
            <option value="">Select a scope…</option>
            <?php foreach ($scopes as $scope): ?>
              <option value="<?= e($scope) ?>" <?= $fill('user-scope') === $scope ? 'selected' : '' ?>><?= e($scope) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($errors['user-scope'])): ?><span class="field-error"><?= e($errors['user-scope']) ?></span><?php endif; ?>
        </label>

        <label class="field">
          <span class="field-label">Reseller</span>
          <input type="text" name="reseller" class="mono" placeholder="* (all resellers)"
               value="<?= e($fill('reseller', '*')) ?>">
        </label>

        <label class="field">
          <span class="field-label">Domain</span>
          <input type="text" name="domain" class="mono" placeholder="* (all domains)"
               value="<?= e($fill('domain', '*')) ?>">
        </label>

        <label class="field">
          <span class="field-label">User</span>
          <input type="text" name="user" class="mono" placeholder="* (all users)"
               value="<?= e($fill('user', '*')) ?>">
        </label>
      <?php endif; ?>

      <?php if ($isEdit): ?>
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
      <?php endif; ?>
    </section>
  </div>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create subscription' ?></button>
    <a class="btn btn-secondary" href="<?= $isEdit && isset($current['id']) ? e(subscription_url((string) $current['id'])) : '/' ?>">Cancel</a>
  </div>
</form>
