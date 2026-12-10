<?php
/**
 * @var string $title
 * @var string $message
 */
?>
<div class="page-head">
  <div>
    <h1><?= e($title) ?></h1>
  </div>
</div>

<div class="card error-card">
  <p><?= e($message) ?></p>
  <div class="form-actions">
    <a class="btn btn-secondary" href="javascript:history.back()">Go back</a>
    <a class="btn btn-primary" href="/">Dashboard</a>
  </div>
</div>
