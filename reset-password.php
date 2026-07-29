<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

header('Referrer-Policy: no-referrer');

$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$validToken = preg_match('/^[a-f0-9]{64}$/', $token) === 1
    && db_password_reset_token_is_valid(hash('sha256', $token));

layout_head(
    'Reset Password',
    '',
    'Choose a new password for your Prompt Golf account.'
);
layout_nav('');
?>
<main class="shell auth-page">
  <section class="panel signup-panel animate__animated animate__fadeInUp">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./reset-password</span>
    </div>
    <?php if (!$validToken): ?>
      <div class="signed-in-box">
        <h1 class="auth-page-title">LINK EXPIRED</h1>
        <p class="auth-page-copy">This reset link is invalid, expired, or already used.</p>
        <a class="btn btn-primary" href="forgot-password.php">Request another link</a>
      </div>
    <?php else: ?>
      <form id="password-reset-form" class="signup-form" novalidate>
        <input type="hidden" name="token" value="<?= h($token) ?>">
        <div>
          <h1 class="auth-page-title">NEW PASSWORD</h1>
          <p class="auth-page-copy">Choose a new password for your account.</p>
        </div>
        <label>
          <span>New password</span>
          <input type="password" name="password" autocomplete="new-password"
                 data-min-chars="<?= (int) cfg('password_min_length', 8) ?>"
                 data-max-chars="<?= (int) cfg('password_max_length', 20) ?>"
                 required placeholder="<?= (int) cfg('password_min_length', 8) ?>–<?= (int) cfg('password_max_length', 20) ?> characters">
        </label>
        <label>
          <span>Confirm new password</span>
          <input type="password" name="confirm_password" autocomplete="new-password"
                 data-min-chars="<?= (int) cfg('password_min_length', 8) ?>"
                 data-max-chars="<?= (int) cfg('password_max_length', 20) ?>"
                 required placeholder="repeat password">
        </label>
        <button type="submit" class="btn btn-primary" id="password-reset-btn">
          <span class="btn-label">SET NEW PASSWORD</span>
        </button>
        <p class="form-error" id="password-reset-error" role="alert" hidden></p>
      </form>
    <?php endif; ?>
  </section>
</main>
<?php
$script = $validToken ? '<script src="assets/js/password-reset.js"></script>' : '';
layout_foot($script);
