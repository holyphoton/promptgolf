<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');

if ($method === 'GET' && ($action === '' || $action === 'list')) {
    $viewer = current_player();
    $viewerId = $viewer ? (int) $viewer['id'] : null;
    $rows = db_list_ideas($viewerId);

    json_response([
        'ok'    => true,
        'ideas' => array_map('format_idea_row', $rows),
    ]);
}

if ($method === 'POST') {
    require_post();
    $player = require_player();
    $body = read_json_body();
    $action = (string) ($body['action'] ?? $action);

    if ($action === 'submit') {
        $subject = trim((string) ($body['subject'] ?? ''));
        $text = trim((string) ($body['body'] ?? ''));

        if ($subject === '' || pg_strlen($subject) > 120) {
            json_response(['ok' => false, 'error' => 'Subject is required (max 120 chars).'], 422);
        }
        if ($text === '' || pg_strlen($text) > 4000) {
            json_response(['ok' => false, 'error' => 'Idea text is required (max 4000 chars).'], 422);
        }

        $idea = db_create_idea(
            (int) $player['id'],
            (string) $player['name'],
            $subject,
            $text
        );

        json_response([
            'ok'   => true,
            'idea' => format_idea_row($idea),
        ]);
    }

    if ($action === 'upvote') {
        $ideaId = (int) ($body['idea_id'] ?? 0);
        if ($ideaId <= 0 || !db_idea_exists($ideaId)) {
            json_response(['ok' => false, 'error' => 'Idea not found.'], 404);
        }

        $result = db_toggle_idea_upvote($ideaId, (int) $player['id']);
        json_response([
            'ok'            => true,
            'upvotes'       => $result['upvotes'],
            'upvoted_by_me' => $result['upvoted_by_me'],
        ]);
    }

    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);

function format_idea_row(?array $row): array
{
    if (!$row) {
        return [];
    }
    return [
        'id'            => (int) $row['id'],
        'player_id'     => (int) $row['player_id'],
        'player_name'   => (string) $row['player_name'],
        'subject'       => (string) $row['subject'],
        'body'          => (string) $row['body'],
        'upvotes'       => (int) $row['upvotes'],
        'upvoted_by_me' => (int) ($row['upvoted_by_me'] ?? 0) === 1,
        'created_at'    => format_completed_at($row['created_at'] ?? null),
    ];
}
