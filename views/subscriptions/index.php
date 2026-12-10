<?php
/**
 * @var list<array<string, mixed>> $subscriptions
 * @var array{total: int, active: int, pending: int, error: int} $stats
 */

$statusLabels = ['active' => 'Active', 'pending' => 'Pending', 'error' => 'Error'];
$statusRanks = ['active' => 1, 'pending' => 2, 'error' => 3];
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
  <button type="button" class="stat card stat-all is-active" data-status-filter="" title="Show all subscriptions">
    <span class="stat-value"><?= (int) $stats['total'] ?></span>
    <span class="stat-label">Total</span>
  </button>
  <button type="button" class="stat card stat-ok" data-status-filter="active" title="Filter: active only">
    <span class="stat-value"><?= (int) $stats['active'] ?></span>
    <span class="stat-label">Active</span>
  </button>
  <button type="button" class="stat card stat-warn" data-status-filter="pending" title="Filter: pending only">
    <span class="stat-value"><?= (int) $stats['pending'] ?></span>
    <span class="stat-label">Pending</span>
  </button>
  <button type="button" class="stat card stat-bad" data-status-filter="error" title="Filter: error only">
    <span class="stat-value"><?= (int) $stats['error'] ?></span>
    <span class="stat-label">Error</span>
  </button>
</div>

<div class="card toolbar">
  <input type="search" class="input" data-filter placeholder="Filter by model, URL, domain, user, id…" aria-label="Filter subscriptions">
  <button type="button" class="btn btn-secondary" data-export title="Export the rows currently shown to Excel">
    Export Excel
  </button>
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
      <table class="table" data-sortable>
        <thead>
          <tr>
            <th data-sort="rank">Status</th>
            <th data-sort="text">Model</th>
            <th data-sort="text">Post URL</th>
            <th data-sort="text">Domain</th>
            <th data-sort="text">User</th>
            <th class="num" data-sort="num">Posts / Errors</th>
            <th data-sort="date">Expires (ET)</th>
            <th class="actions-col" data-export="no">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($subscriptions as $sub): ?>
            <?php
              $id = (string) ($sub['id'] ?? '');
              $status = strtolower((string) ($sub['status'] ?? 'pending'));
              $badge = in_array($status, ['active', 'pending', 'error'], true) ? $status : 'pending';
              $domain = trim((string) ($sub['domain'] ?? '*'));
              $user = trim((string) ($sub['user'] ?? '*'));
              $posts = (int) ($sub['posts-count'] ?? 0);
              $errors = (int) ($sub['error-count'] ?? 0);
            ?>
            <tr data-filter-row data-status="<?= e($badge) ?>">
              <td data-sort-value="<?= (int) ($statusRanks[$badge] ?? 9) ?>">
                <span class="badge badge-<?= e($badge) ?>"><?= e($statusLabels[$badge] ?? ucfirst($badge)) ?></span>
              </td>
              <td><code class="mono"><?= e((string) ($sub['model'] ?? '')) ?></code></td>
              <td class="url-cell" title="<?= e((string) ($sub['post-url'] ?? '')) ?>">
                <a href="<?= e((string) ($sub['post-url'] ?? '')) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) ($sub['post-url'] ?? '')) ?></a>
              </td>
              <td class="mono"><?= e($domain) ?></td>
              <td class="mono"><?= e($user) ?></td>
              <td class="num" data-sort-value="<?= $posts * 1000000 + min($errors, 999999) ?>">
                <span class="counter" title="Posts"><?= $posts ?></span>
                <span class="counter counter-err" title="Errors"><?= $errors ?></span>
              </td>
              <td class="muted nowrap"><?= e(et_time($sub['subscription-expires-datetime'] ?? '')) ?></td>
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
      <p class="muted">No subscriptions match the current filter.</p>
      <button type="button" class="btn btn-secondary" data-clear-filters>Clear filters</button>
    </div>
  <?php endif; ?>
</div>
