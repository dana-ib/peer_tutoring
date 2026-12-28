<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

authenticatedUser();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$rows = database()->query(
    'SELECT id,name,capacity FROM rooms WHERE is_active=1 ORDER BY name'
)->fetchAll();
jsonResponse(200, ['rooms' => $rows]);
