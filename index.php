<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$player = current_player();

layout_head('Lobby');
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
      <span>./signup</span>
    </div>
    <?php if ($player): ?>
      <div class="signed-in-box">
        <p class="signed-in-label">Signed up as</p>
        <p class="signed-in-name"><?= h((string) $player['name']) ?></p>
        <a class="btn btn-primary" href="game.php">
          <span class="btn-label">CONTINUE →</span>
        </a>
      </div>
    <?php else: ?>
      <form id="signup-form" class="signup-form" novalidate>
        <label>
          <span>Name</span>
          <input type="text" name="name" autocomplete="name" maxlength="80" required placeholder="handle">
        </label>
        <label>
          <span>Email</span>
          <input type="email" name="email" autocomplete="email" maxlength="160" placeholder="you@domain.dev (optional)">
        </label>
        <label>
          <span>Phone</span>
          <input type="tel" name="phone" autocomplete="tel" maxlength="32" placeholder="+91 … (optional)">
        </label>
        <p class="fineprint">No marketing, only to keep in touch with Jugal.</p>
        <button type="submit" class="btn btn-primary" id="signup-btn">
          <span class="btn-label">TEE OFF →</span>
        </button>
        <p class="form-error" id="signup-error" hidden></p>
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
  </section>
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
          <button type="button" class="btn btn-primary" data-close-ideas data-scroll-signup>Go to signup</button>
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
