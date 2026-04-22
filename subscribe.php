<?php
declare(strict_types=1);

/**
 * Однократная регистрация webhook (и секрета) в MAX.
 * Вызов: https://ваш-домен/.../max-bot/subscribe.php?key=ВАSH_INSTALL_SECRET&url=https://ваш-домен/.../max-bot/webhook.php
 * После успеха защитите/удалите этот файл или уберите из веб.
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
$install = (string) ($config['install_secret'] ?? '');
if ($install === '' || $key === '' || !hash_equals($install, $key)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'forbidden';
    return;
}

$host = $_SERVER['HTTP_HOST'] ?? '';
$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
// Вебхук в MAX — только https. Собираем URL на тот же хост/папку, что и subscribe.php
// (не опираемся на $_SERVER['HTTPS']: за прокси его часто нет, хотя сайт в браузере с https)
$suggested = ($host !== '')
    ? 'https://' . $host . ($dir === '' ? '' : $dir) . '/webhook.php'
    : '';
$defaultUrl = $suggested;

$fromGet = trim((string) ($_GET['url'] ?? ''));
$fromCfg = trim((string) ($config['public_webhook_url'] ?? ''));
$webhookUrl = $fromGet !== '' ? $fromGet : ($fromCfg !== '' ? $fromCfg : $suggested);
if ($webhookUrl === '' || strncmp($webhookUrl, 'https://', 8) !== 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    $hint = 'Не удалось определить URL вебхука. Добавьте вручную:' . "\n"
        . '  ?key=...&url=' . $suggested . "\n"
        . 'или в config.php: public_webhook_url';
    if ($suggested === '') {
        $hint = 'Передайте: ?key=...&url=https://домен/путь/webhook.php';
    }
    echo $hint;
    return;
}

require_once $base . '/src/MaxClient.php';

$secret = (string) ($config['webhook_secret'] ?? '');
if ($secret === '' || !preg_match('/^[a-zA-Z0-9_-]{5,256}$/', $secret)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Set webhook_secret in config (5-256 chars, [a-zA-Z0-9_-])';
    return;
}

$types = [
    'bot_started',
    'message_created',
    'message_callback',
    'bot_added', // бот добавлен в группу — можно авто-записать chat_id в data/group_chat_id
];

header('Content-Type: text/plain; charset=utf-8');
try {
    $client = new MaxClient(
        (string) ($config['api_base'] ?? 'https://platform-api.max.ru'),
        (string) $config['token']
    );
    $r = $client->postSubscription($webhookUrl, $types, $secret);
    echo "OK\n" . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage();
}
