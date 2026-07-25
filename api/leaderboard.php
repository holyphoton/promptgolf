<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$rows = db_leaderboard(100);
$totalRounds = (int) cfg('total_rounds', 5);

$board = [];
$rank = 0;
foreach ($rows as $row) {
    $rank++;
    $board[] = [
        'rank'             => $rank,
        'player_id'        => (int) $row['player_id'],
        'name'             => $row['name'],
        'rounds_completed' => (int) $row['rounds_completed'],
        'round_label'      => ((int) $row['rounds_completed']) . '/' . $totalRounds,
        'char_count'       => (int) $row['char_count'],
        'message_count'    => (int) $row['message_count'],
        'total_score'      => (int) $row['total_score'],
    ];
}

$me = current_player();
$mine = null;
$myCompleted = [];
if ($me) {
    $myId = (int) $me['id'];
    $myCompleted = db_completed_round_numbers($myId);
    foreach ($board as $row) {
        if ($row['player_id'] === $myId) {
            $mine = [
                'player_id'        => $row['player_id'],
                'name'             => $row['name'],
                'rounds_completed' => $row['rounds_completed'],
                'round_label'      => $row['round_label'],
                'char_count'       => $row['char_count'],
                'message_count'    => $row['message_count'],
                'total_score'      => $row['total_score'],
            ];
            break;
        }
    }
    // Viewer may have progress even if not yet on the board (edge case)
    if ($mine === null && count($myCompleted) > 0) {
        $totals = db_player_totals($myId);
        $mine = [
            'player_id'        => $myId,
            'name'             => $me['name'],
            'rounds_completed' => count($myCompleted),
            'round_label'      => count($myCompleted) . '/' . $totalRounds,
            'char_count'       => $totals['total_chars'],
            'message_count'    => $totals['total_messages'],
            'total_score'      => $totals['total_score'],
        ];
    }
}

json_response([
    'ok'           => true,
    'total_rounds' => $totalRounds,
    'updated_at'   => gmdate('c'),
    'leaderboard'  => $board,
    'me'           => $mine,
    'viewer'       => [
        'logged_in'         => $me !== null,
        'completed_rounds'  => $myCompleted,
        'can_view_transcripts' => count($myCompleted) > 0,
    ],
    'scoring'      => [
        'char_weight'    => (int) cfg('score_char_weight', 1),
        'message_weight' => (int) cfg('score_message_weight', 10),
        'note'           => 'Lowest score wins. Sorted by rounds completed (desc), then score (asc).',
    ],
]);
