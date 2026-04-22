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

        if ($method === 'POST' && $body !== null) {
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
