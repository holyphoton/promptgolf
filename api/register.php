<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$body = read_json_body();

$mode = (string) ($body['mode'] ?? 'signup');
$name = trim((string) ($body['name'] ?? ''));
$email = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');
$recaptchaToken = (string) ($body['g-recaptcha-response'] ?? '');

if (!in_array($mode, ['login', 'signup'], true)) {
    json_response(['ok' => false, 'error' => 'Invalid authentication mode.'], 422);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || pg_strlen($email) > 160) {
    json_response(['ok' => false, 'error' => 'Please enter a valid email address.'], 422);
}

$passwordError = player_password_error($password);
if ($passwordError !== null) {
    json_response(['ok' => false, 'error' => $passwordError], 422);
}

if ($mode === 'login') {
    $limit = auth_limit_status($email);
    if ($limit['blocked']) {
        header('Retry-After: ' . $limit['retry_after']);
        json_response([
            'ok'    => false,
            'error' => 'Too many sign-in attempts. Try again in a few minutes.',
        ], 429);
    }

    $existing = db_get_player_by_email($email);
    $storedHash = $existing ? (string) ($existing['password_hash'] ?? '') : '';
    $hashToCheck = $storedHash !== ''
        ? $storedHash
        : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $passwordOk = verify_player_password($password, $hashToCheck);

    if (!$existing || $storedHash === '' || !$passwordOk) {
        $limit = record_auth_failure($email);
        if ($limit['blocked']) {
            header('Retry-After: ' . $limit['retry_after']);
        }
        json_response([
            'ok'    => false,
            'error' => $limit['blocked']
                ? 'Too many sign-in attempts. Try again in a few minutes.'
                : 'Email or password is incorrect.',
        ], $limit['blocked'] ? 429 : 401);
    }

    if ((int) ($existing['password_reset_required'] ?? 0) === 1) {
        clear_auth_failures($email);
        json_response([
            'ok'    => false,
            'error' => 'For security, legacy accounts must use Forgot password before signing in.',
            'code'  => 'password_reset_required',
        ], 403);
    }

    if (player_password_needs_rehash($storedHash)) {
        db_update_player_password((int) $existing['id'], hash_player_password($password));
    }

    clear_auth_failures($email);
    sign_in_player($existing);
    json_response([
        'ok'     => true,
        'mode'   => 'login',
        'player' => [
            'id'    => (int) $existing['id'],
            'name'  => $existing['name'],
            'email' => $existing['email'],
        ],
        'redirect' => 'game.php',
    ]);
}

if (
    $name === ''
    || pg_strlen($name) > 80
    || preg_match('//u', $name) !== 1
    || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1
) {
    json_response(['ok' => false, 'error' => 'Please enter a valid display name (max 80 chars).'], 422);
}

if (!recaptcha_configuration_valid()) {
    json_response([
        'ok'    => false,
        'error' => 'Account protection is not configured. Please try again later.',
    ], 503);
}

if (!verify_recaptcha($recaptchaToken)) {
    json_response([
        'ok'    => false,
        'error' => 'Please complete the reCAPTCHA challenge.',
        'code'  => 'recaptcha_failed',
    ], 422);
}

if (db_get_player_by_email($email)) {
    json_response([
        'ok'    => false,
        'error' => 'An account with this email already exists. Sign in instead.',
        'code'  => 'email_exists',
    ], 409);
}

try {
    $player = db_create_player($name, $email, hash_player_password($password));
} catch (PDOException $e) {
    if (db_get_player_by_email($email)) {
        json_response([
            'ok'    => false,
            'error' => 'An account with this email already exists. Sign in instead.',
            'code'  => 'email_exists',
        ], 409);
    }
    json_response(['ok' => false, 'error' => 'Could not register player. Try again.'], 500);
}

sign_in_player($player);

json_response([
    'ok'     => true,
    'mode'   => 'signup',
    'player' => [
        'id'    => (int) $player['id'],
        'name'  => $player['name'],
        'email' => $player['email'],
    ],
    'redirect' => 'game.php',
]);
