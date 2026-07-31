<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$supportEmail = trim((string) cfg('support_email', ''));
$analyticsEnabled = preg_match(
    '/^G-[A-Z0-9]+$/i',
    trim((string) cfg('ga_measurement_id', ''))
) === 1;

layout_head(
    'Privacy Policy',
    '',
    'How Prompt Golf collects, uses, and protects account and gameplay data.'
);
layout_nav('');
?>
<main class="shell policy-page">
  <article class="panel policy-card">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./privacy</span>
    </div>
    <div class="policy-content">
      <p class="eyebrow">Effective 31 July 2026</p>
      <h1 class="pixel-title sm">PRIVACY POLICY</h1>

      <h2>What we store</h2>
      <p>Prompt Golf stores the display name and email address you provide, a one-way password hash, game scores and progress, prompts and AI responses, any round ideas or votes you submit, and your course-notification preference. We also keep short-lived password-reset token hashes and security/rate-limit records.</p>
      <p>We do not collect phone numbers, store plaintext passwords, sell personal information, or use your data for advertising.</p>

      <h2>Public game information</h2>
      <p>Your display name, completed rounds, and scores appear on the public leaderboard. Players who have cleared the same rounds may view the associated gameplay transcripts as described in the game.</p>

      <h2>Analytics and service providers</h2>
      <?php if ($analyticsEnabled): ?>
        <p>We use Google Analytics 4 for basic usage measurement, such as page visits, device/browser information, referrers, and approximate location. Advertising and Google Signals are disabled in our configuration. Google may process analytics identifiers and cookies under its own privacy terms.</p>
      <?php else: ?>
        <p>Google Analytics 4 is supported but is not enabled on this deployment. If enabled, it provides basic usage measurement such as page visits, device/browser information, referrers, and approximate location; advertising and Google Signals remain disabled.</p>
      <?php endif; ?>
      <p>Google reCAPTCHA helps prevent automated abuse. Azure OpenAI processes gameplay prompts and responses. Our SMTP provider processes email addresses to deliver password-reset messages and requested course-availability notifications. These providers process data under their own terms.</p>

      <h2>How we use and retain data</h2>
      <p>We use data to operate accounts, run the game and leaderboard, prevent abuse, recover accounts, diagnose failures, understand basic product usage, and send a Course 2 availability email only when you explicitly request it. Data is retained while needed to provide the service, maintain game integrity, honor your notification choice, or meet legal and security obligations.</p>

      <h2>Your choices</h2>
      <p>You can avoid Google Analytics using browser privacy controls or an analytics blocker. Course notifications are opt-in; you may withdraw that request, or request access to or deletion of your account data, by contacting the operator<?= $supportEmail !== '' ? ' at <a href="mailto:' . h($supportEmail) . '">' . h($supportEmail) . '</a>' : '' ?>.</p>

      <h2>Security and changes</h2>
      <p>We use password hashing, CSRF protection, restricted sessions, and rate limits, but no online service can guarantee absolute security. We may update this policy as the service changes and will revise the effective date above.</p>

      <a class="btn btn-ghost policy-back" href="index.php">← Back to Lobby</a>
    </div>
  </article>
</main>
<?php
layout_foot();
