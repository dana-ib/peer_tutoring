<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/utils/response.php';
require_once dirname(__DIR__) . '/config/database.php';

function authenticatedUser(): array {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $authorization = $headers['Authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches)) {
        jsonResponse(401, ['error' => 'Authentication required']);
    }
    $tokenHash = hash('sha256', $matches[1]);
    $stmt = database()->prepare(
        'SELECT u.id,u.full_name,u.email,u.role,u.is_verified,u.is_active
         FROM session_tokens s JOIN users u ON u.id=s.user_id
         WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $user = $stmt->fetch();
    if (!$user || !(bool)$user['is_active']) jsonResponse(401, ['error' => 'Invalid or expired session']);
    return $user;
}

function requireRole(array|string $roles): array {
    $allowed = is_array($roles) ? $roles : [$roles];
    $user = authenticatedUser();
    if (!in_array($user['role'], $allowed, true)) {
        jsonResponse(403, ['error' => 'Insufficient permissions']);
    }
    return $user;
}
