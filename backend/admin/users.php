<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$role = trim((string)($_GET['role'] ?? ''));
$sql = 'SELECT id,full_name,email,role,is_verified,is_active,created_at FROM users';
$params = [];
if (in_array($role,['student','tutor','admin'],true)) { $sql .= ' WHERE role=?'; $params[] = $role; }
$sql .= ' ORDER BY created_at DESC';
$stmt = database()->prepare($sql);
$stmt->execute($params);
jsonResponse(200, ['users' => $stmt->fetchAll()]);
