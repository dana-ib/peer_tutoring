<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$admin = requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PUT') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$data = readJson();
$userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT);
$status = (string)($data['approval_status'] ?? '');
$active = $data['is_active'] ?? null;
if (!$userId) jsonResponse(422, ['error' => 'User ID is required']);
$pdo = database();
if (!in_array($status, ['', 'pending', 'approved', 'rejected'], true) ||
    ($active !== null && !is_bool($active) && !in_array($active, [0, 1, '0', '1'], true))) {
    jsonResponse(422, ['error' => 'Invalid permission update']);
}
if ($status === 'approved' && (int)$admin['id'] === (int)$userId) {
    jsonResponse(403, ['error' => 'Admins cannot approve their own tutor request']);
}
$pdo->beginTransaction();
try {
    $target = $pdo->prepare('SELECT id,role FROM users WHERE id=? FOR UPDATE');
    $target->execute([$userId]);
    $targetUser = $target->fetch();
    if (!$targetUser) {
        $pdo->rollBack();
        jsonResponse(404, ['error' => 'User not found']);
    }

    if ($status !== '') {
        $pdo->prepare('INSERT INTO tutor_profiles(user_id,approval_status) VALUES(?,?)
                       ON DUPLICATE KEY UPDATE approval_status=VALUES(approval_status)')
            ->execute([$userId, $status]);
        if ($status === 'approved') {
            $pdo->prepare(
                "INSERT IGNORE INTO user_roles(user_id,role) VALUES(?,'tutor')"
            )->execute([$userId]);
            if ($targetUser['role'] !== 'admin') {
                $pdo->prepare("UPDATE users SET role='tutor' WHERE id=?")->execute([$userId]);
            }
        } else {
            $pdo->prepare(
                "DELETE FROM user_roles WHERE user_id=? AND role='tutor'"
            )->execute([$userId]);
            if ($targetUser['role'] === 'tutor') {
                $pdo->prepare("UPDATE users SET role='student' WHERE id=?")->execute([$userId]);
            }
        }
    }
    if ($active !== null) {
        $pdo->prepare('UPDATE users SET is_active=? WHERE id=?')
            ->execute([(bool)$active ? 1 : 0, $userId]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'User permissions could not be updated']);
}
$roles = databaseUserRoles((int)$userId);
jsonResponse(200, [
    'message' => 'User permissions updated',
    'roles' => $roles,
    'role' => userPrimaryRole($roles),
]);
