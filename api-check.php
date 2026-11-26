<?php
declare(strict_types=1);

/**
 * Диагностика связи с MAX API (для curl/мониторинга).
 * В админке: вкладка «Подключение» → «Проверить связь с MAX».
 */
header('Content-Type: application/json; charset=utf-8');

$base = __DIR__;
require_once $base . '/src/ProjectConfig.php';
if (!is_readable(ProjectConfig::configPath($base))) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'config.php не найден'], JSON_UNESCAPED_UNICODE);
    exit;
}

/** @var array<string, mixed> $config */
$config = ProjectConfig::load($base);

$key = (string) ($_GET['key'] ?? '');
$adminSecret = (string) ($config['admin_secret'] ?? '');
if ($adminSecret === '' || !hash_equals($adminSecret, $key)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/admin/bootstrap.php';

$result = adminCheckApi($config, dirname(__FILE__));
if (empty($result['ok'])) {
    http_response_code(500);
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
