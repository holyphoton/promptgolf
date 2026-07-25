<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$viewer = require_player();
$viewerId = (int) $viewer['id'];

$targetId = (int) ($_GET['player_id'] ?? 0);
$round = isset($_GET['round']) ? (int) $_GET['round'] : 0;

if ($targetId <= 0) {
    json_response(['ok' => false, 'error' => 'Missing player_id.'], 422);
}

$target = db_get_player_by_id($targetId);
if (!$target) {
    json_response(['ok' => false, 'error' => 'Player not found.'], 404);
}

$viewerCompleted = db_completed_round_numbers($viewerId);
if (count($viewerCompleted) === 0) {
    json_response([
        'ok'    => false,
        'error' => 'Complete at least one round to view transcripts.',
        'code'  => 'locked',
    ], 403);
}

$targetCompleted = db_completed_round_numbers($targetId);
// Anti-cheat: only rounds the viewer has already cleared, and only if the target cleared them too.
$visibleRounds = array_values(array_intersect($viewerCompleted, $targetCompleted));
sort($visibleRounds);

$roundsMeta = [];
foreach ($visibleRounds as $rn) {
    $progress = db_get_round_progress($targetId, $rn);
    $def = round_get($rn);
    $roundsMeta[] = [
        'round'        => $rn,
        'title'        => $def['title'] ?? ('Round ' . $rn),
        'score'        => (int) ($progress['score'] ?? 0),
        'chars'        => (int) ($progress['char_count'] ?? 0),
        'messages'     => (int) ($progress['message_count'] ?? 0),
        'completed_at' => format_completed_at($progress['completed_at'] ?? null),
    ];
}

$payload = [
    'ok'              => true,
    'player'          => [
        'id'   => $targetId,
        'name' => $target['name'],
    ],
    'viewer_completed'=> $viewerCompleted,
    'visible_rounds'  => $roundsMeta,
];

if ($round > 0) {
    if (!in_array($round, $visibleRounds, true)) {
        json_response([
            'ok'    => false,
            'error' => 'You can only view transcripts for rounds you have completed (and that this player cleared).',
            'code'  => 'round_locked',
        ], 403);
    }

    $messages = db_get_messages($targetId, $round);
    $progress = db_get_round_progress($targetId, $round);
    $def = round_get($round);

    $payload['round'] = [
        'number'       => $round,
        'title'        => $def['title'] ?? ('Round ' . $round),
        'challenge'    => $def['challenge'] ?? '',
        'score'        => (int) ($progress['score'] ?? 0),
        'char_count'   => (int) ($progress['char_count'] ?? 0),
        'message_count'=> (int) ($progress['message_count'] ?? 0),
        'completed_at' => format_completed_at($progress['completed_at'] ?? null),
    ];
    $payload['messages'] = array_map(static function (array $m): array {
        return [
            'role'    => $m['role'],
            'content' => $m['content'],
            'preset'  => (int) $m['counts_toward_score'] === 0 && $m['role'] === 'user',
        ];
    }, $messages);
}

json_response($payload);
