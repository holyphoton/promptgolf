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

    // Hidden admin retry: game.php?round=N&admin_retry=SECRET
    'admin_secret'     => env('ADMIN_SECRET', ''),

    // ── Paths ─────────────────────────────────────────────────────
    'db_path' => __DIR__ . '/data/promptgolf.sqlite',
];
