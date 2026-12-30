<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/middleware/auth.php';

$user = authenticatedUser();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonResponse(405, ['error' => 'Method not allowed']);
jsonResponse(200, ['user' => [
    'id' => (int)$user['id'],
    'full_name' => $user['full_name'],
    'email' => $user['email'],
    'role' => $user['role'],
    'roles' => $user['roles'],
]]);
