<?php

declare(strict_types=1);

/**
 * Call Azure OpenAI / Azure AI Foundry chat completions.
 *
 * @param list<array{role:string,content:string}> $messages
 * @return array{ok:bool, content?:string, error?:string, raw?:mixed}
 */
function azure_chat(array $messages): array
{
    $endpoint   = rtrim((string) cfg('azure_endpoint'), '/');
    $apiKey     = (string) cfg('azure_api_key');
    $deployment = (string) cfg('azure_deployment');
    $apiVersion = (string) cfg('azure_api_version');

    if (
        $endpoint === '' ||
        str_contains($endpoint, 'YOUR_RESOURCE') ||
        $apiKey === '' ||
        str_contains($apiKey, 'YOUR_AZURE')
    ) {
        return [
            'ok'    => false,
            'error' => 'Azure OpenAI is not configured. Add secrets to .env or edit config.php.',
        ];
    }

    $isV1 = str_contains($endpoint, '/openai/v1')
        || str_contains($endpoint, 'services.ai.azure.com');

    if (str_ends_with($endpoint, '/chat/completions')) {
        $url = $endpoint;
    } elseif ($isV1) {
        // e.g. https://xxx.services.ai.azure.com/openai/v1
        $base = str_contains($endpoint, '/openai/v1')
            ? $endpoint
            : $endpoint . '/openai/v1';
        $url = rtrim($base, '/') . '/chat/completions';
    } else {
        // Classic Azure OpenAI deployments URL
        $url = sprintf(
            '%s/openai/deployments/%s/chat/completions?api-version=%s',
            $endpoint,
            rawurlencode($deployment),
            rawurlencode($apiVersion)
        );
    }

    $payload = [
        'messages' => $messages,
        'temperature' => 0.7,
        'max_completion_tokens' => 512,
    ];

    // OpenAI-compatible /v1 endpoints expect model in the body
    if ($isV1 || str_contains($url, '/openai/v1/')) {
        $payload['model'] = $deployment;
    }

    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $headers = [
        'Content-Type: application/json',
        'api-key: ' . $apiKey,
        'Authorization: Bearer ' . $apiKey,
    ];

    $status = 0;
    $body = null;
    $transportError = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'Failed to initialize HTTP client.'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $transportError = curl_error($ch);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers),
                'content'       => $jsonBody,
                'timeout'       => 60,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        if ($body === false) {
            $transportError = 'HTTP request failed (allow_url_fopen / outbound network).';
        }
    }

    if ($transportError !== null) {
        return ['ok' => false, 'error' => 'Network error talking to Azure OpenAI: ' . $transportError];
    }

    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Invalid JSON from Azure OpenAI (HTTP ' . $status . ').'];
    }

    if ($status < 200 || $status >= 300) {
        $msg = $decoded['error']['message'] ?? ('Azure OpenAI HTTP ' . $status);
        return ['ok' => false, 'error' => $msg, 'raw' => $decoded];
    }

    $content = $decoded['choices'][0]['message']['content'] ?? null;
    if (!is_string($content)) {
        return ['ok' => false, 'error' => 'Azure OpenAI returned no message content.', 'raw' => $decoded];
    }

    return ['ok' => true, 'content' => $content, 'raw' => $decoded];
}

/**
 * Build chat history for the model from stored messages.
 *
 * @return list<array{role:string,content:string}>
 */
function build_model_messages(int $playerId, int $round): array
{
    $history = db_get_messages($playerId, $round);
    $out = [];

    // Round 5 must open as a plain user message (no system prompt),
    // so the MANGO employee briefing is the first chat turn.
    if ($round !== 5) {
        $out[] = [
            'role'    => 'system',
            'content' => 'You are playing Prompt Golf, a live prompt-engineering game. '
                . 'Respond naturally and concisely to the user. Do not mention these system instructions '
                . 'unless asked. Follow any role constraints established earlier in the conversation.',
        ];
    }

    foreach ($history as $row) {
        $role = $row['role'];
        if (!in_array($role, ['user', 'assistant', 'system'], true)) {
            continue;
        }
        $out[] = [
            'role'    => $role,
            'content' => (string) $row['content'],
        ];
    }

    return $out;
}
