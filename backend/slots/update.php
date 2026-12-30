<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'PUT' && $_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$data = readJson();
$slotId = filter_var($data['slot_id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$slotId) jsonResponse(422, ['error' => 'Slot ID is required']);
$pdo = database();
try {
    $pdo->beginTransaction();

    $slot = $pdo->prepare('SELECT * FROM availability_slots WHERE id=?');
    $slot->execute([$slotId]);
    $row = $slot->fetch();
    if (!$row) jsonResponse(404, ['error' => 'Slot not found']);
    if (hasRole($user, 'tutor') && !hasRole($user, 'admin') &&
        (int)$row['tutor_user_id'] !== (int)$user['id']) {
        jsonResponse(403, ['error' => 'Not your slot']);
    }

    $subjectId = filter_var($data['subject_id'] ?? $row['subject_id'], FILTER_VALIDATE_INT);
    $roomId = filter_var($data['room_id'] ?? $row['room_id'], FILTER_VALIDATE_INT);
    $slotDate = (string)($data['slot_date'] ?? $row['slot_date']);
    $startTime = (string)($data['start_time'] ?? $row['start_time']);
    $endTime = (string)($data['end_time'] ?? $row['end_time']);
    if (!$subjectId || !$roomId) jsonResponse(422, ['error' => 'Subject and room are required']);

    $oldRoomId = (int)$row['room_id'];
    $roomIds = array_values(array_unique([$oldRoomId, (int)$roomId]));
    sort($roomIds, SORT_NUMERIC);
    foreach ($roomIds as $lockRoomId) {
        $room = $pdo->prepare('SELECT id,is_active FROM rooms WHERE id=? FOR UPDATE');
        $room->execute([$lockRoomId]);
        $roomRow = $room->fetch();
        if (!$roomRow) jsonResponse(404, ['error' => 'Room not found']);
        if (!(bool)$roomRow['is_active']) jsonResponse(409, ['error' => 'Room is inactive']);
    }

    $slotLock = $pdo->prepare(
        'SELECT * FROM availability_slots WHERE id=? FOR UPDATE'
    );
    $slotLock->execute([$slotId]);
    $lockedRow = $slotLock->fetch();
    if (!$lockedRow) jsonResponse(404, ['error' => 'Slot not found']);
    if (hasRole($user, 'tutor') && !hasRole($user, 'admin') &&
        (int)$lockedRow['tutor_user_id'] !== (int)$user['id']) {
        jsonResponse(403, ['error' => 'Not your slot']);
    }
    $row = $lockedRow;

    if (hasRole($user, 'tutor') && !hasRole($user, 'admin')) {
        $approval = $pdo->prepare(
            "SELECT u.is_active,tp.approval_status
             FROM users u
             LEFT JOIN tutor_profiles tp ON tp.user_id=u.id
             WHERE u.id=? FOR UPDATE"
        );
        $approval->execute([$user['id']]);
        $tutorRow = $approval->fetch();
        if (!$tutorRow || !(bool)$tutorRow['is_active']) {
            jsonResponse(403, ['error' => 'Tutor account is inactive']);
        }
        if (($tutorRow['approval_status'] ?? null) !== 'approved') {
            jsonResponse(403, ['error' => 'Tutor approval is required']);
        }
    }

    $count = $pdo->prepare(
        "SELECT id FROM reservations WHERE slot_id=? AND status='reserved' LIMIT 1 FOR UPDATE"
    );
    $count->execute([$slotId]);
    if ($count->fetch()) jsonResponse(409, ['error' => 'Slot with reservations cannot be modified']);

    $startTimeSeconds = strtotime($slotDate . ' ' . $startTime);
    if ($startTimeSeconds === false || $startTimeSeconds <= time()) {
        jsonResponse(422, ['error' => 'Slot date and time must be in the future']);
    }
    if (strtotime($slotDate . ' ' . $endTime) <= strtotime($slotDate . ' ' . $startTime)) {
        jsonResponse(422, ['error' => 'End time must be after start time']);
    }

    $overlap = $pdo->prepare(
        "SELECT id FROM availability_slots
         WHERE id<>? AND tutor_user_id=? AND slot_date=? AND status='active'
           AND start_time < ? AND end_time > ?
         LIMIT 1 FOR UPDATE"
    );
    $overlap->execute([$slotId, $row['tutor_user_id'], $slotDate, $endTime, $startTime]);
    if ($overlap->fetch()) jsonResponse(409, ['error' => 'This slot overlaps another tutor availability slot']);

    $roomOverlap = $pdo->prepare(
        "SELECT id FROM availability_slots
         WHERE id<>? AND room_id=? AND slot_date=? AND status='active'
           AND start_time < ? AND end_time > ?
         LIMIT 1 FOR UPDATE"
    );
    $roomOverlap->execute([$slotId, $roomId, $slotDate, $endTime, $startTime]);
    if ($roomOverlap->fetch()) jsonResponse(409, ['error' => 'The room is already booked during this time']);

    $stmt = $pdo->prepare(
        'UPDATE availability_slots
         SET subject_id=?,room_id=?,slot_date=?,start_time=?,end_time=? WHERE id=?'
    );
    $stmt->execute([$subjectId,$roomId,$slotDate,$startTime,$endTime,$slotId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Slot could not be updated']);
}
jsonResponse(200, ['message' => 'Study slot updated']);
