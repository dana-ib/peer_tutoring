<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PUT') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$data = readJson();
$userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT);
$status = (string)($data['approval_status'] ?? '');
$active = $data['is_active'] ?? null;
if (!$userId) jsonResponse(422, ['error' => 'User ID is required']);
$pdo = database();
if (in_array($status,['pending','approved','rejected'],true)) {
    $pdo->prepare('INSERT INTO tutor_profiles(user_id,approval_status) VALUES(?,?)
                   ON DUPLICATE KEY UPDATE approval_status=VALUES(approval_status)')
        ->execute([$userId,$status]);
    if ($status === 'approved') {
        $pdo->prepare("UPDATE users SET role='tutor' WHERE id=?")->execute([$userId]);
    }
}
if ($active !== null) {
    $pdo->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([(bool)$active ? 1 : 0,$userId]);
}
jsonResponse(200, ['message' => 'User permissions updated']);
