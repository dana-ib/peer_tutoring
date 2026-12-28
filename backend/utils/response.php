<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');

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
