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
        "SELECT u.id,u.full_name,u.email,u.is_verified,u.is_active,
                GROUP_CONCAT(ur.role ORDER BY FIELD(ur.role,'student','tutor','admin')) AS roles_csv
         FROM session_tokens s JOIN users u ON u.id=s.user_id
         LEFT JOIN user_roles ur ON ur.user_id=u.id
         WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at > NOW()
         GROUP BY u.id,u.full_name,u.email,u.is_verified,u.is_active
         LIMIT 1"
    );
    $stmt->execute([$tokenHash]);
    $user = $stmt->fetch();
    if (!$user || !(bool)$user['is_active']) jsonResponse(401, ['error' => 'Invalid or expired session']);
    $user['roles'] = $user['roles_csv'] === null ? [] : explode(',', $user['roles_csv']);
    unset($user['roles_csv']);
    if (!in_array('student', $user['roles'], true)) {
        jsonResponse(401, ['error' => 'Invalid or expired session']);
    }
    $user['role'] = userPrimaryRole($user['roles']);
    return $user;
}

function databaseUserRoles(int $userId): array {
    $stmt = database()->prepare(
        "SELECT role FROM user_roles
         WHERE user_id=?
         ORDER BY FIELD(role,'student','tutor','admin')"
    );
    $stmt->execute([$userId]);
    return array_column($stmt->fetchAll(), 'role');
}

function userPrimaryRole(array $roles): string {
    foreach (['admin', 'tutor', 'student'] as $role) {
        if (in_array($role, $roles, true)) return $role;
    }
    return 'student';
}

function hasRole(array $user, string $role): bool {
    return in_array($role, $user['roles'] ?? [], true);
}

function databaseUserHasRole(int $userId, string $role): bool {
    $stmt = database()->prepare(
        'SELECT 1 FROM user_roles WHERE user_id=? AND role=? LIMIT 1'
    );
    $stmt->execute([$userId, $role]);
    return (bool)$stmt->fetchColumn();
}

function requireRole(array|string $roles): array {
    $allowed = is_array($roles) ? $roles : [$roles];
    $user = authenticatedUser();
    if (array_intersect($user['roles'], $allowed) === []) {
        jsonResponse(403, ['error' => 'Insufficient permissions']);
    }
    return $user;
}
