<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
authenticatedUser();
$subject = trim((string)($_GET['subject'] ?? ''));
$date = trim((string)($_GET['date'] ?? ''));
$time = trim((string)($_GET['time'] ?? ''));
if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    jsonResponse(422, ['error' => 'Date must use YYYY-MM-DD format']);
}
if ($time !== '' && !preg_match('/^\d{2}:\d{2}$/', $time)) {
    jsonResponse(422, ['error' => 'Preferred time must use HH:MM format']);
}
$sql = "SELECT s.id,u.full_name AS tutor_name,sub.name AS subject,s.slot_date,
               s.start_time,s.end_time,r.name AS room_name,r.capacity AS room_capacity,
               GREATEST(r.capacity - (SELECT COUNT(*) FROM reservations rr
                  WHERE rr.slot_id=s.id AND rr.status='reserved'),0) AS remaining_capacity
        FROM availability_slots s
        JOIN users u ON u.id=s.tutor_user_id
        JOIN subjects sub ON sub.id=s.subject_id
        JOIN rooms r ON r.id=s.room_id
        WHERE s.status='active' AND r.is_active=1
          AND TIMESTAMP(s.slot_date,s.start_time) > NOW()";
$params = [];
if ($subject !== '') { $sql .= ' AND sub.name LIKE ?'; $params[] = "%$subject%"; }
if ($date !== '') { $sql .= ' AND s.slot_date=?'; $params[] = $date; }
if ($time !== '') { $sql .= ' AND s.start_time >= ?'; $params[] = $time; }
$sql .= ' HAVING remaining_capacity > 0 ORDER BY s.slot_date,s.start_time';
$stmt = database()->prepare($sql);
$stmt->execute($params);
jsonResponse(200, ['slots' => $stmt->fetchAll()]);
