<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$body = read_json_body();

$token = strtolower(trim((string) ($body['token'] ?? '')));
$password = (string) ($body['password'] ?? '');
$confirmPassword = (string) ($body['confirm_password'] ?? '');

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    json_response(['ok' => false, 'error' => 'This reset link is invalid or expired.'], 422);
}

$passwordError = player_password_error($password);
if ($passwordError !== null) {
    json_response(['ok' => false, 'error' => $passwordError], 422);
}
if (!hash_equals($password, $confirmPassword)) {
    json_response(['ok' => false, 'error' => 'Passwords do not match.'], 422);
}

$playerId = db_reset_password_with_token(
    hash('sha256', $token),
    hash_player_password($password)
);
if ($playerId === null) {
    json_response(['ok' => false, 'error' => 'This reset link is invalid or expired.'], 422);
}

unset(
    $_SESSION['player_token'],
    $_SESSION['player_id'],
    $_SESSION['session_regenerated_at']
);
session_regenerate_id(true);
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

json_response([
    'ok'       => true,
    'redirect' => 'index.php?password_reset=1',
]);
