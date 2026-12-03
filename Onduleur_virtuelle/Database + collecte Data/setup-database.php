<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$adminUser = getenv('DB_ADMIN_USER') ?: 'root';
$adminPassword = getenv('DB_ADMIN_PASSWORD');
$adminPassword = $adminPassword === false ? '' : $adminPassword;
$applicationUser = 'ondulateur_collector';
$applicationHost = '127.0.0.1';
$applicationPassword = bin2hex(random_bytes(24));
$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'collector.env';

try {
    $pdo = new PDO(
        'mysql:host=127.0.0.1;port=3306;charset=utf8mb4',
        $adminUser,
        $adminPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $schema = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Impossible de lire schema.sql.');
    }

    foreach (explode(';', $schema) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }

    $userAccount = $pdo->quote($applicationUser) . '@' . $pdo->quote($applicationHost);
    $quotedPassword = $pdo->quote($applicationPassword);
    $pdo->exec('CREATE USER IF NOT EXISTS ' . $userAccount . ' IDENTIFIED BY ' . $quotedPassword);
    $pdo->exec('ALTER USER ' . $userAccount . ' IDENTIFIED BY ' . $quotedPassword);
    $pdo->exec('GRANT SELECT, INSERT ON `ondulateur`.* TO ' . $userAccount);

    $config = implode(PHP_EOL, [
        "INVERTER_JSON_URL='http://127.0.0.1:8080/lecture.php?scenario=auto'",
        'DB_HOST=127.0.0.1',
        'DB_PORT=3306',
        'DB_NAME=ondulateur',
        'DB_USER=' . $applicationUser,
        'DB_PASSWORD=' . $applicationPassword,
        '',
    ]);

    if (file_put_contents($configPath, $config, LOCK_EX) === false) {
        throw new RuntimeException('Impossible de creer collector.env.');
    }

    fwrite(STDOUT, "Base ondulateur et utilisateur de collecte crees.\n");
    fwrite(STDOUT, "Configuration enregistree dans collector.env (mot de passe masque).\n");
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERREUR] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
