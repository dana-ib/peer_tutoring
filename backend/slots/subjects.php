<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/utils/response.php';
require_once dirname(__DIR__) . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
$rows = database()->query('SELECT id,name,code FROM subjects ORDER BY name')->fetchAll();
jsonResponse(200, ['subjects' => $rows]);
