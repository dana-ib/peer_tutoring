<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'Method not allowed']);
$user = authenticatedUser();
$headers = function_exists('getallheaders') ? getallheaders() : [];
$authorization = $headers['Authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches);
$hash = hash('sha256', $matches[1] ?? '');
database()->prepare('UPDATE session_tokens SET revoked_at=NOW() WHERE token_hash=? AND user_id=?')
    ->execute([$hash, $user['id']]);
jsonResponse(200, ['message' => 'Logged out']);
