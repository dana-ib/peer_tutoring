<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

if ($argc !== 2 || !filter_var($argv[1], FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php provision_admin.php verified-student@example.edu\n");
    exit(2);
}

$pdo = database();
$lockName = 'peer_tutoring_initial_admin_provision';
$lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lock->execute([$lockName]);
if ((int)$lock->fetchColumn() !== 1) {
    fwrite(STDERR, "Could not acquire the initial-admin provisioning lock.\n");
    exit(1);
}

$exitCode = 0;
try {
    $pdo->beginTransaction();
    $admins = $pdo->query(
        "SELECT user_id FROM user_roles WHERE role='admin' LIMIT 1 FOR UPDATE"
    )->fetch();
    if ($admins) {
        throw new RuntimeException('An administrator already exists; provisioning is disabled.');
    }

    $target = $pdo->prepare(
        "SELECT u.id FROM users u
         JOIN user_roles ur ON ur.user_id=u.id AND ur.role='student'
         WHERE u.email=? AND u.is_verified=1 AND u.is_active=1
         FOR UPDATE"
    );
    $target->execute([strtolower($argv[1])]);
    $user = $target->fetch();
    if (!$user) {
        throw new RuntimeException(
            'No active, email-verified student account exists for that address.'
        );
    }

    $update = $pdo->prepare(
        "INSERT IGNORE INTO user_roles(user_id,role) VALUES(?,'admin')"
    );
    $update->execute([$user['id']]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Administrator role could not be assigned.');
    }
    $pdo->prepare("UPDATE users SET role='admin' WHERE id=?")->execute([$user['id']]);
    $pdo->commit();
    fwrite(STDOUT, "Initial administrator provisioned successfully.\n");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
exit($exitCode);
