<?php
declare(strict_types=1);

/**
 * Создание лида через входящий вебхук Битрикс24 (crm.lead.add).
 */
final class BitrixClient
{
    /**
     * @param array<string, mixed> $fields поля лида (TITLE, NAME, COMMENTS, …)
     * @return array<string, mixed>
     */
    public function addLead(string $webhookUrl, array $fields): array
    {
        $base = rtrim(trim($webhookUrl), '/');
        if ($base === '') {
            throw new RuntimeException('bitrix24_webhook_url пуст');
        }
        if (substr($base, -5) !== '.json') {
            $base .= '/crm.lead.add.json';
        }

        $ch = curl_init($base);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }
        $payload = json_encode(['fields' => $fields], JSON_UNESCAPED_UNICODE);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => $payload,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Bitrix cURL: ' . $err);
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true) ?: [];
        if ($code < 200 || $code >= 300) {
            $msg = is_string($data['error_description'] ?? null)
                ? $data['error_description']
                : (is_string($data['error'] ?? null) ? $data['error'] : $raw);
            throw new RuntimeException('Bitrix HTTP ' . $code . ': ' . $msg);
        }
        if (isset($data['error']) && $data['error'] !== '' && $data['error'] !== null) {
            $msg = (string) ($data['error_description'] ?? $data['error']);
            throw new RuntimeException('Bitrix API: ' . $msg);
        }
        return $data;
    }
}
