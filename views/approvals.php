<?php
/**
 * Approval requests — Super User only.
 *
 * @var list<array<string, mixed>> $requests
 */

$typeLabels = [
    'update' => ['Edit', 'badge-info'],
    'delete' => ['Delete', 'badge-neutral'],
];
$statusLabels = [
    'pending'  => ['Pending', 'badge-pending'],
    'approved' => ['Approved', 'badge-active'],
    'rejected' => ['Rejected', 'badge-neutral'],
];
?>
<div class="page-head">
  <div>
    <h1>Approval requests</h1>
    <p class="muted">
      Edit and delete requests from non&ndash;Super User accounts. Approving applies the
      change with your Super User credentials; rejecting declines it.
    </p>
  </div>
</div>

<?php if ($requests === []): ?>
  <div class="empty">
    <p>No approval requests yet.</p>
    <p class="muted small">When an Office Manager edits or deletes a subscription, the request appears here.</p>
  </div>
<?php else: ?>
<div class="table-wrap">
  <table class="table">
    <thead>
      <tr>
        <th data-sort="date">Requested (ET)</th>
        <th data-sort="text">Type</th>
        <th>Subscription</th>
        <th>Requested change</th>
        <th>Requested by</th>
        <th data-sort="text">Status</th>
        <th class="actions-col">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($requests as $request): ?>
        <?php
          $type = (string) ($request['type'] ?? '');
          [$typeLabel, $typeBadge] = $typeLabels[$type] ?? [ucfirst($type), 'badge-neutral'];
          $status = (string) ($request['status'] ?? 'pending');
          [$statusLabel, $statusBadge] = $statusLabels[$status] ?? [ucfirst($status), 'badge-neutral'];
          $subId = (string) ($request['subscription_id'] ?? '');
          $requester = trim((string) ($request['requester'] ?? ''));
          $requesterDomain = trim((string) ($request['requester_domain'] ?? ''));
          $requested = is_array($request['requested'] ?? null) ? $request['requested'] : [];
          $isPending = $status === 'pending';
        ?>
        <tr>
          <td class="muted nowrap"><?= e(et_time($request['created_ts'] ?? '', 'UTC')) ?></td>
          <td><span class="badge <?= e($typeBadge) ?>"><?= e($typeLabel) ?></span></td>
          <td>
            <a class="mono" href="<?= e(subscription_url($subId)) ?>"><?= e($subId) ?></a>
            <?php if (($request['model'] ?? '') !== ''): ?>
              <br><code class="mono"><?= e((string) $request['model']) ?></code>
            <?php endif; ?>
            <?php if (($request['post-url'] ?? '') !== ''): ?>
              <br><span class="muted small mono"><?= e((string) $request['post-url']) ?></span>
            <?php endif; ?>
          </td>
          <td class="log-msg">
            <?php if ($type === 'update'): ?>
              <?php if (($requested['post-url'] ?? '') !== ''): ?>
                <span class="mono">post-url → <?= e((string) $requested['post-url']) ?></span><br>
              <?php endif; ?>
              <?php if (($requested['model'] ?? '') !== ''): ?>
                <span class="mono">model → <?= e((string) $requested['model']) ?></span>
              <?php endif; ?>
            <?php elseif ($type === 'delete'): ?>
              Delete this subscription
            <?php else: ?>
              —
            <?php endif; ?>
          </td>
          <td>
            <span class="mono"><?= e($requester !== '' ? $requester : 'unknown') ?></span>
            <?php if ($requesterDomain !== ''): ?>
              <br><span class="muted small mono"><?= e($requesterDomain) ?></span>
            <?php endif; ?>
          </td>
          <td><span class="badge <?= e($statusBadge) ?>"><?= e($statusLabel) ?></span></td>
          <td class="row-actions">
            <?php if ($isPending): ?>
              <form method="post" action="<?= e('/approvals/' . $request['id'] . '/approve') ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-primary">Approve</button>
              </form>
              <form method="post" action="<?= e('/approvals/' . $request['id'] . '/reject') ?>" class="inline-form"
                    data-confirm="Reject this <?= e($typeLabel) ?> request from <?= e($requester !== '' ? $requester : 'this user') ?>?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-secondary">Reject</button>
              </form>
            <?php else: ?>
              <span class="muted small">
                <?= e($statusLabel) ?><?php if (($request['resolved_by'] ?? '') !== ''): ?> by <span class="mono"><?= e((string) $request['resolved_by']) ?></span><?php endif; ?>
              </span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
