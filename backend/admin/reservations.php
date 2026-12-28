<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$sql = "SELECT r.id,r.status,r.reserved_at,s.slot_date,s.start_time,s.end_time,
               student.full_name AS student_name,tutor.full_name AS tutor_name,
               sub.name AS subject,rm.name AS room_name
        FROM reservations r
        JOIN availability_slots s ON s.id=r.slot_id
        JOIN users student ON student.id=r.student_user_id
        JOIN users tutor ON tutor.id=s.tutor_user_id
        JOIN subjects sub ON sub.id=s.subject_id
        JOIN rooms rm ON rm.id=s.room_id WHERE 1=1";
$params = [];
if ($date = trim((string)($_GET['date'] ?? ''))) { $sql .= ' AND s.slot_date=?'; $params[] = $date; }
if ($subject = trim((string)($_GET['subject'] ?? ''))) { $sql .= ' AND sub.name LIKE ?'; $params[] = "%$subject%"; }
if ($tutor = trim((string)($_GET['tutor'] ?? ''))) { $sql .= ' AND tutor.full_name LIKE ?'; $params[] = "%$tutor%"; }
if ($student = trim((string)($_GET['student'] ?? ''))) { $sql .= ' AND student.full_name LIKE ?'; $params[] = "%$student%"; }
if ($room = trim((string)($_GET['room'] ?? ''))) { $sql .= ' AND rm.name LIKE ?'; $params[] = "%$room%"; }
$sql .= ' ORDER BY s.slot_date DESC,s.start_time DESC';
$stmt = database()->prepare($sql);
$stmt->execute($params);
jsonResponse(200, ['reservations' => $stmt->fetchAll()]);
