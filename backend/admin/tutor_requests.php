<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);

$stmt = database()->query(
    "SELECT u.id,u.full_name,u.email,u.is_verified,u.is_active,
            tp.bio,tp.approval_status,
            GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS subjects
     FROM tutor_profiles tp
     JOIN users u ON u.id=tp.user_id
     LEFT JOIN tutor_subjects ts ON ts.tutor_user_id=tp.user_id
     LEFT JOIN subjects s ON s.id=ts.subject_id
     GROUP BY u.id,u.full_name,u.email,u.is_verified,u.is_active,tp.bio,tp.approval_status
     ORDER BY CASE tp.approval_status
                WHEN 'pending' THEN 0
                WHEN 'approved' THEN 1
                ELSE 2
              END,
              u.created_at DESC"
);
jsonResponse(200, ['tutor_requests' => $stmt->fetchAll()]);
