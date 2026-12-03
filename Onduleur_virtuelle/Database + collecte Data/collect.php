<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'collector-service.php';

try {
    $url = getenv('INVERTER_JSON_URL');
    if ($url === false || trim($url) === '') {
        throw new RuntimeException('La variable INVERTER_JSON_URL doit etre configuree.');
    }

    $reading = collectInverterReading($url);
    fwrite(STDOUT, sprintf(
        "[%s] Releve #%d enregistre (%d mesures, onduleur %s, scenario %s).\n",
        gmdate('Y-m-d H:i:s') . ' UTC',
        $reading['readingId'],
        $reading['measurementCount'],
        $reading['deviceSn'],
        $reading['scenario']
    ));
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERREUR] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
