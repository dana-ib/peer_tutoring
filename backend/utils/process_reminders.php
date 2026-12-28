<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/security.php';

$pdo = database();
$pdo->beginTransaction();
$stmt = $pdo->prepare(
    "SELECT rl.*,r.status AS reservation_status,
            s.slot_date,s.start_time,u.full_name AS recipient_name,u.email AS recipient_email
     FROM reminder_logs rl
     JOIN reservations r ON r.id=rl.reservation_id
     JOIN availability_slots s ON s.id=r.slot_id
     JOIN users u ON u.id=rl.recipient_user_id
     WHERE rl.status='pending' AND rl.scheduled_for <= NOW()
       AND r.status='reserved'
     LIMIT 100 FOR UPDATE"
);
$stmt->execute();
$rows = $stmt->fetchAll();
$processed = 0;
$sent = $pdo->prepare("UPDATE reminder_logs SET status='sent',sent_at=NOW() WHERE id=?");
$failed = $pdo->prepare("UPDATE reminder_logs SET status='failed' WHERE id=?");
foreach ($rows as $row) {
    $delivered = sendReminderEmail(
        $row['recipient_email'],
        $row['recipient_name'],
        $row['recipient_role'] === 'tutor' ? 'session as tutor' : 'session',
        $row['slot_date'],
        $row['start_time']
    );
    if ($delivered) {
        $sent->execute([$row['id']]);
        $processed++;
    } else {
        $failed->execute([$row['id']]);
    }
}
$pdo->commit();
echo json_encode(['processed' => $processed], JSON_UNESCAPED_SLASHES);
