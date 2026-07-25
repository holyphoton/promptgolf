<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$player = require_player();
$body = read_json_body();

$round = (int) ($body['round'] ?? 0);
$text  = (string) ($body['text'] ?? '');

if (!round_exists($round)) {
    json_response(['ok' => false, 'error' => 'Invalid round.'], 422);
}

$progress = db_ensure_round((int) $player['id'], $round);
if ((int) $progress['completed'] === 1) {
    json_response([
        'ok'      => false,
        'allowed' => false,
        'message' => 'This round is already completed.',
    ]);
}

$result = input_check($round, $text);
$pendingChars = pg_strlen(trim($text));
$charWeight = (int) cfg('score_char_weight', 1);
$msgWeight  = (int) cfg('score_message_weight', 10);

$roundChars = (int) $progress['char_count'];
$roundMsgs  = (int) $progress['message_count'];

$previewRoundScore = calc_score($roundChars + $pendingChars, $roundMsgs + ($pendingChars > 0 ? 1 : 0));
$totals = db_player_totals((int) $player['id']);
$otherScore = $totals['total_score'] - (int) $progress['score'];

json_response([
    'ok'      => true,
    'allowed' => $result['ok'],
    'message' => $result['message'],
    'score'   => [
        'char_weight'        => $charWeight,
        'message_weight'     => $msgWeight,
        'round_chars'        => $roundChars,
        'round_messages'     => $roundMsgs,
        'pending_chars'      => $pendingChars,
        'preview_round'      => $previewRoundScore,
        'preview_total'      => $otherScore + $previewRoundScore,
        'committed_round'    => (int) $progress['score'],
        'committed_total'    => $totals['total_score'],
    ],
]);
