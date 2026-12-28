<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'Method not allowed']);
$data = readJson();
$subjectId = filter_var($data['subject_id'] ?? null, FILTER_VALIDATE_INT);
$roomId = filter_var($data['room_id'] ?? null, FILTER_VALIDATE_INT);
$slotDate = (string)($data['slot_date'] ?? '');
$startTime = (string)($data['start_time'] ?? '');
$endTime = (string)($data['end_time'] ?? '');
if (!$subjectId || !$roomId || $slotDate === '' || $startTime === '' || $endTime === '') {
    jsonResponse(422, ['error' => 'Subject, room, date, start time, and end time are required']);
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $slotDate) ||
    !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime) ||
    !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $endTime)) {
    jsonResponse(422, ['error' => 'Invalid date or time format']);
}
if (strtotime($slotDate . ' ' . $startTime) <= time()) {
    jsonResponse(422, ['error' => 'Slot date and time must be in the future']);
}
if (strtotime($slotDate . ' ' . $endTime) <= strtotime($slotDate . ' ' . $startTime)) {
    jsonResponse(422, ['error' => 'End time must be after start time']);
}
$pdo = database();
try {
    $pdo->beginTransaction();
    $tutorId = (int)$user['id'];
    if ($user['role'] === 'tutor') {
        $tutor = $pdo->prepare(
            "SELECT u.is_active,tp.approval_status
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id=u.id
             WHERE u.id=? FOR UPDATE"
        );
        $tutor->execute([$tutorId]);
        $tutorRow = $tutor->fetch();
        if (!$tutorRow || !(bool)$tutorRow['is_active']) {
            jsonResponse(403, ['error' => 'Tutor account is inactive']);
        }
        $approvalStatus = $tutorRow['approval_status'];
        if ($approvalStatus !== 'approved') {
            jsonResponse(403, ['error' => 'Tutor approval is required before creating slots']);
        }
    }

    $room = $pdo->prepare(
        'SELECT id,capacity,is_active FROM rooms WHERE id=? FOR UPDATE'
    );
    $room->execute([$roomId]);
    $roomRow = $room->fetch();
    if (!$roomRow) jsonResponse(404, ['error' => 'Room not found']);
    if (!(bool)$roomRow['is_active']) {
        jsonResponse(409, ['error' => 'Room is inactive']);
    }

    $stmt = $pdo->prepare('SELECT 1 FROM tutor_subjects WHERE tutor_user_id=? AND subject_id=?');
    $stmt->execute([$tutorId, $subjectId]);
    if (!$stmt->fetch()) jsonResponse(409, ['error' => 'The tutor is not registered for this subject']);

    $stmt = $pdo->prepare(
        "SELECT id FROM availability_slots
         WHERE tutor_user_id=? AND slot_date=? AND status='active'
           AND start_time < ? AND end_time > ?
         LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$tutorId, $slotDate, $endTime, $startTime]);
    if ($stmt->fetch()) jsonResponse(409, ['error' => 'This slot overlaps another tutor availability slot']);

    $stmt = $pdo->prepare(
        "SELECT id FROM availability_slots
         WHERE room_id=? AND slot_date=? AND status='active'
           AND start_time < ? AND end_time > ?
         LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$roomId, $slotDate, $endTime, $startTime]);
    if ($stmt->fetch()) jsonResponse(409, ['error' => 'The room is already booked during this time']);

    $stmt = $pdo->prepare(
        'INSERT INTO availability_slots(tutor_user_id,subject_id,room_id,slot_date,start_time,end_time)
         VALUES(?,?,?,?,?,?)'
    );
    $stmt->execute([$tutorId, $subjectId, $roomId, $slotDate, $startTime, $endTime]);
    $slotId = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Slot could not be created']);
}
jsonResponse(201, ['message' => 'Study slot created', 'slot_id' => $slotId]);
