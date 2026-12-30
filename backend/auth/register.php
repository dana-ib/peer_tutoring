<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/utils/response.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/utils/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'Method not allowed']);
$data = readJson();
$name = requireText($data, 'full_name', 120);
$email = strtolower(requireText($data, 'email', 190));
$password = (string)($data['password'] ?? '');
$captcha = (string)($data['captcha_token'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) jsonResponse(422, ['error' => 'A valid email address is required']);
if (strlen($password) < 8) jsonResponse(422, ['error' => 'Password must be at least 8 characters']);
if (!$captcha || !verifyTurnstile($captcha, $_SERVER['REMOTE_ADDR'] ?? null)) {
    jsonResponse(422, ['error' => 'CAPTCHA verification failed']);
}

$pdo = database();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email=?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) jsonResponse(409, ['error' => 'An account with this email already exists']);

    $stmt = $pdo->prepare('INSERT INTO users(full_name,email,password_hash,role,is_verified) VALUES(?,?,?,\'student\',0)');
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO user_roles(user_id,role) VALUES(?,'student')"
    )->execute([$userId]);
    $rawToken = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare('INSERT INTO email_verification_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))');
    $stmt->execute([$userId, hash('sha256', $rawToken)]);
    $pdo->commit();
} catch (Throwable $e) {
    error_log('Registration DB error: ' . $e->getMessage());
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Registration could not be completed']);
}
try {
    $emailSent = sendVerificationEmail($email, $name, $rawToken);
} catch (Throwable $e) {
    error_log('Verification email delivery failed.');
    $emailSent = false;
}
jsonResponse(201, [
    'message' => $emailSent
        ? 'Registration successful. Check your email to verify the account.'
        : 'Registration was created, but the verification email could not be sent.',
    'email_sent' => $emailSent,
]);
