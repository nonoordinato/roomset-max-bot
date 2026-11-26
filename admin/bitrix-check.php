<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
adminRequireAuth();

header('Content-Type: application/json; charset=utf-8');

if (!adminCanAccessTab('dealers')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Недостаточно прав'], JSON_UNESCAPED_UNICODE);
    exit;
}

$webhook = trim((string) ($_GET['webhook'] ?? $_POST['webhook'] ?? ''));
if ($webhook === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Укажите URL вебхука'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (filter_var($webhook, FILTER_VALIDATE_URL) === false) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Некорректный URL'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!preg_match('#^https://#i', $webhook)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Для Битрикс24 нужен адрес https://…'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once $ctx['base'] . '/src/BitrixClient.php';

try {
    $client = new BitrixClient();
    $r = $client->probeWebhook($webhook);
    echo json_encode([
        'ok' => true,
        'portal' => $r['portal'],
        'user' => $r['user'],
        'id' => $r['id'],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}