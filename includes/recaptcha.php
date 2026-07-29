<?php

declare(strict_types=1);

function recaptcha_enabled(): bool
{
    return !recaptcha_bypassed()
        && trim((string) cfg('recaptcha_site_key', '')) !== ''
        && trim((string) cfg('recaptcha_secret_key', '')) !== '';
}

function recaptcha_bypassed(): bool
{
    return in_array(
        strtolower(trim((string) cfg('app_env', 'production'))),
        ['local', 'development', 'testing'],
        true
    );
}

function recaptcha_site_key(): string
{
    return recaptcha_enabled() ? trim((string) cfg('recaptcha_site_key', '')) : '';
}

function recaptcha_configuration_valid(): bool
{
    if (recaptcha_bypassed()) {
        return true;
    }
    if (recaptcha_enabled()) {
        return true;
    }

    $siteKey = trim((string) cfg('recaptcha_site_key', ''));
    $secret = trim((string) cfg('recaptcha_secret_key', ''));
    return $siteKey !== '' && $secret !== '';
}

function verify_recaptcha(string $responseToken): bool
{
    if (recaptcha_bypassed()) {
        return true;
    }

    $siteKey = trim((string) cfg('recaptcha_site_key', ''));
    $secret = trim((string) cfg('recaptcha_secret_key', ''));

    // Production fails closed when either key is missing.
    if ($siteKey === '' || $secret === '' || $responseToken === '') {
        error_log('reCAPTCHA is partially configured or the response token is missing.');
        return false;
    }

    $fields = http_build_query([
        'secret'   => $secret,
        'response' => $responseToken,
        'remoteip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ], '', '&', PHP_QUERY_RFC3986);

    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://www.google.com/recaptcha/api/siteverify');
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => $fields,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $result = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($result) && $status >= 200 && $status < 300) {
            $body = $result;
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content'       => $fields,
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
        ]);
        $result = @file_get_contents(
            'https://www.google.com/recaptcha/api/siteverify',
            false,
            $context
        );
        if (is_string($result)) {
            $body = $result;
        }
    }

    if ($body === null) {
        error_log('reCAPTCHA verification request failed.');
        return false;
    }

    $decoded = json_decode($body, true);
    return is_array($decoded) && ($decoded['success'] ?? false) === true;
}
