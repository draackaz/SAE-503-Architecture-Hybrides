<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'collector-config.php';
loadCollectorConfiguration();

$requiredVariables = ['INVERTER_JSON_URL', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];
foreach ($requiredVariables as $name) {
    $value = getenv($name);
    if ($value === false || trim($value) === '') {
        fwrite(STDERR, 'La variable ' . $name . ' manque dans collector.env.' . PHP_EOL);
        exit(1);
    }
}

$scenario = $argv[1] ?? 'auto';
if (count($argv) > 2 || !in_array($scenario, ['auto', 'sunny', 'cloudy', 'static', 'night'], true)) {
    fwrite(STDERR, "Scenario invalide. Valeurs permises: auto, sunny, cloudy, static, night.\n");
    exit(1);
}

$endpoint = parse_url((string) getenv('INVERTER_JSON_URL'));
if (!is_array($endpoint) || !isset($endpoint['scheme'], $endpoint['host'])) {
    fwrite(STDERR, "INVERTER_JSON_URL doit etre une URL valide.\n");
    exit(1);
}

$query = [];
if (isset($endpoint['query'])) {
    parse_str($endpoint['query'], $query);
}
$query['scenario'] = $scenario;
$url = $endpoint['scheme'] . '://' . $endpoint['host'];
if (isset($endpoint['port'])) {
    $url .= ':' . $endpoint['port'];
}
$url .= $endpoint['path'] ?? '/';
putenv('INVERTER_JSON_URL=' . $url . '?' . http_build_query($query));

require __DIR__ . DIRECTORY_SEPARATOR . 'collect.php';
