<?php
declare(strict_types=1);

$base = dirname(__DIR__);
$config = require $base . '/config.php';
$key = (string) ($_GET['key'] ?? ($argv[1] ?? ''));
$secret = (string) ($config['install_secret'] ?? '');
if ($secret === '' || $key === '' || !hash_equals($secret, $key)) {
    fwrite(STDERR, "forbidden\n");
    exit(1);
}

require_once $base . '/src/Database.php';
require_once $base . '/src/StorageMigration.php';

$pdo = Database::connect($config);
if ($pdo === null) {
    fwrite(STDERR, "database not configured\n");
    exit(1);
}
if (!Database::schemaReady($pdo)) {
    Database::installSchema($pdo, $base);
}
$r = StorageMigration::run($base, $config, $pdo);
echo 'OK users=' . $r['users'] . ' codes=' . $r['codes'] . ' dealer=' . $r['default_dealer_id'] . "\n";