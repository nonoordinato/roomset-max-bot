<?php
declare(strict_types=1);

/**
 * Однократная регистрация webhook (и секрета) в MAX.
 * Вызов: https://ваш-домен/.../subscribe.php?key=ВАSH_INSTALL_SECRET&url=https://...
 * Удобнее: вкладка «Вебхук» в admin/ (после входа по admin_secret).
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

require_once $base . '/src/WebhookSetup.php';

$fromGet = trim((string) ($_GET['url'] ?? ''));
$webhookUrl = WebhookSetup::resolveWebhookUrl($config, $fromGet !== '' ? $fromGet : null);
$suggested = WebhookSetup::suggestedWebhookUrl();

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

header('Content-Type: text/plain; charset=utf-8');
try {
    $r = WebhookSetup::register($config, $webhookUrl);
    echo "OK\n" . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage();
}
