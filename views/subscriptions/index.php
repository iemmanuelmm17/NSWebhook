<?php
/**
 * @var list<array<string, mixed>> $subscriptions
 * @var array{total: int, active: int, pending: int, error: int} $stats
 */

$statusLabels = ['active' => 'Active', 'pending' => 'Pending', 'error' => 'Error'];
$statusRanks = ['active' => 1, 'pending' => 2, 'error' => 3];
// Below Super User the Edit action is removed entirely (delete files an
// approval request instead).
$isSuperUser = Auth::sessionUser()['scope'] === 'Super User';
?>
<div class="page-head">
  <div>
    <h1>Event subscriptions</h1>
    <p class="muted">Webhook endpoints receiving NetSapiens events (<span data-stat-count><?= (int) $stats['total'] ?></span> total).</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="/">Refresh</a>
    <a class="btn btn-primary" href="/subscriptions/create">+ New subscription</a>
  </div>
</div>

<div class="stats">
  <button type="button" class="stat card stat-all is-active" data-status-filter="" title="Show all subscriptions">
    <span class="stat-value" data-stat="total"><?= (int) $stats['total'] ?></span>
    <span class="stat-label">Total</span>
  </button>
  <button type="button" class="stat card stat-ok" data-status-filter="active" title="Filter: active only">
    <span class="stat-value" data-stat="active"><?= (int) $stats['active'] ?></span>
    <span class="stat-label">Active</span>
  </button>
  <button type="button" class="stat card stat-warn" data-status-filter="pending" title="Filter: pending only">
    <span class="stat-value" data-stat="pending"><?= (int) $stats['pending'] ?></span>
    <span class="stat-label">Pending</span>
  </button>
  <button type="button" class="stat card stat-bad" data-status-filter="error" title="Filter: error only">
    <span class="stat-value" data-stat="error"><?= (int) $stats['error'] ?></span>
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
              $id = trim((string) ($sub['id'] ?? ''));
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
                <a class="btn btn-icon" href="<?= e(subscription_url($id)) ?>"
                   data-tip="View" aria-label="View subscription">
                  <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </a>
                <?php if ($isSuperUser): ?>
                  <a class="btn btn-icon" href="<?= e(subscription_url($id, '/edit')) ?>"
                     data-tip="Edit" aria-label="Edit subscription">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                  </a>
                <?php endif; ?>
                <form method="post" action="<?= e(subscription_url($id, '/delete')) ?>" class="inline-form"
                      data-ajax-delete
                      data-confirm="Delete this <?= e((string) ($sub['model'] ?? 'subscription')) ?> subscription? This cannot be undone.">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-icon btn-icon-danger" data-tip="Delete" aria-label="Delete subscription">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                  </button>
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
    <div class="empty" data-empty-state hidden>
      <div class="empty-icon" aria-hidden="true">&#x1F50C;</div>
      <h2>No subscriptions yet</h2>
      <p class="muted">Create your first webhook subscription to start receiving events.</p>
      <a class="btn btn-primary" href="/subscriptions/create">Create subscription</a>
    </div>
  <?php endif; ?>
</div>
