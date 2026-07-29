<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$player = require_player();
$body = read_json_body();

if (!hash_equals('restart', (string) ($body['confirm'] ?? ''))) {
    json_response(['ok' => false, 'error' => 'Restart confirmation is required.'], 422);
}

db_reset_game((int) $player['id']);

json_response([
    'ok'       => true,
    'redirect' => 'game.php?round=1',
]);
