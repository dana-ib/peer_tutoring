<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['student','tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$status = trim((string)($_GET['status'] ?? ''));
$sql = "SELECT r.id,r.status,r.reserved_at,s.id AS slot_id,s.slot_date,s.start_time,s.end_time,
               u.full_name AS tutor_name,sub.name AS subject,rm.name AS room_name
        FROM reservations r
        JOIN availability_slots s ON s.id=r.slot_id
        JOIN users u ON u.id=s.tutor_user_id
        JOIN subjects sub ON sub.id=s.subject_id
        JOIN rooms rm ON rm.id=s.room_id
        WHERE r.student_user_id=?";
$params = [(int)$user['id']];
if (in_array($status,['reserved','cancelled','completed','no_show'],true)) {
    $sql .= ' AND r.status=?';
    $params[] = $status;
}
$sql .= ' ORDER BY s.slot_date DESC,s.start_time DESC';
$stmt = database()->prepare($sql);
$stmt->execute($params);
jsonResponse(200, ['reservations' => $stmt->fetchAll()]);
