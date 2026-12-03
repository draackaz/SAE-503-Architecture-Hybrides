<?php
declare(strict_types=1);

function loadCollectorConfiguration(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }

    $configPath = __DIR__ . DIRECTORY_SEPARATOR . 'collector.env';
    if (!is_file($configPath)) {
        $loaded = true;
        return;
    }

    $lines = file($configPath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Impossible de lire collector.env.');
    }

    $allowedVariables = [
        'INVERTER_JSON_URL',
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASSWORD',
    ];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (preg_match('/^([A-Z_]+)\s*=\s*(.*)$/', $line, $matches) !== 1) {
            throw new RuntimeException('Format invalide dans collector.env.');
        }

        $name = $matches[1];
        if (!in_array($name, $allowedVariables, true)) {
            throw new RuntimeException('Variable non autorisee dans collector.env: ' . $name);
        }

        $value = trim($matches[2]);
        $hasSingleQuotes = strlen($value) >= 2
            && $value[0] === "'"
            && $value[strlen($value) - 1] === "'";
        $hasDoubleQuotes = strlen($value) >= 2
            && $value[0] === '"'
            && $value[strlen($value) - 1] === '"';
        if ($hasSingleQuotes || $hasDoubleQuotes) {
            $value = substr($value, 1, -1);
        }

        putenv($name . '=' . $value);
    }

    $loaded = true;
}
