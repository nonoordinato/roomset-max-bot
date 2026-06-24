<?php
declare(strict_types=1);

/**
 * Список групповых чатов, где участвует бот (GET /chats).
 * Вызов: list-chats.php?key=ВАSH_INSTALL_SECRET
 * После проверки удалите или защитите файл.
 *
 * @see https://dev.max.ru/docs-api/methods/GET/chats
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

require_once $base . '/src/MaxClient.php';

header('Content-Type: text/plain; charset=utf-8');
try {
    $client = new MaxClient(
        (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
        (string) $config['token']
    );
    $r = $client->get('/chats', ['count' => 100]);
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n";
    echo "Ищите в каждом элементе `chats` поле `chat_id` (тип `group` = группа). Для групп `chat_id` обычно отрицательный — это нормально.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage();
}
