<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$captchaHead = recaptcha_enabled()
    ? '<script src="https://www.google.com/recaptcha/api.js" async defer></script>'
    : '';

layout_head(
    'Forgot Password',
    $captchaHead,
    'Request a secure Prompt Golf password-reset link.'
);
layout_nav('');
?>
<main class="shell auth-page">
  <section class="panel signup-panel animate__animated animate__fadeInUp">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./forgot-password</span>
    </div>
    <form id="password-reset-request-form" class="signup-form" novalidate>
      <div>
        <h1 class="auth-page-title">RESET PASSWORD</h1>
        <p class="auth-page-copy">Enter your account email. If it exists, we’ll send a one-time reset link.</p>
      </div>
      <label>
        <span>Email</span>
        <input type="email" name="email" autocomplete="email"
               maxlength="160" required placeholder="you@domain.dev">
      </label>
      <?php if (recaptcha_enabled()): ?>
        <div class="auth-captcha">
          <div class="g-recaptcha" data-sitekey="<?= h(recaptcha_site_key()) ?>" data-theme="dark"></div>
        </div>
      <?php endif; ?>
      <?php if (!recaptcha_configuration_valid()): ?>
        <p class="form-error">Password-reset protection is not configured yet.</p>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary" id="password-reset-request-btn"
              <?= recaptcha_configuration_valid() ? '' : 'disabled' ?>>
        <span class="btn-label">EMAIL RESET LINK</span>
      </button>
      <p class="form-error" id="password-reset-request-error" role="alert" hidden></p>
      <p class="form-ok" id="password-reset-request-success" role="status" hidden></p>
      <a class="auth-back-link" href="index.php">← Back to sign in</a>
    </form>
  </section>
</main>
<?php
layout_foot('<script src="assets/js/password-reset.js"></script>');
