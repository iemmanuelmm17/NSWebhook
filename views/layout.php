<?php
/**
 * @var string      $content
 * @var string|null $title
 */

$pageTitle = (string) ($title ?? 'Dashboard');
$appName = App::$config->str('app_name', 'NSWebhook');
$signedIn = Auth::signedIn();
$currentUser = Auth::sessionUser();
$displayName = trim(($currentUser['display_name'] ?? '') !== ''
    ? (string) $currentUser['display_name']
    : (string) ($currentUser['username'] ?? ''));
if ($displayName === '') {
    $displayName = 'Signed in';
}
$isSuperUser = ($currentUser['scope'] ?? '') === 'Super User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> &middot; <?= e($appName) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='0.9em' font-size='90'%3E%F0%9F%AA%9D%3C/text%3E%3C/svg%3E">
<script>
// Apply the saved theme before first paint to avoid a flash.
(function () {
  var theme = null;
  try { theme = localStorage.getItem('theme'); } catch (e) {}
  if (theme !== 'light' && theme !== 'dark') {
    theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  document.documentElement.setAttribute('data-theme', theme);
})();
</script>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?= $signedIn ? '/' : '/login' ?>">
      <span class="brand-mark" aria-hidden="true">&#x26A1;</span>
      <span><?= e($appName) ?></span>
    </a>
    <nav class="nav">
      <?php if ($signedIn): ?>
        <a class="nav-link" href="/">Subscriptions</a>
        <a class="nav-link" href="/subscriptions/create">New</a>
        <a class="nav-link" href="/docs">Docs</a>
        <?php if ($isSuperUser): ?>
          <a class="nav-link" href="/logs">Logs</a>
          <?php $pendingApprovals = ApprovalStore::pendingCount(); ?>
          <a class="nav-link" href="/approvals">Approvals<?php if ($pendingApprovals > 0): ?> <span class="badge badge-pending nav-count"><?= $pendingApprovals ?></span><?php endif; ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($signedIn): ?>
        <span class="user-chip" title="<?= e($currentUser['username'] ?? ($currentUser['login'] ?? '')) ?>">
          <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($displayName, 0, 1))) ?></span>
          <span class="user-name"><?= e($displayName) ?></span>
        </span>
        <form method="post" action="/logout" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
        </form>
      <?php endif; ?>
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle dark mode" title="Toggle dark mode">
        <svg class="icon icon-sun" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        <svg class="icon icon-moon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
      </button>
    </nav>
  </div>
</header>

<main class="container">
  <?php if (App::$config->get('demo_mode', false) === true): ?>
    <div class="banner banner-info">
      <strong>Demo mode:</strong> API calls are mocked and sample data is stored locally —
      set <code>demo_mode</code> to <code>false</code> in <code>config/config.local.php</code> to use the live API.
    </div>
  <?php elseif (!App::$config->isConfigured()): ?>
    <div class="banner banner-warning">
      <strong>Not configured:</strong> add your OAuth <code>client_id</code> and <code>client_secret</code> to <code>config/config.php</code> before signing in.
    </div>
  <?php endif; ?>

  <div class="toasts" data-toasts aria-live="polite">
    <?php foreach (Session::pullFlashes() as $flash): ?>
      <div class="toast toast-<?= e($flash['type']) ?>" data-toast role="status">
        <span class="toast-msg"><?= e($flash['message']) ?></span>
        <button type="button" class="toast-close" data-toast-close aria-label="Dismiss">&times;</button>
      </div>
    <?php endforeach; ?>
  </div>

  <?= $content ?>
</main>

<footer class="footer">
  <span><?= e($appName) ?> &middot; webhook management portal</span>
</footer>

<?php if ($signedIn && !$isSuperUser && !empty($_SESSION['approval_notice'])): ?>
  <?php unset($_SESSION['approval_notice']); ?>
  <div class="modal-backdrop" data-approval-notice hidden
       data-user="<?= e((string) ($currentUser['username'] ?? $currentUser['login'] ?? '')) ?>">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="approval-notice-title">
      <h2 id="approval-notice-title" class="modal-title">Edit &amp; delete need approval</h2>
      <p>
        Editing or deleting a subscription from your account sends an
        <strong>approval request to Dynalink</strong>. A Super User reviews each
        request and applies it with their own credentials.
      </p>
      <div class="modal-actions">
        <button type="button" class="btn btn-primary" data-notice-today>Do not remind me today</button>
        <button type="button" class="btn btn-secondary" data-notice-close>Close</button>
      </div>
    </div>
  </div>
<?php endif; ?>

<script src="/assets/app.js" defer></script>
</body>
</html>
