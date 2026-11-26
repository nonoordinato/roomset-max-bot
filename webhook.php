<?php
declare(strict_types=1);

/**
 * Webhook MAX Bot API. URL укажите в POST /subscriptions
 * (https://dev.max.ru/docs-api/methods/POST/subscriptions)
 */

$base = __DIR__;
require_once $base . '/src/ProjectConfig.php';
if (!is_readable(ProjectConfig::configPath($base))) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'config.php not found. Copy from config.example.php';
    return;
}

/** @var array<string, mixed> $config */
$config = ProjectConfig::load($base);

require_once $base . '/src/MaxClient.php';
require_once $base . '/src/BotLog.php';
require_once $base . '/src/FunnelContent.php';
require_once $base . '/src/BotHandler.php';

$secret = (string) ($config['webhook_secret'] ?? '');
$incoming = $_SERVER['HTTP_X_MAX_BOT_API_SECRET'] ?? '';
if ($secret !== '' && $incoming !== $secret) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'forbidden';
    return;
}

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '') {
    http_response_code(400);
    return;
}

try {
    /** @var array<string, mixed> $update */
    $update = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(400);
    return;
}

$logfile = (string) ($config['logfile'] ?? '');
$logMaxBytes = BotLog::maxBytesFromConfig($config);
if ($logfile !== '') {
    $line = date('c') . ' ' . ($update['update_type'] ?? '?') . ' ' . $raw . "\n";
    BotLog::append($logfile, $line, $logMaxBytes);
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo '{"ok":true}';

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    @ob_end_flush();
    @flush();
}

try {
    $client = MaxClient::fromConfig($config, $base);
    $config = FunnelContent::mergeConfig($config, $base);
    $handler = new BotHandler($client, $config, $base);
    $handler->handle($update);
} catch (Throwable $e) {
    if ($logfile !== '') {
        BotLog::append($logfile, date('c') . ' ERROR ' . $e->getMessage() . "\n", $logMaxBytes);
    }
}
