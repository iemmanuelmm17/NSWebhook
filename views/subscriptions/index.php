<?php
/**
 * @var list<array<string, mixed>> $subscriptions
 * @var array{total: int, active: int, pending: int, error: int} $stats
 * @var list<string> $models
 */

$statusLabels = ['active' => 'Active', 'pending' => 'Pending', 'error' => 'Error'];
?>
<div class="page-head">
  <div>
    <h1>Event subscriptions</h1>
    <p class="muted">Webhook endpoints receiving NetSapiens events (<?= (int) $stats['total'] ?> total).</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="/">Refresh</a>
    <a class="btn btn-primary" href="/subscriptions/create">+ New subscription</a>
  </div>
</div>

<div class="stats">
  <div class="stat card">
    <span class="stat-value"><?= (int) $stats['total'] ?></span>
    <span class="stat-label">Total</span>
  </div>
  <div class="stat card stat-ok">
    <span class="stat-value"><?= (int) $stats['active'] ?></span>
    <span class="stat-label">Active</span>
  </div>
  <div class="stat card stat-warn">
    <span class="stat-value"><?= (int) $stats['pending'] ?></span>
    <span class="stat-label">Pending</span>
  </div>
  <div class="stat card stat-bad">
    <span class="stat-value"><?= (int) $stats['error'] ?></span>
    <span class="stat-label">Error</span>
  </div>
</div>

<div class="card toolbar">
  <input type="search" class="input" data-filter placeholder="Filter by model, URL, domain, id…" aria-label="Filter subscriptions">
</div>

<div class="card table-card">
  <?php if ($subscriptions === []): ?>
    <div class="empty">
      <div class="empty-icon" aria-hidden="true">&#x1F50C;</div>
      <h2>No subscriptions yet</h2>
      <p class="muted">Create your first webhook subscription to start receiving events.</p>
      <a class="btn btn-primary" href="/subscriptions/create">Create subscription</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Status</th>
            <th>Model</th>
            <th>Post URL</th>
            <th>Scope</th>
            <th class="num">Posts / Errors</th>
            <th>Expires</th>
            <th class="actions-col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($subscriptions as $sub): ?>
            <?php
              $id = (string) ($sub['id'] ?? '');
              $status = strtolower((string) ($sub['status'] ?? 'pending'));
              $badge = in_array($status, ['active', 'pending', 'error'], true) ? $status : 'pending';
              $domain = (string) ($sub['domain'] ?? '*');
              $user = (string) ($sub['user'] ?? '*');
              $scope = trim($domain . ' / ' . $user, ' *') === '' ? '* / *' : $domain . ' / ' . $user;
            ?>
            <tr data-filter-row>
              <td><span class="badge badge-<?= e($badge) ?>"><?= e($statusLabels[$badge] ?? ucfirst($badge)) ?></span></td>
              <td><code class="mono"><?= e((string) ($sub['model'] ?? '')) ?></code></td>
              <td class="url-cell" title="<?= e((string) ($sub['post-url'] ?? '')) ?>">
                <a href="<?= e((string) ($sub['post-url'] ?? '')) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) ($sub['post-url'] ?? '')) ?></a>
              </td>
              <td class="muted"><?= e($scope) ?></td>
              <td class="num">
                <span class="counter" title="Posts"><?= (int) ($sub['posts-count'] ?? 0) ?></span>
                <span class="counter counter-err" title="Errors"><?= (int) ($sub['error-count'] ?? 0) ?></span>
              </td>
              <td class="muted nowrap"><?= e(substr((string) ($sub['subscription-expires-datetime'] ?? '—'), 0, 16)) ?></td>
              <td class="row-actions">
                <a class="btn btn-ghost btn-sm" href="<?= e(subscription_url($id)) ?>">View</a>
                <a class="btn btn-ghost btn-sm" href="<?= e(subscription_url($id, '/edit')) ?>">Edit</a>
                <form method="post" action="<?= e(subscription_url($id, '/delete')) ?>" class="inline-form"
                      data-confirm="Delete this <?= e((string) ($sub['model'] ?? 'subscription')) ?> subscription? This cannot be undone.">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-ghost btn-sm btn-danger-text">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="empty empty-filtered" data-filter-empty hidden>
      <p class="muted">No subscriptions match your filter.</p>
    </div>
  <?php endif; ?>
</div>
