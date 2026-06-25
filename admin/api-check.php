<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
adminRequireAuth();

header('Content-Type: application/json; charset=utf-8');

$result = adminCheckApi($ctx['config'], $ctx['base']);
if (empty($result['ok'])) {
    http_response_code(500);
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
