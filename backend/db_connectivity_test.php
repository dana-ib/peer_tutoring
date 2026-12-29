<?php
declare(strict_types=1);
require_once __DIR__ . '/utils/response.php';
require_once __DIR__ . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}

$expectedToken = envValue('DB_CONNECTIVITY_TEST_TOKEN');
$headers = function_exists('getallheaders') ? getallheaders() : [];
$authorization = '';
foreach ($headers as $name => $value) {
    if (strtolower((string)$name) === 'authorization') {
        $authorization = (string)$value;
        break;
    }
}
if ($authorization === '') {
    $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
}

if (!$expectedToken ||
    !preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches) ||
    !hash_equals((string)$expectedToken, $matches[1])) {
    jsonResponse(401, ['error' => 'Unauthorized']);
}

try {
    database()->query('SELECT 1')->fetchColumn();
} catch (Throwable $e) {
    jsonResponse(500, [
        'status' => 'error',
        'message' => 'Database connectivity check failed',
    ]);
}

jsonResponse(200, ['status' => 'ok', 'database' => 'connected']);
