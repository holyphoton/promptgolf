<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

layout_head('Leaderboard');
layout_nav('board');
?>
<main class="shell board">
  <section class="panel board-panel animate__animated animate__fadeIn">
    <div class="panel-head">
      <span class="panel-lights" aria-hidden="true"><i></i><i></i><i></i></span>
      <span>./live-leaderboard</span>
      <span class="status-pill" id="board-status">syncing</span>
    </div>
    <header class="board-hero">
      <h1 class="pixel-title sm">LEADERBOARD</h1>
      <p>Sorted by rounds completed, then total score.</p>
      <p>Scoring: <?= (int) cfg('score_char_weight', 1) ?> point per character + <?= (int) cfg('score_message_weight', 10) ?> points per message sent</p>
      <p class="fineprint">View Transcript unlocks rounds you’ve already cleared — no peeking ahead.</p>
    </header>

    <div class="table-wrap">
      <table class="leader-table" id="leader-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>Round</th>
            <th>Chars</th>
            <th>Msgs</th>
            <th>Total Score</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="leader-body">
          <tr><td colspan="7" class="empty">Waiting for the first clear…</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</main>

<div class="modal" id="transcript-modal" hidden>
  <div class="modal-backdrop" data-close-transcript></div>
  <div class="modal-card transcript-card animate__animated animate__zoomIn" role="dialog" aria-modal="true" aria-labelledby="transcript-title">
    <button type="button" class="modal-close" aria-label="Close" data-close-transcript>&times;</button>
    <p class="eyebrow">TRANSCRIPT</p>
    <h2 id="transcript-title">Player</h2>
    <p class="transcript-sub" id="transcript-sub">Rounds you’ve both cleared</p>
    <div class="transcript-rounds" id="transcript-rounds"></div>
    <div class="transcript-meta" id="transcript-meta"></div>
    <div class="transcript-log" id="transcript-log" role="log"></div>
  </div>
</div>
<?php
layout_foot('<script src="assets/js/leaderboard.js"></script>');
