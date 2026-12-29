<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/env.php';
require_once __DIR__ . '/response.php';
function verifyTurnstile(string $token, ?string $remoteIp = null): bool {
    $secret = envValue('TURNSTILE_SECRET_KEY');
    if (!$secret) {
        error_log('Turnstile: Secret key is missing.');
        return false;
    }
    if ($token === '') {
        error_log('Turnstile: CAPTCHA token is empty.');
        return false;
    }
    $payload = [
        'secret' => $secret,
        'response' => $token,
    ];
    if ($remoteIp) {
        $payload['remoteip'] = $remoteIp;
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($payload),
            'timeout' => 8,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents(
        'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        false,
        $context
    );
    if ($raw === false) {
        error_log('Turnstile: Siteverify request failed.');
        return false;
    }
    $result = json_decode($raw, true);
    if (!is_array($result)) {
        error_log('Turnstile: Invalid Siteverify response.');
        return false;
    }
    if (($result['success'] ?? false) !== true) {
        error_log('Turnstile verification failed: ' . json_encode([
            'error-codes' => $result['error-codes'] ?? [],
            'hostname' => $result['hostname'] ?? null,
            'action' => $result['action'] ?? null,
        ]));
        return false;
    }
    return true;
}
function sendSmtpEmail(
    string $email,
    string $name,
    string $subject,
    string $message
): bool {
    $host = envValue('SMTP_HOST');
    $username = envValue('SMTP_USERNAME');
    $password = envValue('SMTP_PASSWORD');
    $from = envValue('SMTP_FROM_EMAIL');
    if (!$host || !$username || !$password || !$from) {
        return false;
    }
    $socket = @stream_socket_client(
        "tcp://$host:" . envValue('SMTP_PORT', '587'),
        $errno,
        $error,
        10
    );
    if (!$socket) {
        return false;
    }
    $read = function () use ($socket): string {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    };
    $command = function (string $line) use ($socket): void {
        fwrite($socket, $line . "\r\n");
    };
    $expect = function (array $codes) use ($read): bool {
        $response = $read();
        $code = (int) substr($response, 0, 3);
        return in_array($code, $codes, true);
    };
    $exchange = function (string $line, array $codes) use (
        $command,
        $expect
    ): bool {
        $command($line);
        return $expect($codes);
    };
    if (
        !$expect([220]) ||
        !$exchange('EHLO peer-tutoring', [250]) ||
        !$exchange('STARTTLS', [220])
    ) {
        fclose($socket);
        return false;
    }
    if (
        !stream_socket_enable_crypto(
            $socket,
            true,
            STREAM_CRYPTO_METHOD_TLS_CLIENT
        )
    ) {
        fclose($socket);
        return false;
    }
    if (
        !$exchange('EHLO peer-tutoring', [250]) ||
        !$exchange('AUTH LOGIN', [334]) ||
        !$exchange(base64_encode($username), [334]) ||
        !$exchange(base64_encode($password), [235]) ||
        !$exchange('MAIL FROM:<' . $from . '>', [250]) ||
        !$exchange('RCPT TO:<' . $email . '>', [250, 251]) ||
        !$exchange('DATA', [354])
    ) {
        fclose($socket);
        return false;
    }
    $body = "Subject: $subject\r\n"
        . "From: " . envValue('SMTP_FROM_NAME', 'Peer Study')
        . " <$from>\r\n"
        . "To: $name <$email>\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
        . $message . "\r\n";
    $command($body . "\r\n.");
    $response = $read();
    $command('QUIT');
    fclose($socket);
    return (int) substr($response, 0, 3) === 250;
}
function sendVerificationEmail(
    string $email,
    string $name,
    string $token
): bool {
    $appUrl = trim((string) envValue('APP_URL', ''));
    try {
        $appUrlParts = parse_url($appUrl);
    } catch (Throwable $e) {
        return false;
    }
    if (
        !filter_var($appUrl, FILTER_VALIDATE_URL) ||
        !is_array($appUrlParts) ||
        strtolower((string) ($appUrlParts['scheme'] ?? '')) !== 'https' ||
        empty($appUrlParts['host']) ||
        isset($appUrlParts['query']) ||
        isset($appUrlParts['fragment'])
    ) {
        return false;
    }
    $verifyUrl = rtrim($appUrl, '/')
        . '/auth/verify.php?token='
        . urlencode($token);
    return sendSmtpEmail(
        $email,
        $name,
        'Verify your Peer Study account',
        "Hello $name,\r\n\r\nVerify your account: $verifyUrl"
    );
}
function sendReminderEmail(
    string $email,
    string $name,
    string $role,
    string $date,
    string $startTime
): bool {
    $body = "Hello $name,\r\n\r\n"
        . "You have a tutoring $role scheduled for $date at $startTime.";
    return sendSmtpEmail(
        $email,
        $name,
        'Tutoring session reminder',
        $body
    );
}