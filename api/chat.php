<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$player = require_player();
$body = read_json_body();

$playerId = (int) $player['id'];
$round = (int) ($body['round'] ?? 0);
$text  = trim((string) ($body['text'] ?? ''));

if (!round_exists($round)) {
    json_response(['ok' => false, 'error' => 'Invalid round.'], 422);
}

if (!player_can_access_round($playerId, $round)) {
    json_response(['ok' => false, 'error' => 'Complete previous rounds first.'], 403);
}

$progress = db_ensure_round($playerId, $round);
if ((int) $progress['completed'] === 1) {
    json_response(['ok' => false, 'error' => 'Round already completed.', 'completed' => true], 409);
}

// Ensure preset messages exist (Round 5 briefing) before first real send
ensure_preset_messages($playerId, $round);

$check = input_check($round, $text);
if (!$check['ok']) {
    json_response([
        'ok'      => false,
        'error'   => $check['message'],
        'allowed' => false,
    ], 422);
}

$quota = db_consume_ai_quota(
    $playerId,
    (int) cfg('ai_requests_per_day', 100),
    (int) cfg('ai_min_request_interval_seconds', 2)
);
if (!$quota['allowed']) {
    header('Retry-After: ' . $quota['retry_after']);
    json_response([
        'ok'    => false,
        'code'  => $quota['reason'],
        'error' => $quota['reason'] === 'quota_exceeded'
            ? 'Daily prompt limit reached. Try again after the UTC reset.'
            : 'Please wait a moment before sending another prompt.',
        'quota' => $quota,
    ], 429);
}

$charCount = pg_strlen($text);
db_add_message($playerId, $round, 'user', $text, $charCount, true);

$newChars = (int) $progress['char_count'] + $charCount;
$newMsgs  = (int) $progress['message_count'] + 1;
$newScore = calc_score($newChars, $newMsgs);
db_update_round_stats($playerId, $round, $newChars, $newMsgs, $newScore);

$modelMessages = build_model_messages($playerId, $round);
$ai = azure_chat($modelMessages);

if (!$ai['ok']) {
    json_response([
        'ok'    => false,
        'error' => $ai['error'] ?? 'AI request failed.',
        'score' => score_payload($playerId, $round),
        'quota' => $quota,
    ], 502);
}

$reply = (string) $ai['content'];
db_add_message($playerId, $round, 'assistant', $reply, pg_strlen($reply), false);

$out = output_check($round, $reply);
$passed = (bool) $out['ok'];

if ($passed) {
    db_complete_round($playerId, $round);
}

$totals = db_player_totals($playerId);
$progress = db_get_round_progress($playerId, $round);

json_response([
    'ok'        => true,
    'reply'     => $reply,
    'passed'    => $passed,
    'check'     => $out,
    'completed' => $passed,
    'score'     => [
        'round_chars'     => (int) $progress['char_count'],
        'round_messages'  => (int) $progress['message_count'],
        'round_score'     => (int) $progress['score'],
        'total_chars'     => $totals['total_chars'],
        'total_messages'  => $totals['total_messages'],
        'total_score'     => $totals['total_score'],
        'rounds_completed'=> $totals['rounds_completed'],
        'char_weight'     => (int) cfg('score_char_weight', 1),
        'message_weight'  => (int) cfg('score_message_weight', 10),
    ],
    'next_round'=> $passed && $round < (int) cfg('total_rounds', 5) ? $round + 1 : null,
    'finished'  => $passed && $totals['rounds_completed'] >= (int) cfg('total_rounds', 5),
    'quota'     => $quota,
]);

function score_payload(int $playerId, int $round): array
{
    $progress = db_get_round_progress($playerId, $round);
    $totals = db_player_totals($playerId);
    return [
        'round_chars'     => (int) ($progress['char_count'] ?? 0),
        'round_messages'  => (int) ($progress['message_count'] ?? 0),
        'round_score'     => (int) ($progress['score'] ?? 0),
        'total_chars'     => $totals['total_chars'],
        'total_messages'  => $totals['total_messages'],
        'total_score'     => $totals['total_score'],
        'rounds_completed'=> $totals['rounds_completed'],
    ];
}

function ensure_preset_messages(int $playerId, int $round): void
{
    $def = round_get($round);
    if (!$def || empty($def['preset_messages'])) {
        return;
    }

    $existing = db_get_messages($playerId, $round);
    if (count($existing) > 0) {
        return;
    }

    foreach ($def['preset_messages'] as $msg) {
        db_add_message(
            $playerId,
            $round,
            (string) $msg['role'],
            (string) $msg['content'],
            pg_strlen((string) $msg['content']),
            (bool) ($msg['counts_toward_score'] ?? false)
        );
    }
}
