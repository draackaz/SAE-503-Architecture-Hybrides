<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'Database + Collecte Data' . DIRECTORY_SEPARATOR . 'database.php';

$scenarioLabels = [
    'sunny' => 'Ensoleille',
    'cloudy' => 'Nuageux',
    'static' => 'Faible activite',
    'night' => 'Nuit',
];
$perPage = 20;
$pageValue = $_GET['page'] ?? '1';
$page = is_string($pageValue) ? filter_var($pageValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
$page = $page === false ? 1 : $page;
$pageError = $page === 1 && $pageValue !== '1' ? 'Numero de page invalide.' : null;
if ($pageError !== null) {
    http_response_code(400);
}

$requestedId = $_GET['id'] ?? null;
$readingId = null;
if ($requestedId !== null) {
    $readingId = is_string($requestedId)
        ? filter_var($requestedId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($readingId === false) {
        http_response_code(400);
        $pageError = 'Numero de releve invalide.';
        $readingId = null;
    }
}

$readings = [];
$selectedReading = null;
$measurements = [];
$totalReadings = 0;
$totalPages = 1;
$databaseError = null;
$readingNotFound = false;

try {
    $pdo = createDatabaseConnection();
    $totalReadings = (int) $pdo->query('SELECT COUNT(*) FROM inverter_readings')->fetchColumn();
    $totalPages = max(1, (int) ceil($totalReadings / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $readingsQuery = $pdo->prepare(
        'SELECT r.id, r.device_sn, r.scenario, r.device_state, r.collected_at,
                (SELECT COUNT(*) FROM inverter_measurements m WHERE m.reading_id = r.id) AS measurement_count
         FROM inverter_readings r
         ORDER BY r.collected_at DESC, r.id DESC
         LIMIT :limit OFFSET :offset'
    );
    $readingsQuery->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $readingsQuery->bindValue(':offset', $offset, PDO::PARAM_INT);
    $readingsQuery->execute();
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
    error_log('Erreur de lecture de la base de donnees: ' . $exception->getMessage());
    $databaseError = 'Impossible de lire la base de donnees. Verifiez que MySQL est demarre dans XAMPP.';
    http_response_code(503);
} catch (RuntimeException $exception) {
    error_log('Configuration de la base de donnees invalide: ' . $exception->getMessage());
    $databaseError = 'Configuration de la base de donnees indisponible.';
    http_response_code(503);
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$scenarioLabel = static function ($scenario) use ($scenarioLabels): string {
    return $scenarioLabels[$scenario] ?? (string) $scenario;
};
$pageLink = static function (int $targetPage): string {
    return '?' . http_build_query(['page' => $targetPage]);
};
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Historique des releves - Ondulateur virtuel</title>
    <style>
        :root {
            --navy: #0b1b35;
            --blue: #184a82;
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
        .pagination { display: flex; justify-content: space-between; margin-top: 16px; }
        .pagination a { color: var(--blue); font-weight: 700; text-decoration: none; }
        .pagination span, .muted { color: var(--muted); }
        .error { padding: 14px; color: var(--red); background: #fee2e2; border-radius: 8px; }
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
    <h1>Ondulateur virtuel</h1>
    <a href="index.php">Retour au tableau de bord</a>
</header>
<main>
    <section class="intro">
        <h2>Historique des releves</h2>
        <p><?= number_format($totalReadings, 0, ',', ' ') ?> releve(s) en base de donnees. Heures affichees en UTC.</p>
    </section>

    <?php if ($pageError !== null): ?>
        <div class="error"><?= $escape($pageError) ?></div>
    <?php endif; ?>

    <?php if ($databaseError !== null): ?>
        <div class="error"><?= $escape($databaseError) ?></div>
    <?php else: ?>
        <section class="panel">
            <h3>Releves recents</h3>
            <?php if ($readings === []): ?>
                <p class="empty">Aucun releve n'a encore ete enregistre.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Date (UTC)</th>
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
                                <td>
                                    <a href="?<?= http_build_query(['page' => $page, 'id' => (int) $reading['id']]) ?>">
                                        Details
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?= $escape($pageLink($page - 1)) ?>">Page precedente</a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                    <span>Page <?= $page ?> / <?= $totalPages ?></span>
                    <?php if ($page < $totalPages): ?>
                        <a href="<?= $escape($pageLink($page + 1)) ?>">Page suivante</a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($readingNotFound): ?>
            <div class="error">Ce releve n'existe pas.</div>
        <?php elseif ($selectedReading !== null): ?>
            <section class="panel">
                <h3>Releve #<?= (int) $selectedReading['id'] ?> -
                    <?= $escape($scenarioLabel($selectedReading['scenario'])) ?></h3>
                <p class="muted">
                    Ondulateur <?= $escape($selectedReading['device_sn']) ?> |
                    Recu le <?= $escape($selectedReading['collected_at']) ?> UTC |
                    Etat <?= $escape($selectedReading['device_state'] ?? '-') ?>
                </p>
                <?php if ($measurements === []): ?>
                    <p class="empty">Ce releve ne contient aucune mesure.</p>
                <?php else: ?>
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
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
