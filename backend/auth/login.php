<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/utils/response.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/utils/security.php';
require_once dirname(__DIR__) . '/middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'Method not allowed']);
$data = readJson();
$email = strtolower(requireText($data, 'email', 190));
$password = (string)($data['password'] ?? '');
$captcha = (string)($data['captcha_token'] ?? '');
if ($password === '') jsonResponse(422, ['error' => 'Password is required']);
if (!$captcha || !verifyTurnstile($captcha, $_SERVER['REMOTE_ADDR'] ?? null)) {
    jsonResponse(422, ['error' => 'CAPTCHA verification failed']);
}
$stmt = database()->prepare('SELECT id,full_name,email,password_hash,role,is_verified,is_active FROM users WHERE email=?');
$stmt->execute([$email]);
$user = $stmt->fetch();
if (!$user || !password_verify($password, $user['password_hash'])) {
    jsonResponse(401, ['error' => 'Invalid email or password']);
}
if (!(bool)$user['is_verified']) jsonResponse(403, ['error' => 'Email address has not been verified']);
if (!(bool)$user['is_active']) jsonResponse(403, ['error' => 'Account is inactive']);

$user['roles'] = databaseUserRoles((int)$user['id']);
if (!in_array('student', $user['roles'], true)) {
    jsonResponse(403, ['error' => 'Account has no assigned application role']);
}
$user['role'] = userPrimaryRole($user['roles']);
$rawToken = bin2hex(random_bytes(32));
database()->prepare('INSERT INTO session_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))')
    ->execute([$user['id'], hash('sha256', $rawToken)]);
unset($user['password_hash']);
jsonResponse(200, ['token' => $rawToken, 'user' => $user]);
