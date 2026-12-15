<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
adminRequireAuth();

header('Content-Type: application/json; charset=utf-8');

if (!AdminAuth::isOwner()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Недостаточно прав', 'chats' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$probe = (int) ($_GET['probe'] ?? 0);
$result = adminMaxChatsForAdmin($ctx['config'], $ctx['base'], $probe);
if (empty($result['ok'])) {
    http_response_code(200);
}
echo json_encode($result, JSON_UNESCAPED_UNICODE);