<?php
declare(strict_types=1);

/**
 * Cron: drip-рассылка по contact_at.
 * Вызов: https://домен/max-bot/cron.php?key=ВАSH_CRON_SECRET
 * Настройте на хостинге каждые 15–60 минут.
 */

$base = __DIR__;
$configPath = $base . '/config.php';
if (!is_readable($configPath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'config.php not found';
    return;
}

/** @var array<string, mixed> $config */
$config = require $configPath;

$key = (string) ($_GET['key'] ?? '');
$secret = (string) ($config['cron_secret'] ?? '');
if ($secret === '' || $key === '' || !hash_equals($secret, $key)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'forbidden';
    return;
}

require_once $base . '/src/MaxClient.php';
require_once $base . '/src/UserStore.php';
require_once $base . '/src/MessageBuilder.php';
require_once $base . '/src/DripCampaign.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $client = new MaxClient(
        (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
        (string) $config['token']
    );
    $users = new UserStore($base);
    $drip = new DripCampaign($base, $users, $config);
    $result = $drip->runDue($client);
    echo 'OK sent=' . $result['sent'] . ' errors=' . $result['errors'] . "\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage();
}
