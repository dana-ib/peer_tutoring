<?php
declare(strict_types=1);
require_once __DIR__ . '/env.php';

function database(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $databaseUrl = envValue('DATABASE_URL');
    if ($databaseUrl !== null) {
        try {
            $parts = parse_url((string)$databaseUrl);
        } catch (Throwable $e) {
            throw new RuntimeException('Database configuration is missing or invalid.');
        }
        if (!is_array($parts) ||
            strtolower((string)($parts['scheme'] ?? '')) !== 'mysql' ||
            empty($parts['host']) ||
            !array_key_exists('user', $parts) ||
            !array_key_exists('pass', $parts) ||
            empty($parts['path']) ||
            $parts['path'] === '/') {
            throw new RuntimeException('Database configuration is missing or invalid.');
        }

        $host = (string)$parts['host'];
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        $port = (string)($parts['port'] ?? '3306');
        $name = rawurldecode(substr((string)$parts['path'], 1));
        $user = rawurldecode((string)$parts['user']);
        $password = rawurldecode((string)$parts['pass']);
    } else {
        $host = envValue('DB_HOST');
        $port = envValue('DB_PORT', '3306');
        $name = envValue('DB_NAME');
        $user = envValue('DB_USER');
        $password = envValue('DB_PASSWORD', '');
        if (!$host || !$name || !$user) {
            throw new RuntimeException('Database configuration is missing or invalid.');
        }
    }

    $dsn = "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, (string)$user, (string)$password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        throw new RuntimeException('Database connection failed. Check server configuration.');
    }
    return $pdo;
}
