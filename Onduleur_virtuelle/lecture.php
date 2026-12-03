<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'weather.php';

$scenarios = [
    'sunny',
    'cloudy',
    'static',
    'night',
];

$requestedScenario = $_GET['scenario'] ?? 'auto';
if (!is_string($requestedScenario)
    || $requestedScenario !== 'auto' && !in_array($requestedScenario, $scenarios, true)
) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Scenario invalide.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($requestedScenario === 'auto') {
    try {
        $weatherInfo = fetchWeatherScenario(
            getenv('OPENWEATHER_API_KEY') ?: '',
            getenv('OPENWEATHER_LAT') ?: '',
            getenv('OPENWEATHER_LON') ?: ''
        );
        $scenario = $weatherInfo['scenario'];
    } catch (RuntimeException $exception) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'message' => $exception->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
} else {
    $scenario = $requestedScenario;
    $weatherInfo = null;
}

$file = __DIR__ . DIRECTORY_SEPARATOR . $scenario . '.json';
$content = @file_get_contents($file);

if ($content === false) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Fichier de simulation introuvable.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode($content, true);
if (!is_array($data)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Donnees JSON invalides.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$data['scenario'] = $scenario;
if ($weatherInfo !== null) {
    $data['weather'] = [
        'location' => $weatherInfo['location'],
        'description' => $weatherInfo['description'],
    ];
}

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;
