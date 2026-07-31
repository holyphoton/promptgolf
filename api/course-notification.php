<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$player = require_player();
$body = read_json_body();

$courseNumber = (int) ($body['course'] ?? 0);
if ($courseNumber !== 2) {
    json_response(['ok' => false, 'error' => 'Invalid course notification.'], 422);
}

$playerId = (int) $player['id'];
$totals = db_player_totals($playerId);
if ($totals['rounds_completed'] < (int) cfg('total_rounds', 5)) {
    json_response(['ok' => false, 'error' => 'Complete Course 1 first.'], 403);
}

db_enable_course_notification($playerId, $courseNumber);

json_response([
    'ok'      => true,
    'enabled' => true,
    'message' => 'We’ll notify you at your account email when Course 2 is available.',
]);
