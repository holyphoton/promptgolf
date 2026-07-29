<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/config.php';

$sessionLifetime = max(900, (int) ($config['session_lifetime'] ?? 43200));
$configuredUrl = (string) ($config['app_url'] ?? '');
$requestIsHttps = str_starts_with($configuredUrl, 'https://')
    || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
    || ((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
session_name('prompt_golf_session');
session_set_cookie_params([
    'lifetime' => $sessionLifetime,
    'path'     => '/',
    'secure'   => $requestIsHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$now = time();
if (
    isset($_SESSION['last_activity'])
    && $now - (int) $_SESSION['last_activity'] > $sessionLifetime
) {
    $_SESSION = [];
    session_destroy();
    session_start();
    session_regenerate_id(true);
}
$_SESSION['last_activity'] = $now;

$regenerationInterval = max(
    300,
    (int) ($config['session_regeneration_interval'] ?? 900)
);
if (
    isset($_SESSION['player_id'])
    && (
        !isset($_SESSION['session_regenerated_at'])
        || $now - (int) $_SESSION['session_regenerated_at'] >= $regenerationInterval
    )
) {
    session_regenerate_id(true);
    $_SESSION['session_regenerated_at'] = $now;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/rounds.php';
require_once __DIR__ . '/checkers.php';
require_once __DIR__ . '/openai.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/recaptcha.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-XSS-Protection: 0');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store, private');
header(
    "Content-Security-Policy: default-src 'self'; "
    . "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; "
    . "script-src 'self' https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/ "
    . "https://www.googletagmanager.com; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
    . "font-src 'self' https://fonts.gstatic.com data:; "
    . "img-src 'self' data: https://www.google-analytics.com https://*.google-analytics.com; "
    . "connect-src 'self' https://www.google.com/recaptcha/ "
    . "https://www.google-analytics.com https://*.google-analytics.com; "
    . "frame-src https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/"
);
if ($requestIsHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

function cfg(string $key, mixed $default = null): mixed
{
    global $config;
    return $config[$key] ?? $default;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
    require_valid_csrf();
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return $_POST ?: [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function csrf_token(): string
{
    if (
        !isset($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || strlen($_SESSION['csrf_token']) !== 64
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_valid_csrf(): void
{
    $provided = (string) (
        $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? $_POST['csrf_token']
        ?? ''
    );
    if ($provided === '' || !hash_equals(csrf_token(), $provided)) {
        json_response([
            'ok'    => false,
            'error' => 'Your session expired. Refresh the page and try again.',
        ], 419);
    }
}

function current_player(): ?array
{
    $token = $_SESSION['player_token'] ?? null;
    $playerId = (int) ($_SESSION['player_id'] ?? 0);
    if (!is_string($token) || $token === '' || $playerId <= 0) {
        return null;
    }

    $player = db_get_player_by_id($playerId);
    if (!$player || !hash_equals((string) $player['token'], $token)) {
        unset($_SESSION['player_token'], $_SESSION['player_id']);
        return null;
    }
    return $player;
}

function require_player(): array
{
    $player = current_player();
    if (!$player) {
        json_response(['ok' => false, 'error' => 'Please sign in first.'], 401);
    }
    return $player;
}

function sign_in_player(array $player): void
{
    session_regenerate_id(true);
    $_SESSION['player_token'] = (string) $player['token'];
    $_SESSION['player_id'] = (int) $player['id'];
    $_SESSION['last_activity'] = time();
    $_SESSION['session_regenerated_at'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function auth_rate_key(string $email): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    return hash('sha256', 'auth|' . $ip . '|' . strtolower(trim($email)));
}

/** @return array{blocked:bool,retry_after:int} */
function auth_limit_status(string $email): array
{
    return db_auth_limit_status(
        auth_rate_key($email),
        (int) cfg('auth_window_seconds', 900)
    );
}

/** @return array{blocked:bool,retry_after:int} */
function record_auth_failure(string $email): array
{
    return db_record_auth_failure(
        auth_rate_key($email),
        (int) cfg('auth_max_attempts', 8),
        (int) cfg('auth_window_seconds', 900),
        (int) cfg('auth_lockout_seconds', 900)
    );
}

function clear_auth_failures(string $email): void
{
    db_clear_auth_failures(auth_rate_key($email));
}

function password_reset_rate_key(string $email): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    return hash('sha256', 'password-reset|' . $ip . '|' . strtolower(trim($email)));
}

/** @return array{blocked:bool,retry_after:int} */
function password_reset_rate_status(string $email): array
{
    return db_auth_limit_status(
        password_reset_rate_key($email),
        (int) cfg('password_reset_window_seconds', 3600)
    );
}

/** @return array{blocked:bool,retry_after:int} */
function record_password_reset_request(string $email): array
{
    $window = (int) cfg('password_reset_window_seconds', 3600);
    return db_record_auth_failure(
        password_reset_rate_key($email),
        (int) cfg('password_reset_max_requests', 3),
        $window,
        $window
    );
}

function hash_player_password(string $password): string
{
    $material = hash('sha256', "prompt-golf-password\0" . $password);
    return '$pg-sha256$' . password_hash($material, PASSWORD_DEFAULT);
}

function verify_player_password(string $password, string $storedHash): bool
{
    if (str_starts_with($storedHash, '$pg-sha256$')) {
        $material = hash('sha256', "prompt-golf-password\0" . $password);
        return password_verify($material, substr($storedHash, 11));
    }
    return password_verify($password, $storedHash);
}

function player_password_needs_rehash(string $storedHash): bool
{
    if (!str_starts_with($storedHash, '$pg-sha256$')) {
        return true;
    }
    return password_needs_rehash(substr($storedHash, 11), PASSWORD_DEFAULT);
}

function player_password_error(string $password): ?string
{
    $min = (int) cfg('password_min_length', 8);
    $max = (int) cfg('password_max_length', 20);
    $length = pg_strlen($password);

    if (
        preg_match('//u', $password) !== 1
        ||
        $length < $min
        || $length > $max
        || str_contains($password, "\0")
    ) {
        return 'Password must be ' . $min . '–' . $max . ' characters.';
    }
    return null;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pg_strlen(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $matched = preg_match_all('/./us', $value, $characters);
    return $matched === false ? strlen($value) : $matched;
}

function calc_score(int $charCount, int $messageCount): int
{
    return ($charCount * (int) cfg('score_char_weight', 1))
        + ($messageCount * (int) cfg('score_message_weight', 10));
}

function player_can_access_round(int $playerId, int $round): bool
{
    if (!round_exists($round)) {
        return false;
    }
    return $round <= db_highest_unlocked_round($playerId);
}

/** Format: 25th Jul '26 18:00 */
function format_completed_at(?string $sqliteDatetime): ?string
{
    if ($sqliteDatetime === null || trim($sqliteDatetime) === '') {
        return null;
    }

    try {
        $dt = new DateTimeImmutable($sqliteDatetime);
    } catch (Exception) {
        return null;
    }

    $day = (int) $dt->format('j');
    $suffix = match (true) {
        $day % 100 >= 11 && $day % 100 <= 13 => 'th',
        $day % 10 === 1 => 'st',
        $day % 10 === 2 => 'nd',
        $day % 10 === 3 => 'rd',
        default => 'th',
    };

    return sprintf(
        "%d%s %s '%s %s",
        $day,
        $suffix,
        $dt->format('M'),
        $dt->format('y'),
        $dt->format('H:i')
    );
}

db_init();
