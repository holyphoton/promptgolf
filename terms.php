<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$supportEmail = trim((string) cfg('support_email', ''));

layout_head(
    'Terms of Use',
    '',
    'Terms governing public use of Prompt Golf.'
);
layout_nav('');
?>
<main class="shell policy-page">
  <article class="panel policy-card">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./terms</span>
    </div>
    <div class="policy-content">
      <p class="eyebrow">Effective 29 July 2026</p>
      <h1 class="pixel-title sm">TERMS OF USE</h1>

      <h2>Using Prompt Golf</h2>
      <p>Prompt Golf is an experimental prompt-engineering game. You must provide accurate account information, protect your password, and be at least 13 years old or meet the minimum age required in your country.</p>

      <h2>Public gameplay</h2>
      <p>Your display name and scores are public. Gameplay transcripts may be shown to other signed-in players who have already completed the same rounds. Do not submit confidential, personal, unlawful, or sensitive information in prompts, display names, or ideas.</p>

      <h2>Fair play and acceptable use</h2>
      <p>Do not automate gameplay, bypass round restrictions, manipulate scores, probe other accounts, overload the service, evade quotas, scrape data, or submit abusive or illegal content. We may remove content, reset scores, suspend accounts, or block access when needed to protect the game and its users.</p>

      <h2>AI output and availability</h2>
      <p>AI responses can be incorrect, unexpected, or offensive and should not be treated as professional advice. The service, rounds, scoring, quotas, models, and leaderboard may change or be unavailable without notice.</p>

      <h2>Ownership</h2>
      <p>You retain rights in content you submit. You grant Prompt Golf a limited permission to store, process, display, and reproduce that content only as needed to operate, secure, and improve the game.</p>

      <h2>Disclaimer and liability</h2>
      <p>The service is provided “as is” without warranties. To the maximum extent permitted by law, the operator is not liable for indirect losses, lost data, unavailable service, or actions taken based on AI output.</p>

      <h2>Contact and changes</h2>
      <p>We may update these terms as Prompt Golf evolves. Continued use after an update means you accept the revised terms. Questions can be sent<?= $supportEmail !== '' ? ' to <a href="mailto:' . h($supportEmail) . '">' . h($supportEmail) . '</a>' : ' to the site operator' ?>.</p>

      <a class="btn btn-ghost policy-back" href="index.php">← Back to Lobby</a>
    </div>
  </article>
</main>
<?php
layout_foot();
