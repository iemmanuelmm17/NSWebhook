<?php
/**
 * @var array<string, mixed> $subscription
 * @var list<string> $models
 */

$id = trim((string) ($subscription['id'] ?? ''));
$status = strtolower((string) ($subscription['status'] ?? 'pending'));
$badge = in_array($status, ['active', 'pending', 'error'], true) ? $status : 'pending';
$statusLabels = ['active' => 'Active', 'pending' => 'Pending', 'error' => 'Error'];

$postUrl = (string) ($subscription['post-url'] ?? '');
$scheme = strtolower((string) parse_url($postUrl, PHP_URL_SCHEME));
$isSuperUser = Auth::sessionUser()['scope'] === 'Super User';
?>
<div class="page-head">
  <div>
    <a class="back-link" href="/">&larr; Subscriptions</a>
    <h1>
      <code class="mono"><?= e((string) ($subscription['model'] ?? '')) ?></code>
      <span class="badge badge-<?= e($badge) ?>"><?= e($statusLabels[$badge] ?? ucfirst($badge)) ?></span>
    </h1>
    <p class="muted id-line">
      <span class="mono"><?= e($id) ?></span>
      <button type="button" class="btn btn-ghost btn-xs" data-copy="<?= e($id) ?>">Copy id</button>
    </p>
  </div>
  <div class="page-actions">
    <?php if ($isSuperUser): ?>
      <a class="btn btn-secondary" href="<?= e(subscription_url($id, '/edit')) ?>">Edit</a>
    <?php endif; ?>
    <form method="post" action="<?= e(subscription_url($id, '/delete')) ?>" class="inline-form"
          data-confirm="Delete this subscription? Events will stop being delivered immediately.">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-danger">Delete</button>
    </form>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <h2 class="card-title">Delivery</h2>
    <dl class="details">
      <div><dt>Post URL</dt>
        <dd><?php if ($scheme === 'http' || $scheme === 'https'): ?>
          <a href="<?= e($postUrl) ?>" target="_blank" rel="noopener noreferrer" class="mono break"><?= e($postUrl) ?></a>
        <?php else: ?>
          <span class="mono break"><?= e($postUrl !== '' ? $postUrl : '—') ?></span>
        <?php endif; ?></dd></div>
      <div><dt>Model</dt><dd><code class="mono"><?= e((string) ($subscription['model'] ?? '—')) ?></code></dd></div>
      <div><dt>Geo support</dt><dd><?= e((string) ($subscription['subscription-geo-support'] ?? 'yes')) ?></dd></div>
      <div><dt>Preferred server</dt><dd class="mono"><?= e((string) ($subscription['preferred-server'] ?? '—')) ?></dd></div>
      <div><dt>Active server</dt><dd class="mono"><?= e((string) ($subscription['current-active-server'] ?? '—')) ?></dd></div>
    </dl>
  </section>

  <section class="card">
    <h2 class="card-title">Scope filters</h2>
    <dl class="details">
      <div><dt>User scope</dt><dd><?= e((string) ($subscription['user-scope'] ?? '—')) ?></dd></div>
      <div><dt>Reseller</dt><dd class="mono"><?= e((string) ($subscription['reseller'] ?? '*')) ?></dd></div>
      <div><dt>Domain</dt><dd class="mono"><?= e((string) ($subscription['domain'] ?? '*')) ?></dd></div>
      <div><dt>User</dt><dd class="mono"><?= e((string) ($subscription['user'] ?? '*')) ?></dd></div>
    </dl>
  </section>

  <section class="card">
    <h2 class="card-title">Health</h2>
    <dl class="details">
      <div><dt>Status</dt><dd><span class="badge badge-<?= e($badge) ?>"><?= e($statusLabels[$badge] ?? ucfirst($badge)) ?></span></dd></div>
      <div><dt>Posts attempted</dt><dd><?= (int) ($subscription['posts-count'] ?? 0) ?></dd></div>
      <div><dt>Errors</dt>
        <dd class="<?= (int) ($subscription['error-count'] ?? 0) > 0 ? 'text-danger' : '' ?>">
          <?= (int) ($subscription['error-count'] ?? 0) ?>
        </dd></div>
    </dl>
    <p class="muted small">Counters can be reset to 0 while editing this subscription.</p>
  </section>

  <section class="card">
    <h2 class="card-title">Timestamps</h2>
    <dl class="details">
      <div><dt>Created (ET)</dt><dd class="nowrap"><?= e(et_time($subscription['subscription-creation-datetime'] ?? '')) ?></dd></div>
      <div><dt>Expires (ET)</dt><dd class="nowrap"><?= e(et_time($subscription['subscription-expires-datetime'] ?? '')) ?></dd></div>
    </dl>
  </section>
</div>
