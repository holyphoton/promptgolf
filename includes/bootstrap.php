<?php

declare(strict_types=1);

session_start();

$config = require dirname(__DIR__) . '/config.php';

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/rounds.php';
require_once __DIR__ . '/checkers.php';
require_once __DIR__ . '/openai.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

function cfg(string $key, mixed $default = null): mixed
{
    global $config;
    return $config[$key] ?? $default;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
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

function current_player(): ?array
{
    $token = $_SESSION['player_token'] ?? null;
    if (!$token) {
        return null;
    }
    return db_get_player_by_token((string) $token);
}

function require_player(): array
{
    $player = current_player();
    if (!$player) {
        json_response(['ok' => false, 'error' => 'Not registered. Please sign up first.'], 401);
    }
    return $player;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pg_strlen(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function calc_score(int $charCount, int $messageCount): int
{
    return ($charCount * (int) cfg('score_char_weight', 1))
        + ($messageCount * (int) cfg('score_message_weight', 10));
}

function admin_secret_ok(?string $provided): bool
{
    $secret = (string) cfg('admin_secret', '');
    if ($secret === '' || $provided === null || $provided === '') {
        return false;
    }
    return hash_equals($secret, $provided);
}

function admin_grant_round_access(int $round): void
{
    if (!isset($_SESSION['admin_unlocked_rounds']) || !is_array($_SESSION['admin_unlocked_rounds'])) {
        $_SESSION['admin_unlocked_rounds'] = [];
    }
    $_SESSION['admin_unlocked_rounds'][$round] = true;
}

function admin_can_access_round(int $round): bool
{
    return !empty($_SESSION['admin_unlocked_rounds'][$round]);
}

function player_can_access_round(int $playerId, int $round): bool
{
    if (!round_exists($round)) {
        return false;
    }
    if (admin_can_access_round($round)) {
        return true;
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
