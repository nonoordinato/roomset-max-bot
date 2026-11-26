<?php
declare(strict_types=1);

/**
 * Cron: drip-рассылка по contact_at.
 * Вызов: https://домен/max-bot/cron.php?key=ВАSH_CRON_SECRET
 * Настройте на хостинге каждые 15–60 минут.
 */

$base = __DIR__;
require_once $base . '/src/ProjectConfig.php';
if (!is_readable(ProjectConfig::configPath($base))) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'config.php not found';
    return;
}

/** @var array<string, mixed> $config */
$config = ProjectConfig::load($base);

$key = (string) ($_GET['key'] ?? '');
$secret = (string) ($config['cron_secret'] ?? '');
if ($secret === '' || $key === '' || !hash_equals($secret, $key)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'forbidden';
    return;
}

require_once $base . '/src/MaxClient.php';
require_once $base . '/src/ProfileStore.php';
require_once $base . '/src/MessageBuilder.php';
require_once $base . '/src/DripCampaign.php';
require_once $base . '/src/TestMode.php';

header('Content-Type: text/plain; charset=utf-8');

if (TestMode::isEnabled($base)) {
    echo "OK test_mode=1 sent=0 errors=0\n";
    return;
}

try {
    $client = MaxClient::fromConfig($config);
    $users = new ProfileStore($base, $config);
    $drip = new DripCampaign($base, $users, $config);
    $result = $drip->runDue($client);
    echo 'OK sent=' . $result['sent'] . ' errors=' . $result['errors'] . "\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage();
}
