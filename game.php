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

// Hidden admin retry: game.php?round=N&admin_retry=ADMIN_SECRET
// Resets that round for the signed-in player, then redirects to a clean URL.
if (isset($_GET['admin_retry']) && admin_secret_ok((string) $_GET['admin_retry'])) {
    $retryRound = $roundParam > 0 ? $roundParam : 1;
    if (round_exists($retryRound)) {
        db_reset_round($playerId, $retryRound);
        admin_grant_round_access($retryRound);
        header('Location: game.php?round=' . $retryRound);
        exit;
    }
}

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
      data-msg-weight="<?= (int) cfg('score_message_weight', 10) ?>">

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
    </div>
    <div class="score-formula">
      score = chars×<?= (int) cfg('score_char_weight', 1) ?> + msgs×<?= (int) cfg('score_message_weight', 10) ?>
    </div>
    <div class="round-nav">
      <span class="round-nav-label">Go to Round:</span>
      <div class="round-pills" id="round-pills" aria-label="Round progress"></div>
    </div>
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
  <div class="modal-card animate__animated animate__zoomIn" role="dialog" aria-modal="true" aria-labelledby="win-title">
    <button type="button" class="modal-close" id="win-close" aria-label="Close" data-close-modal>&times;</button>
    <div class="pixel-burst" aria-hidden="true"></div>
    <h2 id="win-title">ROUND CLEARED</h2>
    <dl class="win-stats" id="win-stats">
      <div><dt>Characters</dt><dd id="win-chars">0</dd></div>
      <div><dt>Messages</dt><dd id="win-msgs">0</dd></div>
      <div><dt>Score this hole</dt><dd id="win-hole">0</dd></div>
      <div><dt>Total Score</dt><dd id="win-total">0</dd></div>
    </dl>
    <p class="win-published" id="win-published"><span class="win-check" aria-hidden="true">✓</span> Score published</p>
    <div class="modal-actions">
      <a class="btn btn-ghost" href="leaderboard.php">Leaderboard</a>
      <button type="button" class="btn btn-primary" id="win-next">Next Round →</button>
    </div>
  </div>
</div>
<?php
layout_foot('<script src="assets/js/game.js"></script>');
