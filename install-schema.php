<?php
declare(strict_types=1);

/**
 * Установка схемы MySQL (корень сайта): install-schema.php?key=INSTALL_SECRET
 * Дублирует scripts/db_install.php — удобно, если catalog scripts/ не залит.
 */

$base = __DIR__;
$configPath = $base . '/config.php';
if (!is_readable($configPath)) {
    http_response_code(500);
    echo "config.php not found\n";
    exit(1);
}

/** @var array<string, mixed> $config */
$config = require $configPath;

$key = (string) ($_GET['key'] ?? '');
$secret = (string) ($config['install_secret'] ?? '');
if ($secret === '' || $key === '' || !hash_equals($secret, $key)) {
    http_response_code(403);
    echo "forbidden\n";
    exit(1);
}

require_once $base . '/src/Database.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = Database::connect($config);
    if ($pdo === null) {
        throw new RuntimeException('database: секция не настроена в config.php');
    }
    Database::installSchema($pdo, $base);
    echo "OK schema installed\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
}