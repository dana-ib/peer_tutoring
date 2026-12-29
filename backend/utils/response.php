<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/env.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Vary: Origin');

$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigin = false;
if (preg_match('/^http:\/\/localhost(?::([0-9]{1,5}))?$/iD', $origin, $matches)) {
    $port = $matches[1] ?? '';
    $allowedOrigin = $port === '' || ((int)$port >= 1 && (int)$port <= 65535);
}
if (!$allowedOrigin) {
    foreach (explode(',', (string)envValue('CORS_ALLOWED_ORIGINS', '')) as $configuredOrigin) {
        $configuredOrigin = trim($configuredOrigin);
        if ($configuredOrigin !== '' && hash_equals($configuredOrigin, $origin)) {
            $allowedOrigin = true;
            break;
        }
    }
}
if ($allowedOrigin) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function jsonResponse(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function readJson(): array {
    $body = file_get_contents('php://input');
    if ($body === false || trim($body) === '') return [];
    $data = json_decode($body, true);
    if (!is_array($data)) jsonResponse(400, ['error' => 'Invalid JSON request']);
    return $data;
}

function requireText(array $data, string $key, int $max = 255): string {
    $value = trim((string)($data[$key] ?? ''));
    if ($value === '') jsonResponse(422, ['error' => ucfirst(str_replace('_', ' ', $key)) . ' is required']);
    if (strlen($value) > $max) jsonResponse(422, ['error' => ucfirst(str_replace('_', ' ', $key)) . ' is too long']);
    return $value;
}
