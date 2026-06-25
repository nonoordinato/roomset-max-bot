<?php
declare(strict_types=1);

/**
 * Webhook MAX Bot API. URL укажите в POST /subscriptions
 * (https://dev.max.ru/docs-api/methods/POST/subscriptions)
 */

$base = __DIR__;
$configPath = $base . '/config.php';
if (!is_readable($configPath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'config.php not found. Copy from config.example.php';
    return;
}

/** @var array<string, mixed> $config */
$config = require $configPath;

require_once $base . '/src/MaxClient.php';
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
if ($logfile !== '') {
    $dir = dirname($logfile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $line = date('c') . ' ' . ($update['update_type'] ?? '?') . ' ' . $raw . "\n";
    @file_put_contents($logfile, $line, FILE_APPEND);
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
        @file_put_contents($logfile, date('c') . ' ERROR ' . $e->getMessage() . "\n", FILE_APPEND);
    }
}
