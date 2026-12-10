<?php
/**
 * @var bool   $configured
 * @var string $apiBase
 */
?>
<div class="auth-wrap">
  <div class="auth-card card">
    <div class="auth-head">
      <span class="brand-mark brand-mark-lg" aria-hidden="true">&#x26A1;</span>
      <h1>Sign in</h1>
      <p class="muted">Manage NetSapiens webhook event subscriptions.</p>
    </div>

    <form method="post" action="/login" class="form" autocomplete="on">
      <?= csrf_field() ?>

      <label class="field">
        <span class="field-label">Username</span>
        <input type="text" name="username" id="username" required autofocus
               autocomplete="username" placeholder="user@domain.com"
               value="<?= e($_SESSION['old_login'] ?? '') ?>">
      </label>

      <label class="field">
        <span class="field-label">Password</span>
        <input type="password" name="password" id="password" required
               autocomplete="current-password" placeholder="••••••••">
      </label>

      <button type="submit" class="btn btn-primary btn-block">Sign in</button>
    </form>

    <div class="auth-foot muted">
      <?php if ($configured): ?>
        Credentials are verified with the NetSapiens API over OAuth 2.0
        (<code><?= e(parse_url($apiBase, PHP_URL_HOST) ?: $apiBase) ?></code>).
      <?php else: ?>
        Waiting for <code>client_id</code> / <code>client_secret</code> in <code>config/config.php</code>.
      <?php endif; ?>
    </div>
  </div>
</div>
