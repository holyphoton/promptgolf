<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_post();
$body = read_json_body();

$email = strtolower(trim((string) ($body['email'] ?? '')));
$recaptchaToken = (string) ($body['g-recaptcha-response'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || pg_strlen($email) > 160) {
    json_response(['ok' => false, 'error' => 'Please enter a valid email address.'], 422);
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

$appUrl = rtrim((string) cfg('app_url', ''), '/');
if (!smtp_is_configured() || $appUrl === '') {
    json_response([
        'ok'    => false,
        'error' => 'Password reset email is not configured yet.',
    ], 503);
}

$limit = password_reset_rate_status($email);
if ($limit['blocked']) {
    header('Retry-After: ' . $limit['retry_after']);
    json_response([
        'ok'    => false,
        'error' => 'Too many reset requests. Try again later.',
    ], 429);
}

record_password_reset_request($email);
$lookupStartedAt = microtime(true);
$player = db_get_player_by_email($email);
$pendingMail = null;

if ($player) {
    try {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $ttl = (int) cfg('password_reset_ttl_seconds', 3600);
        $ipHash = hash(
            'sha256',
            'password-reset-ip|' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );
        db_create_password_reset_token(
            (int) $player['id'],
            $tokenHash,
            time() + $ttl,
            $ipHash
        );

        $resetUrl = $appUrl . '/reset-password.php?token=' . rawurlencode($token);
        $pendingMail = [
            'player_id'  => (int) $player['id'],
            'email'      => (string) $player['email'],
            'name'       => (string) $player['name'],
            'reset_url'  => $resetUrl,
            'ttl'        => $ttl,
            'token_hash' => $tokenHash,
        ];
    } catch (Throwable $e) {
        error_log('Password reset request failed: ' . $e->getMessage());
    }
}

// Equalize the small database-path difference, then finish the public response
// before contacting SMTP so provider latency cannot reveal account existence.
$minimumResponseSeconds = 1.0;
$remainingDelay = $minimumResponseSeconds - (microtime(true) - $lookupStartedAt);
if ($remainingDelay > 0) {
    usleep((int) ($remainingDelay * 1_000_000));
}

// Deliberately identical for existing and unknown emails.
$response = json_encode([
    'ok'      => true,
    'message' => 'If that email is registered, a reset link is on its way.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($response)) {
    $response = '{"ok":true}';
}

ignore_user_abort(true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Content-Length: ' . strlen($response));
header('Connection: close');
session_write_close();
echo $response;

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    flush();
}

if ($pendingMail === null) {
    exit;
}

$sent = false;
try {
    $sent = send_password_reset_email(
        $pendingMail['email'],
        $pendingMail['name'],
        $pendingMail['reset_url'],
        $pendingMail['ttl']
    );
} catch (Throwable $e) {
    error_log('Password reset delivery failed: ' . $e->getMessage());
}

if (!$sent) {
    try {
        db_delete_password_reset_token($pendingMail['token_hash']);
    } catch (Throwable $e) {
        error_log('Could not remove an undelivered reset token: ' . $e->getMessage());
    }
    exit;
}

try {
    db_invalidate_older_password_reset_tokens(
        $pendingMail['player_id'],
        $pendingMail['token_hash']
    );
} catch (Throwable $e) {
    // The newly delivered token remains valid; older links may last until TTL.
    error_log('Could not invalidate older reset tokens: ' . $e->getMessage());
}
exit;
