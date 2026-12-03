<?php
declare(strict_types=1);

function fetchWeatherScenario(string $apiKey, string $latitude, string $longitude): array
{
    $apiKey = trim($apiKey);
    if ($apiKey === '') {
        throw new RuntimeException('La variable OPENWEATHER_API_KEY doit etre configuree.');
    }

    $latitude = trim($latitude) !== '' ? trim($latitude) : '47.5101';
    $longitude = trim($longitude) !== '' ? trim($longitude) : '6.7984';
    if (!is_numeric($latitude) || !is_numeric($longitude)) {
        throw new RuntimeException('OPENWEATHER_LAT et OPENWEATHER_LON doivent etre des coordonnees valides.');
    }

    $latitudeValue = (float) $latitude;
    $longitudeValue = (float) $longitude;
    if ($latitudeValue < -90 || $latitudeValue > 90 || $longitudeValue < -180 || $longitudeValue > 180) {
        throw new RuntimeException('Les coordonnees OpenWeather sont hors limites.');
    }

    $query = http_build_query([
        'lat' => $latitudeValue,
        'lon' => $longitudeValue,
        'appid' => $apiKey,
        'units' => 'metric',
        'lang' => 'fr',
    ]);
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => "Accept: application/json\r\n",
        ],
    ]);

    set_error_handler(static function (int $severity, string $message): bool {
        throw new ErrorException($message, 0, $severity);
    });

    try {
        $body = file_get_contents('https://api.openweathermap.org/data/2.5/weather?' . $query, false, $context);
    } catch (ErrorException $exception) {
        throw new RuntimeException('Impossible de joindre le service OpenWeather.', 0, $exception);
    } finally {
        restore_error_handler();
    }

    $statusCode = null;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches) === 1) {
            $statusCode = (int) $matches[1];
        }
    }

    if ($statusCode === 401) {
        throw new RuntimeException('OpenWeather a refuse la cle API (HTTP 401).');
    }
    if ($statusCode === 429) {
        throw new RuntimeException('La limite de requetes OpenWeather est atteinte (HTTP 429).');
    }
    if ($body === false || $statusCode === null || $statusCode < 200 || $statusCode >= 300) {
        throw new RuntimeException('OpenWeather a retourne une reponse invalide (HTTP ' . ($statusCode ?? 'inconnu') . ').');
    }

    try {
        $weather = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('La reponse OpenWeather ne contient pas de JSON valide.', 0, $exception);
    }

    if (!is_array($weather)
        || !isset($weather['weather'][0]['icon'])
        || !is_string($weather['weather'][0]['icon'])
        || !isset($weather['weather'][0]['description'])
        || !is_string($weather['weather'][0]['description'])
        || !isset($weather['name'])
        || !is_string($weather['name'])
    ) {
        throw new RuntimeException('La reponse OpenWeather ne contient pas les informations meteo attendues.');
    }

    $icon = $weather['weather'][0]['icon'];
    if (preg_match('/^\d{2}[dn]$/', $icon) !== 1) {
        throw new RuntimeException('OpenWeather a retourne un code meteo inconnu.');
    }

    if (str_ends_with($icon, 'n')) {
        $scenario = 'night';
    } elseif ($icon === '01d') {
        $scenario = 'sunny';
    } else {
        $scenario = 'cloudy';
    }

    return [
        'scenario' => $scenario,
        'description' => $weather['weather'][0]['description'],
        'location' => $weather['name'],
    ];
}
