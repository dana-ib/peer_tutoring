<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$rows = database()->query(
    "SELECT u.id,u.full_name,
            COUNT(r.id) AS completed_sessions
     FROM users u
     JOIN availability_slots s ON s.tutor_user_id=u.id
     JOIN reservations r ON r.slot_id=s.id
     JOIN user_roles ur ON ur.user_id=u.id AND ur.role='tutor'
     WHERE r.status='completed'
     GROUP BY u.id,u.full_name
     HAVING completed_sessions > 0
     ORDER BY completed_sessions DESC,u.full_name LIMIT 10"
)->fetchAll();
jsonResponse(200, ['top_helpers' => $rows]);
