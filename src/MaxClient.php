<?php
declare(strict_types=1);

/**
 * Минимальный клиент MAX Bot API для shared-хостинга (cURL, без Composer).
 * Док: https://dev.max.ru/docs-api
 */
final class MaxClient
{
    private string $apiBase;
    private string $token;

    public function __construct(string $apiBase, string $token)
    {
        $this->apiBase = rtrim($apiBase, '/');
        $this->token = $token;
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query, null);
    }

    public function postJson(string $path, array $query, ?array $body): array
    {
        return $this->request('POST', $path, $query, $body);
    }

    public function patchJson(string $path, array $query, ?array $body): array
    {
        return $this->request('PATCH', $path, $query, $body);
    }

    public function postSubscription(string $url, array $updateTypes, string $secret): array
    {
        return $this->postJson('/subscriptions', [], [
            'url' => $url,
            'update_types' => $updateTypes,
            'secret' => $secret,
        ]);
    }

    public function sendMessageToUser(int $userId, array $messageBody): array
    {
        return $this->postJson('/messages', ['user_id' => $userId], $messageBody);
    }

    public function sendMessageToChat(int $chatId, array $messageBody): array
    {
        return $this->postJson('/messages', ['chat_id' => $chatId], $messageBody);
    }

    public function answerCallback(string $callbackId, ?string $notification = null, ?array $message = null): array
    {
        $q = ['callback_id' => $callbackId];
        $body = [];
        if ($notification !== null) {
            $body['notification'] = $notification;
        }
        if ($message !== null) {
            $body['message'] = $message;
        }
        return $this->postJson('/answers', $q, $body);
    }

    public function listChats(int $count = 100, ?int $marker = null): array
    {
        $q = ['count' => $count];
        if ($marker !== null) {
            $q['marker'] = $marker;
        }
        return $this->get('/chats', $q);
    }

    /**
     * Шаг 1: POST /uploads?type=image|video|file|audio
     *
     * @return array<string, mixed>
     */
    public function createUpload(string $type): array
    {
        return $this->postJson('/uploads', ['type' => $type], null);
    }

    /**
     * Шаг 2: заливка файла на url из createUpload; возвращает token (если есть в ответе).
     */
    public function uploadBinary(string $uploadUrl, string $localPath, ?string $fallbackToken = null): string
    {
        if (!is_readable($localPath)) {
            throw new RuntimeException('Файл недоступен для чтения: ' . $localPath);
        }
        $ch = curl_init($uploadUrl);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }
        $mime = 'application/octet-stream';
        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($localPath);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }
        $file = new CURLFile($localPath, $mime, basename($localPath));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['data' => $file],
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('upload cURL: ' . $err);
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('upload HTTP ' . $code . ': ' . substr($raw, 0, 500));
        }

        $token = $this->parseTokenFromUploadResponse($raw);
        if ($token !== null && $token !== '') {
            return $token;
        }
        if ($fallbackToken !== null && $fallbackToken !== '') {
            return $fallbackToken;
        }
        throw new RuntimeException('token не найден в ответе загрузки');
    }

    /**
     * Полный цикл: createUpload + uploadBinary.
     */
    public function uploadLocalFile(string $type, string $localPath): string
    {
        $step1 = $this->createUpload($type);
        $url = (string) ($step1['url'] ?? '');
        if ($url === '') {
            throw new RuntimeException('В ответе /uploads нет url');
        }
        $preToken = isset($step1['token']) ? (string) $step1['token'] : null;
        return $this->uploadBinary($url, $localPath, $preToken);
    }

    private function parseTokenFromUploadResponse(string $raw): ?string
    {
        $trim = trim($raw);
        if ($trim === '') {
            return null;
        }
        if ($trim[0] === '{' || $trim[0] === '[') {
            try {
                /** @var array<string, mixed> $data */
                $data = json_decode($trim, true, 512, JSON_THROW_ON_ERROR);
                if (isset($data['token']) && is_string($data['token']) && $data['token'] !== '') {
                    return $data['token'];
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
        if (preg_match('/<token>([^<]+)<\/token>/i', $raw, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    private function request(string $method, string $path, array $query, ?array $body): array
    {
        $url = $this->apiBase . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        $headers = [
            'Authorization: ' . $this->token,
            'Accept: application/json',
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } else {
            $payload = null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if ($body !== null && in_array($method, ['POST', 'PATCH', 'PUT'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('cURL: ' . $err);
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if ($code < 200 || $code >= 300) {
            $msg = $data['message'] ?? $raw;
            throw new RuntimeException("MAX API HTTP $code: " . (is_string($msg) ? $msg : $raw));
        }

        return is_array($data) ? $data : [];
    }
}
