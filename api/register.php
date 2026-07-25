<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$body = read_json_body();

$name  = trim((string) ($body['name'] ?? ''));
$email = trim((string) ($body['email'] ?? ''));
$phone = trim((string) ($body['phone'] ?? ''));

if ($name === '' || pg_strlen($name) > 80) {
    json_response(['ok' => false, 'error' => 'Please enter a valid name (max 80 chars).'], 422);
}

if ($email !== '') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || pg_strlen($email) > 160) {
        json_response(['ok' => false, 'error' => 'Please enter a valid email, or leave it blank.'], 422);
    }
}

if ($phone !== '') {
    $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($phoneDigits) < 7 || strlen($phoneDigits) > 20) {
        json_response(['ok' => false, 'error' => 'Please enter a valid phone number, or leave it blank.'], 422);
    }
}

// Resume only when a real email was provided
if ($email !== '') {
    $existing = db_get_player_by_email($email);
    if ($existing) {
        $_SESSION['player_token'] = $existing['token'];
        $_SESSION['player_id'] = (int) $existing['id'];
        json_response([
            'ok'      => true,
            'resumed' => true,
            'player'  => [
                'id'    => (int) $existing['id'],
                'name'  => $existing['name'],
                'email' => $existing['email'],
            ],
            'redirect'=> 'game.php',
        ]);
    }
}

// DB email column is UNIQUE NOT NULL — store a unique placeholder when omitted
$dbEmail = $email !== '' ? $email : ('optional+' . bin2hex(random_bytes(8)) . '@promptgolf.local');
$dbPhone = $phone !== '' ? $phone : '';

try {
    $player = db_create_player($name, $dbEmail, $dbPhone);
} catch (PDOException $e) {
    json_response(['ok' => false, 'error' => 'Could not register player. Try again.'], 500);
}

$_SESSION['player_token'] = $player['token'];
$_SESSION['player_id'] = (int) $player['id'];

json_response([
    'ok'       => true,
    'resumed'  => false,
    'player'   => [
        'id'    => (int) $player['id'],
        'name'  => $player['name'],
        'email' => $email,
    ],
    'redirect' => 'game.php',
]);
