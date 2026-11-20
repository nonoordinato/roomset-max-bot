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
$originalName = (string) ($_FILES['file']['name'] ?? '');

require_once $base . '/src/MaxClient.php';

try {
    $client = MaxClient::fromConfig($config);
    $token = $client->uploadLocalFile($type, $tmp, $originalName !== '' ? $originalName : null);
    echo json_encode(['ok' => true, 'token' => $token, 'type' => $type], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array_merge(['ok' => false], adminApiErrorPayload($e)), JSON_UNESCAPED_UNICODE);
}
