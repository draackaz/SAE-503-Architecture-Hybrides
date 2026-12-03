<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'collector-config.php';
loadCollectorConfiguration();

function createDatabaseConnection(): PDO
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $database = getenv('DB_NAME') ?: 'ondulateur';
    $username = getenv('DB_USER');
    $password = getenv('DB_PASSWORD');

    if ($username === false || $password === false) {
        throw new RuntimeException('Les variables DB_USER et DB_PASSWORD doivent etre configurees.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
