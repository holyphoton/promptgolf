<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$player = current_player();
$captchaHead = !$player && recaptcha_enabled()
    ? '<script src="https://www.google.com/recaptcha/api.js" async defer></script>'
    : '';

layout_head(
    'Lobby',
    $captchaHead,
    'Prompt Golf — Prompt Engineering As A Sport. Prompt in least strokes to get the AI to respond with the correct answer. Lowest score wins.'
);
layout_nav('lobby');
?>
<main class="shell lobby" id="lobby-app"
      data-signed-in="<?= $player ? '1' : '0' ?>"
      data-player-name="<?= $player ? h((string) $player['name']) : '' ?>">
  <section class="hero animate__animated animate__fadeIn">
    <p class="eyebrow blink">> boot sequence · game start</p>
    <h1 class="pixel-title">
      <span class="glitch" data-text="PROMPT GOLF">PROMPT GOLF</span>
    </h1>
    <p class="tagline">Prompt Engineering As A Sport</p>
    <p class="lede">
      Prompt in least strokes to get the AI to respond with the correct answer.<br><br>
      Scoring:<br>
      <?= (int) cfg('score_char_weight', 1) ?> point per character used +<br>
      <?= (int) cfg('score_message_weight', 10) ?> points per message sent<br>
      <strong>Lowest score wins.</strong>
    </p>
  </section>

  <section class="panel signup-panel animate__animated animate__fadeInUp">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./account</span>
    </div>
    <?php if ($player): ?>
      <div class="signed-in-box">
        <p class="signed-in-label">Signed in as</p>
        <p class="signed-in-name"><?= h((string) $player['name']) ?></p>
        <a class="btn btn-primary" href="game.php">
          <span class="btn-label">CONTINUE →</span>
        </a>
      </div>
    <?php else: ?>
      <div class="auth-tabs" role="tablist" aria-label="Account access">
        <button type="button" class="auth-tab is-active" id="auth-signup-tab"
                data-auth-mode="signup" role="tab" aria-selected="true">
          New player
        </button>
        <button type="button" class="auth-tab" id="auth-login-tab"
                data-auth-mode="login" role="tab" aria-selected="false">
          Sign in
        </button>
      </div>
      <form id="signup-form" class="signup-form" novalidate
            data-captcha-ready="<?= recaptcha_configuration_valid() ? '1' : '0' ?>">
        <input type="hidden" name="mode" id="auth-mode" value="signup">
        <label id="auth-name-field">
          <span>Name</span>
          <input type="text" name="name" id="auth-name" autocomplete="name"
                 maxlength="80" required placeholder="leaderboard name">
        </label>
        <label>
          <span>Email</span>
          <input type="email" name="email" autocomplete="email"
                 maxlength="160" required placeholder="you@domain.dev">
        </label>
        <label>
          <span>Password</span>
          <input type="password" name="password" id="auth-password"
                 autocomplete="new-password"
                 data-min-chars="<?= (int) cfg('password_min_length', 8) ?>"
                 data-max-chars="<?= (int) cfg('password_max_length', 20) ?>"
                 required placeholder="<?= (int) cfg('password_min_length', 8) ?>–<?= (int) cfg('password_max_length', 20) ?> characters">
        </label>
        <p class="fineprint" id="auth-hint">Only used to save your score and track your progress. No marketing, ever.</p>
        <?php if (!recaptcha_configuration_valid()): ?>
          <p class="form-error" id="captcha-config-warning">
            New account protection is not configured yet.
          </p>
        <?php endif; ?>
        <?php if (recaptcha_enabled()): ?>
          <div class="auth-captcha" id="auth-captcha">
            <div class="g-recaptcha" data-sitekey="<?= h(recaptcha_site_key()) ?>" data-theme="dark"></div>
          </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary" id="signup-btn">
          <span class="btn-label">START PLAYING →</span>
        </button>
        <a class="forgot-password-link" id="forgot-password-link" href="forgot-password.php" hidden>
          Forgot password?
        </a>
        <?php if (isset($_GET['password_reset'])): ?>
          <p class="form-ok">Password updated. Sign in with your new password.</p>
        <?php endif; ?>
        <p class="form-error" id="signup-error" role="alert" hidden></p>
      </form>
    <?php endif; ?>
  </section>

  <section class="rounds-preview animate__animated animate__fadeIn">
    <h2 class="section-title">// course map</h2>
    <ol class="round-grid">
      <?php foreach (rounds_all() as $r): ?>
        <li class="round-card" style="--i:<?= (int) $r['number'] ?>">
          <span class="rn">R<?= (int) $r['number'] ?></span>
          <strong><?= h($r['title']) ?></strong>
          <span><?= h($r['challenge']) ?></span>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="ideas-cta animate__animated animate__fadeIn">
    <button type="button" class="btn btn-primary" id="ideas-open-btn">
      <span class="btn-label">SEND ROUND IDEAS</span>
    </button>
    <div class="github-cta">
      <a class="github-badge" href="https://github.com/holyphoton/promptgolf" target="_blank" rel="noopener noreferrer" title="View on GitHub">
        <svg class="github-icon" viewBox="0 0 16 16" aria-hidden="true">
          <path fill="currentColor" d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/>
        </svg>
        <span>Star on GitHub</span>
      </a>
      <a class="github-url" href="https://github.com/holyphoton/promptgolf" target="_blank" rel="noopener noreferrer">
        github.com/holyphoton/promptgolf
      </a>
    </div>
  </section>

  <nav class="legal-links" aria-label="Legal">
    <a href="privacy.php">Privacy Policy</a>
    <span aria-hidden="true">·</span>
    <a href="terms.php">Terms of Use</a>
  </nav>
</main>

<div class="modal" id="ideas-modal" hidden>
  <div class="modal-backdrop" data-close-ideas></div>
  <div class="modal-card ideas-card animate__animated animate__zoomIn" role="dialog" aria-modal="true" aria-labelledby="ideas-title">
    <button type="button" class="modal-close" aria-label="Close" data-close-ideas>&times;</button>
    <h2 id="ideas-title">ROUND IDEAS</h2>
    <p class="ideas-sub">Pitch a future hole. Best ideas rise with upvotes.</p>

    <div id="ideas-content">
      <div class="ideas-tabs" role="tablist">
        <button type="button" class="ideas-tab is-active" data-tab="submit" role="tab" aria-selected="true">Submit</button>
        <button type="button" class="ideas-tab" data-tab="view" role="tab" aria-selected="false">View Ideas</button>
      </div>

      <div class="ideas-pane is-active" id="ideas-pane-submit" role="tabpanel">
        <div class="ideas-signin-prompt" id="ideas-signin-prompt" <?= $player ? 'hidden' : '' ?>>
          <p>Sign-in first</p>
          <button type="button" class="btn btn-primary" data-close-ideas data-scroll-signup>Go to account</button>
        </div>
        <form id="ideas-form" class="ideas-form" novalidate <?= $player ? '' : 'hidden' ?>>
          <p class="ideas-from">From: <strong id="ideas-player-name"><?= $player ? h((string) $player['name']) : '' ?></strong></p>
          <label>
            <span>Subject</span>
            <input type="text" name="subject" id="ideas-subject" maxlength="120" required placeholder="Emoji-only jailbreak">
          </label>
          <label>
            <span>Idea</span>
            <textarea name="body" id="ideas-body" rows="5" maxlength="4000" required placeholder="Describe the challenge, conditions, and win criteria…"></textarea>
          </label>
          <button type="submit" class="btn btn-primary" id="ideas-submit-btn">
            <span class="btn-label">SUBMIT IDEA</span>
          </button>
          <p class="form-error" id="ideas-error" hidden></p>
          <p class="form-ok" id="ideas-ok" hidden>Idea submitted.</p>
        </form>
      </div>

      <div class="ideas-pane" id="ideas-pane-view" role="tabpanel" hidden>
        <div class="ideas-list" id="ideas-list">
          <div class="transcript-empty">Loading…</div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
$scripts = '<script src="assets/js/ideas.js"></script>';
if (!$player) {
    $scripts = '<script src="assets/js/signup.js"></script>' . $scripts;
}
layout_foot($scripts);
