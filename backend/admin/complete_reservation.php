<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$data = readJson();
$reservationId = filter_var($data['reservation_id'] ?? null, FILTER_VALIDATE_INT);
if (!$reservationId) jsonResponse(422, ['error' => 'Reservation ID is required']);

$pdo = database();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'SELECT r.status,s.slot_date,s.end_time
         FROM reservations r
         JOIN availability_slots s ON s.id=r.slot_id
         WHERE r.id=? FOR UPDATE'
    );
    $stmt->execute([$reservationId]);
    $reservation = $stmt->fetch();
    if (!$reservation) jsonResponse(404, ['error' => 'Reservation not found']);
    if ($reservation['status'] !== 'reserved') {
        jsonResponse(409, ['error' => 'Only active reservations can be completed']);
    }
    if (strtotime($reservation['slot_date'] . ' ' . $reservation['end_time']) > time()) {
        jsonResponse(409, ['error' => 'The tutoring session has not ended yet']);
    }

    $update = $pdo->prepare(
        "UPDATE reservations SET status='completed'
         WHERE id=? AND status='reserved'"
    );
    $update->execute([$reservationId]);
    if ($update->rowCount() !== 1) {
        jsonResponse(409, ['error' => 'Reservation could not be completed']);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Reservation could not be completed']);
}
jsonResponse(200, ['message' => 'Reservation marked as completed']);
