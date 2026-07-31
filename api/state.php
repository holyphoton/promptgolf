<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$player = require_player();
$playerId = (int) $player['id'];

$round = (int) ($_GET['round'] ?? 0);
$unlocked = db_highest_unlocked_round($playerId);

if (!round_exists($round) || !player_can_access_round($playerId, $round)) {
    $round = db_highest_unlocked_round($playerId);
    if (!round_exists($round)) {
        $round = 1;
    }
}

$def = round_get($round);
$progress = db_ensure_round($playerId, $round);

// Inject preset messages (Round 5) when the player opens the round
if (!empty($def['preset_messages'])) {
    $existing = db_get_messages($playerId, $round);
    if (count($existing) === 0) {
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
}

$messages = db_get_messages($playerId, $round);
$totals = db_player_totals($playerId);
$allProgress = db_get_all_progress($playerId);
$quota = db_ai_quota_status(
    $playerId,
    (int) cfg('ai_requests_per_day', 100)
);

json_response([
    'ok'     => true,
    'player' => [
        'id'   => $playerId,
        'name' => $player['name'],
    ],
    'round'  => [
        'number'      => $round,
        'title'       => $def['title'],
        'challenge'   => $def['challenge'],
        'conditions'  => $def['conditions'],
        'explanation' => $def['explanation'],
        'completed'   => (int) $progress['completed'] === 1,
        'checkers'    => checkers_client_meta($round),
    ],
    'messages' => array_map(static function (array $m): array {
        return [
            'role'    => $m['role'],
            'content' => $m['content'],
            'preset'  => (int) $m['counts_toward_score'] === 0 && $m['role'] === 'user',
        ];
    }, $messages),
    'score' => [
        'char_weight'     => (int) cfg('score_char_weight', 1),
        'message_weight'  => (int) cfg('score_message_weight', 10),
        'round_chars'     => (int) $progress['char_count'],
        'round_messages'  => (int) $progress['message_count'],
        'round_score'     => (int) $progress['score'],
        'total_chars'     => $totals['total_chars'],
        'total_messages'  => $totals['total_messages'],
        'total_score'     => $totals['total_score'],
        'rounds_completed'=> $totals['rounds_completed'],
    ],
    'progress' => array_map(static function (array $p): array {
        return [
            'round'      => (int) $p['round_number'],
            'completed'  => (int) $p['completed'] === 1,
            'score'      => (int) $p['score'],
            'chars'      => (int) $p['char_count'],
            'messages'   => (int) $p['message_count'],
        ];
    }, $allProgress),
    'unlocked'     => $unlocked,
    'total_rounds' => (int) cfg('total_rounds', 5),
    'course_2_notification' => db_course_notification_enabled($playerId, 2),
    'quota'        => $quota,
]);
