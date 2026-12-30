<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole('student');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'Method not allowed']);
$data = readJson();
$slotId = filter_var($data['slot_id'] ?? null, FILTER_VALIDATE_INT);
if (!$slotId) jsonResponse(422, ['error' => 'Slot ID is required']);
$pdo = database();

try {
    $pdo->beginTransaction();
    $requesterLock = $pdo->prepare(
        'SELECT id FROM users WHERE id=? AND is_active=1 FOR UPDATE'
    );
    $requesterLock->execute([$user['id']]);
    if (!$requesterLock->fetch()) {
        jsonResponse(401, ['error' => 'Account is inactive']);
    }

    $slotStmt = $pdo->prepare(
        "SELECT s.*,r.capacity AS room_capacity,r.is_active AS room_is_active,
                u.full_name AS tutor_name,u.is_active AS tutor_is_active,
                tp.approval_status AS tutor_approval_status,
                sub.name AS subject_name
         FROM availability_slots s
         JOIN rooms r ON r.id=s.room_id
         JOIN users u ON u.id=s.tutor_user_id
         LEFT JOIN tutor_profiles tp ON tp.user_id=u.id
         JOIN subjects sub ON sub.id=s.subject_id
         WHERE s.id=? FOR UPDATE"
    );
    $slotStmt->execute([$slotId]);
    $slot = $slotStmt->fetch();
    if (!$slot) jsonResponse(404, ['error' => 'Slot not found']);
    if ($slot['status'] !== 'active') jsonResponse(409, ['error' => 'Slot is not active']);
    if (!(bool)$slot['room_is_active']) jsonResponse(409, ['error' => 'Room is inactive']);
    if (!(bool)$slot['tutor_is_active']) jsonResponse(409, ['error' => 'Tutor account is inactive']);
    if (!databaseUserHasRole((int)$slot['tutor_user_id'], 'tutor')) {
        jsonResponse(409, ['error' => 'Slot tutor is not authorized']);
    }
    if ($slot['tutor_approval_status'] !== 'approved') {
        jsonResponse(409, ['error' => 'Tutor is not approved']);
    }
    if (strtotime($slot['slot_date'] . ' ' . $slot['start_time']) <= time()) {
        jsonResponse(409, ['error' => 'Slot is in the past']);
    }

    $roomLock = $pdo->prepare(
        'SELECT id,is_active FROM rooms WHERE id=? FOR UPDATE'
    );
    $roomLock->execute([$slot['room_id']]);
    $roomRow = $roomLock->fetch();
    if (!$roomRow || !(bool)$roomRow['is_active']) {
        jsonResponse(409, ['error' => 'Room is inactive']);
    }

    $tutorLock = $pdo->prepare(
        "SELECT u.is_active,tp.approval_status
         FROM users u
         LEFT JOIN tutor_profiles tp ON tp.user_id=u.id
         WHERE u.id=? FOR UPDATE"
    );
    $tutorLock->execute([$slot['tutor_user_id']]);
    $tutorRow = $tutorLock->fetch();
    if (!$tutorRow || !(bool)$tutorRow['is_active']) {
        jsonResponse(409, ['error' => 'Tutor account is inactive']);
    }
    if (!databaseUserHasRole((int)$slot['tutor_user_id'], 'tutor') ||
        $tutorRow['approval_status'] !== 'approved') {
        jsonResponse(409, ['error' => 'Tutor is not approved']);
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_id=? AND status='reserved'");
    $countStmt->execute([$slotId]);
    $count = (int)$countStmt->fetchColumn();
    if ($count >= (int)$slot['room_capacity']) jsonResponse(409, ['error' => 'No places remain']);

    $duplicate = $pdo->prepare("SELECT 1 FROM reservations WHERE slot_id=? AND student_user_id=? AND status='reserved'");
    $duplicate->execute([$slotId, $user['id']]);
    if ($duplicate->fetch()) jsonResponse(409, ['error' => 'You already reserved this slot']);

    $overlap = $pdo->prepare(
        "SELECT 1 FROM reservations rr
         JOIN availability_slots ss ON ss.id=rr.slot_id
         WHERE rr.student_user_id=? AND rr.status='reserved' AND ss.status='active'
           AND ss.slot_date=? AND ss.start_time < ? AND ss.end_time > ?
         LIMIT 1"
    );
    $overlap->execute([$user['id'], $slot['slot_date'], $slot['end_time'], $slot['start_time']]);
    if ($overlap->fetch()) jsonResponse(409, ['error' => 'You already have an overlapping reservation']);

    $insert = $pdo->prepare("INSERT INTO reservations(slot_id,student_user_id,status) VALUES(?,?,'reserved')");
    $insert->execute([$slotId, $user['id']]);
    $reservationId = (int)$pdo->lastInsertId();
    $startAt = date('Y-m-d H:i:s', strtotime($slot['slot_date'] . ' ' . $slot['start_time']) - 3600);
    $reminder = $pdo->prepare(
        "INSERT INTO reminder_logs(reservation_id,recipient_user_id,recipient_role,scheduled_for)
         VALUES(?,?,?,?)"
    );
    $reminder->execute([$reservationId, $user['id'], 'student', $startAt]);
    $reminder->execute([$reservationId, $slot['tutor_user_id'], 'tutor', $startAt]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Reservation could not be completed']);
}
jsonResponse(201, ['message' => 'Slot reserved', 'reservation_id' => $reservationId]);
