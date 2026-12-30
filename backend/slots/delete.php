<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') jsonResponse(405, ['error' => 'Method not allowed']);
$slotId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$slotId) jsonResponse(422, ['error' => 'Slot ID is required']);
$pdo = database();
$approval = $pdo->prepare("SELECT approval_status FROM tutor_profiles WHERE user_id=?");
$approval->execute([$user['id']]);
$approvalStatus = $approval->fetchColumn();
if (hasRole($user, 'tutor') && !hasRole($user, 'admin') && $approvalStatus !== 'approved') {
    jsonResponse(403, ['error' => 'Tutor approval is required']);
}
$stmt = $pdo->prepare('SELECT tutor_user_id FROM availability_slots WHERE id=?');
$stmt->execute([$slotId]);
$row = $stmt->fetch();
if (!$row) jsonResponse(404, ['error' => 'Slot not found']);
if (hasRole($user, 'tutor') && !hasRole($user, 'admin') &&
    (int)$row['tutor_user_id'] !== (int)$user['id']) jsonResponse(403, ['error' => 'Not your slot']);
$count = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_id=? AND status='reserved'");
$count->execute([$slotId]);
if ((int)$count->fetchColumn() > 0) jsonResponse(409, ['error' => 'Slot with reservations cannot be deleted']);
$pdo->prepare("UPDATE availability_slots SET status='cancelled' WHERE id=?")->execute([$slotId]);
jsonResponse(200, ['message' => 'Study slot cancelled']);
