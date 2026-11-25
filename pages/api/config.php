<?php

/*
 * Config download of the bots (WKQB_CONFIG_URL in their k8s secret), on start and on !reload.
 * The bot id is the only credential, as before.
 */

use Wkqb\Bot\ConfigExporter;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$botId = $_GET['b_id'] ?? null;
if (!is_string($botId) || preg_match('/^[0-9a-f]{10}$/', $botId) !== 1) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid bot id']);
    return;
}

$bot = $db->fetch('SELECT * FROM `bots` WHERE `b_id` = ?', [$botId]);
if ($bot === null) {
    http_response_code(404);
    echo json_encode(['error' => 'unknown bot']);
    return;
}

// the bots run in Europe/Berlin (see Wkqb\Kubernetes\BotManifests::deployment())
$export = (new ConfigExporter())->export($bot, new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')));

foreach ($export->warnings as $warning) {
    botLog($botId, 'WARN', 'Konfiguration', mb_strimwidth($warning, 0, 255, '…'));
}

echo $export->toJson();
