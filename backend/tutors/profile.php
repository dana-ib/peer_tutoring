<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = authenticatedUser();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = database()->prepare(
        'SELECT tp.approval_status,tp.bio,GROUP_CONCAT(s.name) AS subjects
         FROM tutor_profiles tp
         LEFT JOIN tutor_subjects ts ON ts.tutor_user_id=tp.user_id
         LEFT JOIN subjects s ON s.id=ts.subject_id
         WHERE tp.user_id=? GROUP BY tp.user_id'
    );
    $stmt->execute([$user['id']]);
    jsonResponse(200, ['profile' => $stmt->fetch() ?: ['approval_status' => 'pending', 'bio' => '', 'subjects' => null]]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'PUT') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$data = readJson();
$pdo = database();
$pdo->beginTransaction();
$pdo->prepare('INSERT INTO tutor_profiles(user_id,bio,approval_status) VALUES(?,?,"pending")
               ON DUPLICATE KEY UPDATE bio=VALUES(bio)')
    ->execute([$user['id'], trim((string)($data['bio'] ?? ''))]);
$subjectIds = $data['subject_ids'] ?? [];
if (!is_array($subjectIds)) jsonResponse(422, ['error' => 'subject_ids must be an array']);
$pdo->prepare('DELETE FROM tutor_subjects WHERE tutor_user_id=?')->execute([$user['id']]);
$insert = $pdo->prepare('INSERT IGNORE INTO tutor_subjects(tutor_user_id,subject_id) VALUES(?,?)');
foreach ($subjectIds as $subjectId) {
    $id = filter_var($subjectId, FILTER_VALIDATE_INT);
    if (!$id) continue;
    $insert->execute([$user['id'], $id]);
}
$pdo->commit();
jsonResponse(200, ['message' => 'Tutor profile submitted']);
