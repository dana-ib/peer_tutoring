<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$stmt = database()->prepare(
    "SELECT s.*,sub.name AS subject,r.name AS room_name,r.capacity AS room_capacity,
            (SELECT COUNT(*) FROM reservations rr WHERE rr.slot_id=s.id AND rr.status='reserved') AS booked_count
     FROM availability_slots s
     JOIN subjects sub ON sub.id=s.subject_id
     JOIN rooms r ON r.id=s.room_id
     WHERE s.tutor_user_id=?
     ORDER BY s.slot_date DESC,s.start_time"
);
$stmt->execute([$user['id']]);
jsonResponse(200, ['slots' => $stmt->fetchAll()]);
