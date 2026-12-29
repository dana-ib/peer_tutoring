<?php
declare(strict_types=1);
require_once __DIR__ . '/utils/response.php';
jsonResponse(200, [
    'name' => 'Peer Study & Tutoring API',
    'status' => 'ok',
]);
