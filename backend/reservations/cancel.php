<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = requireRole(['student','tutor','admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$reservationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$reservationId) {
    $data = readJson();
    $reservationId = filter_var($data['reservation_id'] ?? null, FILTER_VALIDATE_INT);
}
if (!$reservationId) jsonResponse(422, ['error' => 'Reservation ID is required']);

$pdo = database();
try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT r.*,s.slot_date,s.start_time
         FROM reservations r
         JOIN availability_slots s ON s.id=r.slot_id
         WHERE r.id=? FOR UPDATE'
    );
    $stmt->execute([$reservationId]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(404, ['error' => 'Reservation not found']);
    if ($user['role'] !== 'admin' && (int)$row['student_user_id'] !== (int)$user['id']) {
        jsonResponse(403, ['error' => 'Not your reservation']);
    }
    if ($row['status'] !== 'reserved') {
        jsonResponse(409, ['error' => 'Reservation is not active']);
    }
    if (strtotime($row['slot_date'] . ' ' . $row['start_time']) <= time()) {
        jsonResponse(409, ['error' => 'Past or started reservations cannot be cancelled']);
    }

    $cancel = $pdo->prepare(
        "UPDATE reservations
         SET status='cancelled',cancelled_at=NOW()
         WHERE id=? AND status='reserved'"
    );
    $cancel->execute([$reservationId]);
    if ($cancel->rowCount() !== 1) {
        jsonResponse(409, ['error' => 'Reservation could not be cancelled']);
    }

    $pdo->prepare(
        "UPDATE reminder_logs
         SET status='failed'
         WHERE reservation_id=? AND status='pending'"
    )->execute([$reservationId]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Reservation could not be cancelled']);
}
jsonResponse(200, ['message' => 'Reservation cancelled']);
