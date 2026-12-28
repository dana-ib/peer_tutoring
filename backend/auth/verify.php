<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/utils/response.php';
require_once dirname(__DIR__) . '/config/database.php';

$token = (string)($_GET['token'] ?? '');
if ($token === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = readJson();
    $token = (string)($data['token'] ?? '');
}
if ($token === '') jsonResponse(400, ['error' => 'Verification token is required']);

$pdo = database();
$hash = hash('sha256', $token);
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id,user_id FROM email_verification_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE');
    $stmt->execute([$hash]);
    $record = $stmt->fetch();
    if (!$record) jsonResponse(410, ['error' => 'Verification token is invalid or expired']);
    $pdo->prepare('UPDATE users SET is_verified=1 WHERE id=?')->execute([$record['user_id']]);
    $pdo->prepare('UPDATE email_verification_tokens SET used_at=NOW() WHERE id=?')->execute([$record['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(500, ['error' => 'Verification could not be completed']);
}
jsonResponse(200, ['message' => 'Email verified successfully']);
