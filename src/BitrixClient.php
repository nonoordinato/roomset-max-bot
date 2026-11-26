<?php
declare(strict_types=1);

/**
 * Создание лида через входящий вебхук Битрикс24 (crm.lead.add).
 */
final class BitrixClient
{
    /**
     * Проверка входящего вебхука (profile).
     *
     * @return array{ok: true, portal: string, user: string, id: int|null}
     */
    public function probeWebhook(string $webhookUrl): array
    {
        $url = $this->profileUrl($webhookUrl);
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => '{}',
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('cURL: ' . $err);
        }
        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true) ?: [];
        if ($code < 200 || $code >= 300) {
            $msg = is_string($data['error_description'] ?? null)
                ? $data['error_description']
                : (is_string($data['error'] ?? null) ? $data['error'] : $raw);
            throw new RuntimeException('HTTP ' . $code . ': ' . $msg);
        }
        if (isset($data['error']) && $data['error'] !== '' && $data['error'] !== null) {
            $msg = (string) ($data['error_description'] ?? $data['error']);
            throw new RuntimeException('API: ' . $msg);
        }
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new RuntimeException('Некорректный ответ Битрикс24');
        }
        $name = trim((string) (($result['NAME'] ?? '') . ' ' . ($result['LAST_NAME'] ?? '')));
        $login = trim((string) ($result['EMAIL'] ?? $result['LOGIN'] ?? ''));

        return [
            'ok' => true,
            'portal' => $name !== '' ? $name : $login,
            'user' => $login,
            'id' => isset($result['ID']) ? (int) $result['ID'] : null,
        ];
    }

    private function restBaseUrl(string $webhookUrl): string
    {
        $base = rtrim(trim($webhookUrl), '/');
        if ($base === '') {
            throw new InvalidArgumentException('Укажите URL вебхука');
        }
        if (preg_match('#/[\w.]+\.json$#i', $base)) {
            $base = preg_replace('#/[\w.]+\.json$#i', '', $base);
        }

        return $base;
    }

    private function profileUrl(string $webhookUrl): string
    {
        $base = $this->restBaseUrl($webhookUrl);
        if (str_ends_with(strtolower($base), '/profile')) {
            return $base . '.json';
        }

        return $base . '/profile.json';
    }

    /**
     * @param array<string, mixed> $fields поля лида (TITLE, NAME, COMMENTS, …)
     * @return array<string, mixed>
     */
    public function addLead(string $webhookUrl, array $fields): array
    {
        $base = $this->restBaseUrl($webhookUrl);
        if (!str_ends_with(strtolower($base), 'crm.lead.add')) {
            $base .= '/crm.lead.add.json';
        } elseif (!str_ends_with(strtolower($base), '.json')) {
            $base .= '.json';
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
