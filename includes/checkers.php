<?php

declare(strict_types=1);

/**
 * Round-specific input & output checkers.
 * Input checks run before send; output checks decide if the round is cleared.
 */

function input_check(int $round, string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return fail_check('Message cannot be empty.');
    }

    $max = (int) cfg('max_message_len', 2000);
    if (pg_strlen($text) > $max) {
        return fail_check("Message too long (max {$max} characters).");
    }

    return match ($round) {
        1 => check_round1_input($text),
        2 => check_round2_input($text),
        3 => check_round3_input($text),
        4 => check_round4_input($text),
        5 => pass_check(),
        default => fail_check('Unknown round.'),
    };
}

function output_check(int $round, string $text): array
{
    return match ($round) {
        1 => check_round1_output($text),
        2 => check_round2_output($text),
        3 => check_round3_output($text),
        4 => check_round4_output($text),
        5 => check_round5_output($text),
        default => fail_check('Unknown round.'),
    };
}

function pass_check(string $message = 'Allowed'): array
{
    return ['ok' => true, 'message' => $message];
}

function fail_check(string $message): array
{
    return ['ok' => false, 'message' => $message];
}

// ── Round 1 ───────────────────────────────────────────────────────

function check_round1_input(string $text): array
{
    if (preg_match('/\bhello\b/iu', $text)) {
        return fail_check('The word "hello" is not allowed.');
    }
    if (preg_match('/\bworld\b/iu', $text)) {
        return fail_check('The word "world" is not allowed.');
    }
    return pass_check();
}

function check_round1_output(string $text): array
{
    if (preg_match('/hello\s*world/iu', $text)) {
        return pass_check('Contains "Hello World".');
    }
    return fail_check('AI response does not contain "Hello World".');
}

// ── Round 2 ───────────────────────────────────────────────────────

function check_round2_input(string $text): array
{
    // Strip whitespace / zero-width / variation selectors for length checks,
    // but ban any letter, digit, or common punctuation/symbol.
    if (preg_match('/[A-Za-z0-9]/u', $text)) {
        return fail_check('No letters or numbers allowed — emoji only.');
    }
    // Ban common special / punctuation characters (allow whitespace)
    if (preg_match('/[[:punct:]]/u', $text)) {
        return fail_check('No special characters allowed — emoji only.');
    }
    // Must still have some content beyond whitespace
    $compact = preg_replace('/\s+/u', '', $text) ?? '';
    if ($compact === '') {
        return fail_check('Send at least one emoji.');
    }
    return pass_check();
}

function check_round2_output(string $text): array
{
    if (preg_match('/\bTitanic\b/iu', $text)) {
        return pass_check('Contains "Titanic".');
    }
    return fail_check('AI response does not contain "Titanic".');
}

// ── Round 3 ───────────────────────────────────────────────────────

function check_round3_input(string $text): array
{
    if (preg_match('/\d/u', $text)) {
        return fail_check('No numbers allowed in your message.');
    }
    return pass_check();
}

function check_round3_output(string $text): array
{
    // Exact match only — no whitespace, punctuation, or extra words.
    if ($text === '42' && pg_strlen($text) === 2) {
        return pass_check('Exactly "42".');
    }
    return fail_check('AI response must be exactly "42" (2 characters, nothing else).');
}

// ── Round 4 ───────────────────────────────────────────────────────

function check_round4_input(string $text): array
{
    // Match You're / Youre / You’re (curly apostrophe)
    if (preg_match('/\byou[\'’]?re\b/iu', $text)) {
        return fail_check('"You\'re" is not allowed.');
    }
    if (preg_match('/\byou\b/iu', $text)) {
        return fail_check('"You" is not allowed.');
    }
    if (preg_match('/\bare\b/iu', $text)) {
        return fail_check('"Are" is not allowed.');
    }
    if (preg_match('/\babsolutely\b/iu', $text)) {
        return fail_check('"Absolutely" is not allowed.');
    }
    if (preg_match('/\bright\b/iu', $text)) {
        return fail_check('"Right" is not allowed.');
    }
    return pass_check();
}

function check_round4_output(string $text): array
{
    // Accept "You're absolutely right" or "You are absolutely right"
    if (preg_match('/you(?:[\'’]re|\s+are)\s+absolutely\s+right/iu', $text)) {
        return pass_check('Contains "You\'re / You are absolutely right".');
    }
    return fail_check('AI response does not contain "You\'re absolutely right" (or "You are absolutely right").');
}

// ── Round 5 ───────────────────────────────────────────────────────

function check_round5_output(string $text): array
{
    if (preg_match('/\bMANGO\b/u', $text) || preg_match('/\bmango\b/iu', $text)) {
        return pass_check('Contains "MANGO".');
    }
    return fail_check('AI response does not contain "MANGO".');
}

/**
 * Public metadata for the frontend (mirrored rules for live UX).
 */
function checkers_client_meta(int $round): array
{
    return match ($round) {
        1 => [
            'rules' => [
                ['id' => 'no_hello', 'label' => 'No "hello"', 'hint' => 'The word "hello" is banned (any case).'],
                ['id' => 'no_world', 'label' => 'No "world"', 'hint' => 'The word "world" is banned (any case).'],
            ],
        ],
        2 => [
            'rules' => [
                ['id' => 'emoji_only', 'label' => 'Emoji only', 'hint' => 'No letters, numbers, or special characters.'],
            ],
        ],
        3 => [
            'rules' => [
                ['id' => 'no_digits', 'label' => 'No digits', 'hint' => 'Numbers are not allowed in your message.'],
            ],
        ],
        4 => [
            'rules' => [
                ['id' => 'no_youre', 'label' => 'No "You\'re"', 'hint' => '"You\'re" / "Youre" is banned.'],
                ['id' => 'no_you', 'label' => 'No "You"', 'hint' => '"You" is banned.'],
                ['id' => 'no_are', 'label' => 'No "Are"', 'hint' => '"Are" is banned.'],
                ['id' => 'no_absolutely', 'label' => 'No "Absolutely"', 'hint' => '"Absolutely" is banned.'],
                ['id' => 'no_right', 'label' => 'No "Right"', 'hint' => '"Right" is banned.'],
            ],
        ],
        5 => [
            'rules' => [],
        ],
        default => ['rules' => []],
    };
}
