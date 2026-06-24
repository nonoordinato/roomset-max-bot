<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
adminRequireAuth();

$config = $ctx['config'];
$base = $ctx['base'];

header('Content-Type: application/json; charset=utf-8');

$type = (string) ($_POST['type'] ?? 'image');
if (!in_array($type, ['image', 'video', 'file', 'audio'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid type'], JSON_UNESCAPED_UNICODE);
    return;
}

if (!isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['error' => 'no file'], JSON_UNESCAPED_UNICODE);
    return;
}

$tmp = $_FILES['file']['tmp_name'];

require_once $base . '/src/MaxClient.php';

try {
    $client = new MaxClient(
        (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
        (string) $config['token']
    );
    $token = $client->uploadLocalFile($type, $tmp);
    echo json_encode(['ok' => true, 'token' => $token, 'type' => $type], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
