<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$stmt = database()->prepare(
    "SELECT r.id,r.status,u.full_name AS student_name,u.email AS student_email,
            s.slot_date,s.start_time,s.end_time,sub.name AS subject,rm.name AS room_name
     FROM reservations r
     JOIN availability_slots s ON s.id=r.slot_id
     JOIN users u ON u.id=r.student_user_id
     JOIN subjects sub ON sub.id=s.subject_id
     JOIN rooms rm ON rm.id=s.room_id
     WHERE s.tutor_user_id=?
     ORDER BY s.slot_date DESC,s.start_time"
);
$stmt->execute([$user['id']]);
jsonResponse(200, ['bookings' => $stmt->fetchAll()]);
