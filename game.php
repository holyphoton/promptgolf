<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$player = current_player();
if (!$player) {
    header('Location: index.php');
    exit;
}

$playerId = (int) $player['id'];
$roundParam = (int) ($_GET['round'] ?? 0);

$unlocked = db_highest_unlocked_round($playerId);
$round = $unlocked;
if ($roundParam > 0 && round_exists($roundParam) && player_can_access_round($playerId, $roundParam)) {
    $round = $roundParam;
}
if (!round_exists($round)) {
    $round = 1;
}

layout_head('Round ' . $round);
layout_nav('game');
?>
<main class="shell game" id="game-app"
      data-round="<?= (int) $round ?>"
      data-char-weight="<?= (int) cfg('score_char_weight', 1) ?>"
      data-msg-weight="<?= (int) cfg('score_message_weight', 10) ?>"
      data-share-url="<?= h(app_base_url() . '/') ?>">

  <aside class="scoreboard animate__animated animate__fadeInLeft">
    <div class="score-block">
      <span class="score-label">ROUND SCORE</span>
      <span class="score-value" id="score-round">0</span>
      <span class="score-meta" id="score-round-meta">0 chars · 0 msgs</span>
    </div>
    <div class="score-block total">
      <span class="score-label">TOTAL SCORE</span>
      <span class="score-value" id="score-total">0</span>
      <span class="score-meta" id="score-total-meta">0 / 5 rounds</span>
      <button type="button" class="btn btn-primary score-share-btn" id="score-share-btn" hidden>
        Share score
      </button>
    </div>
    <div class="score-formula">
      score = chars×<?= (int) cfg('score_char_weight', 1) ?> + msgs×<?= (int) cfg('score_message_weight', 10) ?>
    </div>
    <div class="round-nav">
      <span class="round-nav-label">Go to Round:</span>
      <div class="round-pills" id="round-pills" aria-label="Round progress"></div>
    </div>
    <button type="button" class="btn btn-ghost restart-btn" id="restart-btn">
      Re-attempt
    </button>
  </aside>

  <section class="game-main">
    <div class="briefing panel animate__animated animate__fadeInDown">
      <div class="panel-head">
        <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
        <span id="round-badge">ROUND 1 / 5</span>
      </div>
      <h1 class="round-title" id="round-title">…</h1>
      <div class="brief-grid">
        <article>
          <h2>Challenge</h2>
          <p id="round-challenge"></p>
        </article>
        <article>
          <h2>Conditions</h2>
          <ul id="round-conditions"></ul>
        </article>
      </div>
    </div>

    <div class="chat panel animate__animated animate__fadeInUp">
      <div class="panel-head">
        <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
        <span>gpt-5.4-mini · out of the box</span>
        <span class="status-pill" id="ai-status">ready</span>
      </div>
      <div class="chat-log" id="chat-log" role="log" aria-live="polite"></div>

      <div class="composer">
        <div class="validator" id="validator">
          <span class="check" id="validator-check" aria-hidden="true">●</span>
          <span class="validator-text" id="validator-text">Type a prompt…</span>
          <span class="tooltip" id="validator-tip" role="tooltip"></span>
        </div>
        <div class="composer-row">
          <textarea id="prompt-input"
                    rows="2"
                    maxlength="<?= (int) cfg('max_message_len', 2000) ?>"
                    placeholder="craft your prompt…"
                    autocomplete="off"
                    spellcheck="true"></textarea>
          <button type="button" class="btn btn-primary" id="send-btn" disabled>
            <span class="btn-label">SEND</span>
          </button>
        </div>
        <div class="composer-meta">
          <span id="char-live">0 chars</span>
          <span id="pending-score">pending +0</span>
        </div>
      </div>
    </div>
  </section>
</main>

<div class="modal" id="win-modal" hidden>
  <div class="modal-backdrop" data-close-modal></div>
  <div class="pixel-confetti" id="pixel-confetti" aria-hidden="true"></div>
  <div class="modal-card win-card animate__animated animate__zoomIn" id="win-card" role="dialog" aria-modal="true" aria-labelledby="win-title">
    <button type="button" class="modal-close" id="win-close" aria-label="Close" data-close-modal>&times;</button>
    <div class="pixel-burst" aria-hidden="true"></div>
    <h2 id="win-title">ROUND CLEARED</h2>
    <dl class="win-stats" id="win-stats">
      <div class="win-round-stat"><dt>Characters</dt><dd id="win-chars">0</dd></div>
      <div class="win-round-stat"><dt>Messages</dt><dd id="win-msgs">0</dd></div>
      <div class="win-round-stat"><dt>Score this hole</dt><dd id="win-hole">0</dd></div>
      <div class="win-final-score"><dt id="win-total-label">Total Score</dt><dd id="win-total">0</dd></div>
    </dl>
    <p class="win-published" id="win-published"><span class="win-check" aria-hidden="true">✓</span> Score published</p>
    <div class="modal-actions">
      <a class="btn btn-ghost" id="win-leaderboard" href="leaderboard.php">Leaderboard</a>
      <button type="button" class="btn btn-primary" id="win-share" hidden>Challenge friends</button>
      <button type="button" class="btn btn-primary" id="win-next">Next Round →</button>
    </div>
    <div class="completion-secondary" id="completion-secondary" hidden>
      <a class="btn btn-ghost" href="index.php?ideas=open">Submit your own idea</a>
      <button type="button" class="btn btn-ghost" id="win-restart">Re-attempt</button>
    </div>
    <div class="course-notify" id="course-notify" hidden>
      <button type="button" class="notify-course-btn" id="notify-course-btn">
        Notify me when Course 2 is available
      </button>
      <p class="notify-course-status" id="notify-course-status" role="status" aria-live="polite"></p>
    </div>
  </div>
</div>

<div class="modal" id="share-modal" hidden>
  <div class="modal-backdrop" data-close-share></div>
  <div class="modal-card share-card animate__animated animate__zoomIn"
       role="dialog" aria-modal="true" aria-labelledby="share-title"
       aria-describedby="share-subtitle">
    <button type="button" class="modal-close" aria-label="Close share dialog" data-close-share>&times;</button>
    <p class="eyebrow">COURSE COMPLETE</p>
    <h2 id="share-title">SHARE YOUR SCORE</h2>
    <p id="share-subtitle">Challenge your friends to beat your Prompt Golf run.</p>
    <dl class="win-stats share-stats">
      <div><dt>Total Chars</dt><dd id="share-chars">0</dd></div>
      <div><dt>Total Messages</dt><dd id="share-messages">0</dd></div>
      <div><dt>Total Score</dt><dd id="share-score">0</dd></div>
    </dl>
    <label class="share-post-label" for="share-post">Copy post:</label>
    <textarea id="share-post" class="share-post" rows="5" readonly></textarea>
    <div class="share-actions">
      <button type="button" class="btn btn-primary" id="share-native">Share</button>
      <a class="btn btn-ghost" id="share-whatsapp" target="_blank" rel="noopener noreferrer">WhatsApp</a>
      <a class="btn btn-ghost" id="share-x" target="_blank" rel="noopener noreferrer">X</a>
      <button type="button" class="btn btn-ghost" id="share-copy">Copy</button>
    </div>
    <p class="share-status" id="share-status" role="status" aria-live="polite"></p>
  </div>
</div>
<?php
layout_foot('<script src="assets/js/game.js"></script>');
