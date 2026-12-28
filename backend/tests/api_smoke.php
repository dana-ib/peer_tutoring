<?php
declare(strict_types=1);

$base = getenv('TEST_API_BASE_URL') ?: 'http://localhost';
function callApi(string $base, string $path): array {
    $response = @file_get_contents($base . '/' . $path);
    if ($response === false) return ['ok' => false];
    $data = json_decode($response, true);
    return ['ok' => is_array($data), 'data' => $data];
}

$result = callApi($base, 'index.php');
echo json_encode($result, JSON_PRETTY_PRINT), PHP_EOL;
exit($result['ok'] ? 0 : 1);
