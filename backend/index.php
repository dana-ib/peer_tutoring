<?php
declare(strict_types=1);
require_once __DIR__ . '/utils/response.php';
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') jsonResponse(204, []);
jsonResponse(200, [
    'name' => 'Peer Study & Tutoring API',
    'status' => 'ok',
]);
