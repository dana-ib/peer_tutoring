<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$role = trim((string)($_GET['role'] ?? ''));
$sql = "SELECT u.id,u.full_name,u.email,u.is_verified,u.is_active,u.created_at,
               GROUP_CONCAT(ur.role ORDER BY FIELD(ur.role,'student','tutor','admin')) AS roles_csv
        FROM users u
        LEFT JOIN user_roles ur ON ur.user_id=u.id";
$params = [];
if (in_array($role,['student','tutor','admin'],true)) {
    $sql .= ' WHERE EXISTS (SELECT 1 FROM user_roles filter_role WHERE filter_role.user_id=u.id AND filter_role.role=?)';
    $params[] = $role;
}
$sql .= ' GROUP BY u.id,u.full_name,u.email,u.is_verified,u.is_active,u.created_at ORDER BY u.created_at DESC';
$stmt = database()->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
foreach ($users as &$user) {
    $user['roles'] = $user['roles_csv'] === null ? [] : explode(',', $user['roles_csv']);
    unset($user['roles_csv']);
    $user['role'] = userPrimaryRole($user['roles']);
}
unset($user);
jsonResponse(200, ['users' => $users]);
