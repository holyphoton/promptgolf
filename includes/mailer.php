<?php

declare(strict_types=1);

function smtp_is_configured(): bool
{
    return trim((string) cfg('smtp_host', '')) !== ''
        && filter_var((string) cfg('smtp_from_email', ''), FILTER_VALIDATE_EMAIL) !== false;
}

function smtp_send(
    string $toEmail,
    string $toName,
    string $subject,
    string $textBody
): bool {
    if (!smtp_is_configured() || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $host = trim((string) cfg('smtp_host', ''));
    $port = max(1, (int) cfg('smtp_port', 587));
    $encryption = strtolower(trim((string) cfg('smtp_encryption', 'tls')));
    $username = (string) cfg('smtp_username', '');
    $password = (string) cfg('smtp_password', '');
    $fromEmail = trim((string) cfg('smtp_from_email', ''));
    $fromName = trim((string) cfg('smtp_from_name', 'Prompt Golf'));
    $timeout = max(5, (int) cfg('smtp_timeout', 15));

    if (
        !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)
        || !in_array($encryption, ['tls', 'ssl', 'none'], true)
        || ($username === '') !== ($password === '')
    ) {
        error_log('SMTP configuration is invalid.');
        return false;
    }

    $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'peer_name'        => trim($host, '[]'),
            'SNI_enabled'      => true,
        ],
    ]);

    $errorNumber = 0;
    $errorMessage = '';
    $socket = @stream_socket_client(
        $scheme . '://' . $host . ':' . $port,
        $errorNumber,
        $errorMessage,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!is_resource($socket)) {
        error_log('SMTP connection failed (code ' . $errorNumber . ').');
        return false;
    }

    stream_set_timeout($socket, $timeout);

    try {
        smtp_expect($socket, [220], 'server greeting');

        $ehloHost = parse_url((string) cfg('app_url', ''), PHP_URL_HOST);
        if (!is_string($ehloHost) || !preg_match('/^[A-Za-z0-9.\-]+$/', $ehloHost)) {
            $ehloHost = 'localhost';
        }
        smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO');

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220], 'STARTTLS');
            $cryptoEnabled = @stream_socket_enable_crypto(
                $socket,
                true,
                STREAM_CRYPTO_METHOD_TLS_CLIENT
            );
            if ($cryptoEnabled !== true) {
                throw new RuntimeException('TLS negotiation failed.');
            }
            smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO after TLS');
        }

        if ($username !== '') {
            smtp_command($socket, 'AUTH LOGIN', [334], 'authentication');
            smtp_command($socket, base64_encode($username), [334], 'authentication username');
            smtp_command($socket, base64_encode($password), [235], 'authentication password');
        }

        smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250], 'sender');
        smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251], 'recipient');
        smtp_command($socket, 'DATA', [354], 'message data');

        $message = smtp_build_message(
            $fromEmail,
            $fromName,
            $toEmail,
            $toName,
            $subject,
            $textBody,
            $ehloHost
        );
        fwrite($socket, $message . "\r\n.\r\n");
        smtp_expect($socket, [250], 'message delivery');
        smtp_command($socket, 'QUIT', [221], 'QUIT');
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        error_log('SMTP send failed: ' . $e->getMessage());
        fclose($socket);
        return false;
    }
}

function send_password_reset_email(
    string $toEmail,
    string $playerName,
    string $resetUrl,
    int $ttlSeconds
): bool {
    $minutes = max(1, (int) ceil($ttlSeconds / 60));
    $body = "Hi {$playerName},\n\n"
        . "Use this link to reset your Prompt Golf password:\n\n"
        . $resetUrl . "\n\n"
        . "This link expires in {$minutes} minutes and can only be used once.\n"
        . "If you did not request this, you can ignore this email.\n\n"
        . "— Prompt Golf";

    return smtp_send(
        $toEmail,
        $playerName,
        'Reset your Prompt Golf password',
        $body
    );
}

function smtp_build_message(
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $toName,
    string $subject,
    string $textBody,
    string $messageHost
): string {
    $headers = [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: ' . smtp_mailbox($fromEmail, $fromName),
        'To: ' . smtp_mailbox($toEmail, $toName),
        'Subject: ' . smtp_encode_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $messageHost . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    return implode("\r\n", $headers)
        . "\r\n\r\n"
        . rtrim(chunk_split(base64_encode($textBody), 76, "\r\n"));
}

function smtp_mailbox(string $email, string $name): string
{
    $safeEmail = str_replace(["\r", "\n"], '', $email);
    $safeName = str_replace(["\r", "\n"], '', $name);
    return $safeName === ''
        ? '<' . $safeEmail . '>'
        : smtp_encode_header($safeName) . ' <' . $safeEmail . '>';
}

function smtp_encode_header(string $value): string
{
    $safe = str_replace(["\r", "\n"], '', $value);
    return '=?UTF-8?B?' . base64_encode($safe) . '?=';
}

/**
 * @param resource $socket
 * @param list<int> $expectedCodes
 */
function smtp_command(
    $socket,
    string $command,
    array $expectedCodes,
    string $label
): void {
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException($label . ' write failed.');
    }
    smtp_expect($socket, $expectedCodes, $label);
}

/**
 * @param resource $socket
 * @param list<int> $expectedCodes
 */
function smtp_expect($socket, array $expectedCodes, string $label): string
{
    $response = '';
    $code = 0;

    while (($line = fgets($socket, 4096)) !== false) {
        $response .= $line;
        if (preg_match('/^(\d{3})([ -])/', $line, $match)) {
            $code = (int) $match[1];
            if ($match[2] === ' ') {
                break;
            }
        }
    }

    $meta = stream_get_meta_data($socket);
    if (!empty($meta['timed_out'])) {
        throw new RuntimeException($label . ' timed out.');
    }
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException($label . ' was rejected (SMTP ' . $code . ').');
    }

    return $response;
}
