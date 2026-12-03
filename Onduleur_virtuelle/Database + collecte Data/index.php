<?php
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (!isset($_SESSION['collector_csrf'])) {
    $_SESSION['collector_csrf'] = bin2hex(random_bytes(32));
}

$startupError = null;
try {
    require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR
        . 'Database + Collecte Data' . DIRECTORY_SEPARATOR . 'database.php';
    require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR
        . 'Database + Collecte Data' . DIRECTORY_SEPARATOR . 'collector-service.php';
} catch (RuntimeException $exception) {
    $startupError = 'Configuration de collecte indisponible.';
    error_log('Configuration du site collecteur: ' . $exception->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['collector_csrf'], $token)) {
        http_response_code(400);
        $flash = ['type' => 'error', 'message' => 'La requete a expire. Recharge la page et reessaie.'];
    } elseif ($startupError !== null) {
        $flash = ['type' => 'error', 'message' => $startupError];
    } else {
        try {
            $url = getenv('INVERTER_JSON_URL');
            if ($url === false || trim($url) === '') {
                throw new RuntimeException('INVERTER_JSON_URL manque dans collector.env.');
            }

            $reading = collectInverterReading($url);
            $flash = [
                'type' => 'success',
                'message' => sprintf(
                    'Releve #%d recupere : %d mesures, scenario %s.',
                    $reading['readingId'],
                    $reading['measurementCount'],
                    $reading['scenario']
                ),
            ];
        } catch (PDOException $exception) {
            error_log('Echec de stockage du releve: ' . $exception->getMessage());
            $flash = ['type' => 'error', 'message' => 'Impossible d enregistrer le releve. Verifie que MariaDB est demarre.'];
        } catch (RuntimeException $exception) {
            if ($exception->getPrevious() !== null) {
                error_log('Echec de collecte HTTP: ' . $exception->getPrevious()->getMessage());
            }
            $flash = ['type' => 'error', 'message' => $exception->getMessage()];
        }
    }

    $_SESSION['collector_flash'] = $flash;
    header('Location: /');
    exit;
}

$flash = $_SESSION['collector_flash'] ?? null;
unset($_SESSION['collector_flash']);

$scenarioLabels = [
    'sunny' => 'Ensoleille',
    'cloudy' => 'Nuageux',
    'static' => 'Faible activite',
    'night' => 'Nuit',
];
$readings = [];
$selectedReading = null;
$measurements = [];
$totalReadings = 0;
$readingNotFound = false;
$databaseError = $startupError;
$requestedId = $_GET['id'] ?? null;
$readingId = null;

if ($requestedId !== null) {
    $readingId = is_string($requestedId)
        ? filter_var($requestedId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($readingId === false) {
        http_response_code(400);
        $databaseError = 'Numero de releve invalide.';
        $readingId = null;
    }
}

if ($databaseError === null) {
    try {
        $pdo = createDatabaseConnection();
        $totalReadings = (int) $pdo->query('SELECT COUNT(*) FROM inverter_readings')->fetchColumn();
        $readingsQuery = $pdo->query(
            'SELECT r.id, r.device_sn, r.scenario, r.device_state, r.collected_at,
                    (SELECT COUNT(*) FROM inverter_measurements m WHERE m.reading_id = r.id) AS measurement_count
             FROM inverter_readings r
             ORDER BY r.collected_at DESC, r.id DESC
             LIMIT 20'
        );
        $readings = $readingsQuery->fetchAll();

        if ($readingId === null && $readings !== []) {
            $readingId = (int) $readings[0]['id'];
        }

        if ($readingId !== null) {
            $detailQuery = $pdo->prepare(
                'SELECT id, device_sn, device_id, device_type, device_state, request_id,
                        collection_time, collected_at, scenario
                 FROM inverter_readings
                 WHERE id = :id'
            );
            $detailQuery->execute([':id' => $readingId]);
            $selectedReading = $detailQuery->fetch();

            if ($selectedReading === false) {
                $selectedReading = null;
                $readingNotFound = true;
                http_response_code(404);
            } else {
                $measurementsQuery = $pdo->prepare(
                    'SELECT measurement_key, measurement_value, unit, measurement_name
                     FROM inverter_measurements
                     WHERE reading_id = :reading_id
                     ORDER BY measurement_key'
                );
                $measurementsQuery->execute([':reading_id' => $readingId]);
                $measurements = $measurementsQuery->fetchAll();
            }
        }
    } catch (PDOException $exception) {
        error_log('Lecture de la base du site collecteur: ' . $exception->getMessage());
        $databaseError = 'Base de donnees indisponible. Demarre MariaDB dans XAMPP.';
        http_response_code(503);
    } catch (RuntimeException $exception) {
        error_log('Configuration de la base du site collecteur: ' . $exception->getMessage());
        $databaseError = 'Configuration de la base de donnees indisponible.';
        http_response_code(503);
    }
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$scenarioLabel = static function ($scenario) use ($scenarioLabels): string {
    return $scenarioLabels[$scenario] ?? (string) $scenario;
};
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Collecteur de donnees - Ondulateur</title>
    <style>
        :root {
            --navy: #0b1b35;
            --blue: #184a82;
            --cyan: #35b6a7;
            --background: #edf2f7;
            --surface: #ffffff;
            --muted: #64748b;
            --line: #dbe5ef;
            --red: #991b1b;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            color: var(--navy);
            background: var(--background);
        }
        header {
            padding: 18px 32px;
            background: var(--navy);
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        header h1 { margin: 0; font-size: 19px; }
        header a { color: #bcd1e8; text-decoration: none; font-weight: 700; }
        main { max-width: 1180px; margin: 0 auto; padding: 28px 24px 40px; }
        .intro { margin-bottom: 20px; }
        .intro h2 { margin: 0 0 5px; font-size: 25px; }
        .intro p { margin: 0; color: var(--muted); }
        .panel {
            margin-top: 18px;
            padding: 20px;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 12px;
            box-shadow: 0 5px 18px rgba(15, 41, 74, 0.06);
        }
        .panel h3 { margin: 0 0 14px; }
        .action { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        button {
            border: 0;
            border-radius: 8px;
            padding: 12px 18px;
            background: var(--blue);
            color: white;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover { background: var(--navy); }
        .note, .muted { color: var(--muted); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px 12px; border-bottom: 1px solid var(--line); white-space: nowrap; }
        th { color: var(--muted); font-size: 12px; text-transform: uppercase; }
        td a { color: var(--blue); font-weight: 700; text-decoration: none; }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            background: #eff4fb;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .success, .error { padding: 14px; border-radius: 8px; }
        .success { color: #166534; background: #dcfce7; }
        .error { color: var(--red); background: #fee2e2; }
        .empty { color: var(--muted); }
        @media (max-width: 640px) {
            header { padding: 14px 18px; }
            main { padding: 20px 14px; }
            .panel { padding: 15px; }
        }
    </style>
</head>
<body>
<header>
    <h1>Collecteur independant</h1>
    <a href="http://127.0.0.1:8080/">Ouvrir le site de l onduleur</a>
</header>
<main>
    <section class="intro">
        <h2>Collecte HTTP des donnees</h2>
        <p>Ce site interroge le JSON du site de l onduleur et stocke chaque releve dans sa base dediee.</p>
    </section>

    <?php if (is_array($flash)): ?>
        <div class="<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <?= $escape($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <h3>Interroger le site source</h3>
        <?php if ($databaseError !== null): ?>
            <div class="error"><?= $escape($databaseError) ?></div>
        <?php else: ?>
            <form method="post" action="/">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['collector_csrf']) ?>">
                <div class="action">
                    <button type="submit">Recuperer les donnees maintenant</button>
                    <span class="note">Source: <?= $escape(getenv('INVERTER_JSON_URL') ?: 'URL non configuree') ?></span>
                </div>
            </form>
            <p class="note">La collecte automatique est planifiee toutes les 15 minutes. Nginx, PHP-CGI, MariaDB et votre session Windows doivent rester actifs.</p>
        <?php endif; ?>
    </section>

    <?php if ($databaseError === null): ?>
        <section class="panel">
            <h3>Derniers releves (<?= number_format($totalReadings, 0, ',', ' ') ?> au total)</h3>
            <?php if ($readings === []): ?>
                <p class="empty">Aucun releve enregistre pour le moment.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Date UTC</th>
                            <th>Ondulateur</th>
                            <th>Scenario</th>
                            <th>Etat</th>
                            <th>Mesures</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($readings as $reading): ?>
                            <tr>
                                <td><?= $escape($reading['collected_at']) ?></td>
                                <td><?= $escape($reading['device_sn']) ?></td>
                                <td><span class="badge"><?= $escape($scenarioLabel($reading['scenario'])) ?></span></td>
                                <td><?= $escape($reading['device_state'] ?? '-') ?></td>
                                <td><?= (int) $reading['measurement_count'] ?></td>
                                <td><a href="?id=<?= (int) $reading['id'] ?>">Details</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($readingNotFound): ?>
            <div class="error">Ce releve n existe pas.</div>
        <?php elseif ($selectedReading !== null): ?>
            <section class="panel">
                <h3>Releve #<?= (int) $selectedReading['id'] ?> -
                    <?= $escape($scenarioLabel($selectedReading['scenario'])) ?></h3>
                <p class="muted">
                    <?= $escape($selectedReading['device_sn']) ?> |
                    <?= $escape($selectedReading['collected_at']) ?> UTC |
                    Etat <?= $escape($selectedReading['device_state'] ?? '-') ?>
                </p>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Mesure</th>
                            <th>Valeur</th>
                            <th>Unite</th>
                            <th>Cle</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($measurements as $measurement): ?>
                            <tr>
                                <td><?= $escape($measurement['measurement_name'] ?? '-') ?></td>
                                <td><?= $escape($measurement['measurement_value'] ?? '-') ?></td>
                                <td><?= $escape($measurement['unit'] ?? '-') ?></td>
                                <td><?= $escape($measurement['measurement_key']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
