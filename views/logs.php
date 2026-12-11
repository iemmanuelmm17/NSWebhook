<?php
/**
 * Activity log viewer (Super User only).
 *
 * @var list<array<string, mixed>> $entries
 */

$labels = [
    'login_ok'  => ['Login success', 'badge-active'],
    'login_fail'=> ['Login failed', 'badge-error'],
    'create'    => ['Created', 'badge-info'],
    'update'    => ['Updated', 'badge-info'],
    'delete'    => ['Deleted', 'badge-neutral'],
    'error'     => ['Error', 'badge-error'],
    'request'   => ['Requested', 'badge-info'],
    'approve'   => ['Approved', 'badge-active'],
    'reject'    => ['Rejected', 'badge-neutral'],
];
?>
<div class="page-head">
  <div>
    <h1>Activity log</h1>
    <p class="muted">Sign-ins, subscription changes and errors — newest first. Stored in <code>storage/logs</code>.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="/logs">Refresh</a>
    <a class="btn btn-primary" href="/">Back to subscriptions</a>
  </div>
</div>

<div class="card toolbar">
  <input type="search" class="input" data-filter placeholder="Filter by type, user, message or IP…" aria-label="Filter log entries">
</div>

<div class="card table-card">
  <?php if ($entries === []): ?>
    <div class="empty">
      <div class="empty-icon" aria-hidden="true">&#x1F4CB;</div>
      <h2>No activity recorded yet</h2>
      <p class="muted">Logins, subscription changes and errors will appear here.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" data-sortable>
        <thead>
          <tr>
            <th data-sort="text">Time (ET)</th>
            <th data-sort="text">Type</th>
            <th data-sort="text">User</th>
            <th data-sort="text">Message</th>
            <th data-sort="text">IP</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($entries as $entry): ?>
            <?php
              $type = (string) ($entry['type'] ?? 'error');
              [$label, $badge] = $labels[$type] ?? [ucfirst($type), 'badge-neutral'];
              $message = (string) ($entry['message'] ?? '');
              $context = $entry['context'] ?? null;
              $title = $message;
              if (is_array($context) && $context !== []) {
                  $encoded = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                  if (is_string($encoded)) {
                      $title .= "\n" . $encoded;
                  }
              }
            ?>
            <tr data-filter-row>
              <td class="muted nowrap"><?= e(et_time($entry['ts'] ?? '', 'UTC')) ?></td>
              <td><span class="badge <?= e($badge) ?>"><?= e($label) ?></span></td>
              <td class="mono"><?= e((string) ($entry['user'] ?? '-')) ?></td>
              <td class="log-msg" title="<?= e($title) ?>"><?= e($message) ?></td>
              <td class="mono muted"><?= e((string) ($entry['ip'] ?? '-')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="empty empty-filtered" data-filter-empty hidden>
      <p class="muted">No log entries match your filter.</p>
    </div>
  <?php endif; ?>
</div>
