<?php
/**
 * Prompt Golf — configuration
 * Prefer secrets in `.env` (loaded automatically). You can also set real env vars
 * or hardcode values below for quick local tests.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/env.php';
load_env(__DIR__ . '/.env');

return [
    'app_env' => strtolower((string) env('APP_ENV', 'production')),

    // ── Azure OpenAI ──────────────────────────────────────────────
    // .env keys: AZURE_OPENAI_ENDPOINT, AZURE_OPENAI_API_KEY,
    //            AZURE_OPENAI_DEPLOYMENT, AZURE_OPENAI_API_VERSION
    //
    // Supported endpoint shapes:
    //   https://YOUR.openai.azure.com
    //   https://YOUR.services.ai.azure.com/openai/v1
    'azure_endpoint'    => env('AZURE_OPENAI_ENDPOINT', 'https://YOUR_RESOURCE.openai.azure.com'),
    'azure_api_key'     => env('AZURE_OPENAI_API_KEY', 'YOUR_AZURE_OPENAI_API_KEY'),
    'azure_deployment'  => env('AZURE_OPENAI_DEPLOYMENT', 'gpt-5.4-mini'),
    'azure_api_version' => env('AZURE_OPENAI_API_VERSION', '2024-12-01-preview'),

    // ── Scoring (lower is better) ─────────────────────────────────
    // total = (chars typed * char_weight) + (messages sent * message_weight)
    'score_char_weight'    => 1,   // default per-character weight
    'score_message_weight' => 10,  // default per-message-sent weight

    // ── Game ──────────────────────────────────────────────────────
    'total_rounds'     => 5,
    'max_message_len'  => 2000,
    'session_lifetime' => 60 * 60 * 12, // 12 hours
    'session_regeneration_interval' => 15 * 60,
    'ai_requests_per_day' => (int) env('AI_REQUESTS_PER_DAY', '100'),
    'ai_min_request_interval_seconds' => (int) env('AI_MIN_REQUEST_INTERVAL_SECONDS', '2'),

    // ── Authentication ────────────────────────────────────────────
    'auth_max_attempts'    => 8,
    'auth_window_seconds'  => 15 * 60,
    'auth_lockout_seconds' => 15 * 60,
    'password_min_length'  => 8,
    'password_max_length'  => 20,
    'password_reset_ttl_seconds' => 60 * 60,
    'password_reset_max_requests' => 3,
    'password_reset_window_seconds' => 60 * 60,

    // ── Email (SMTP) ──────────────────────────────────────────────
    'smtp_host'       => env('SMTP_HOST', ''),
    'smtp_port'       => (int) env('SMTP_PORT', '587'),
    'smtp_encryption' => strtolower((string) env('SMTP_ENCRYPTION', 'tls')),
    'smtp_username'   => env('SMTP_USERNAME', ''),
    'smtp_password'   => env('SMTP_PASSWORD', ''),
    'smtp_from_email' => env('SMTP_FROM_EMAIL', ''),
    'smtp_from_name'  => env('SMTP_FROM_NAME', 'Prompt Golf'),
    'smtp_timeout'    => 15,

    // ── Public integrations ───────────────────────────────────────
    'recaptcha_site_key'   => env('RECAPTCHA_SITE_KEY', ''),
    'recaptcha_secret_key' => env('RECAPTCHA_SECRET_KEY', ''),
    'ga_measurement_id'    => env('GA_MEASUREMENT_ID', ''),
    'support_email'        => env('SUPPORT_EMAIL', env('SMTP_FROM_EMAIL', '')),

    // ── Paths ─────────────────────────────────────────────────────
    // Set APP_URL in production so canonical/share/reset links cannot be
    // influenced by an untrusted Host header. Reset email requires it.
    'app_url' => rtrim((string) env('APP_URL', ''), '/'),
    'db_path' => (string) env('DB_PATH', __DIR__ . '/data/promptgolf.sqlite'),
];
