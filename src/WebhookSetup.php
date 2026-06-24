<?php
declare(strict_types=1);

/**
 * Регистрация вебхука в MAX (POST /subscriptions). Общая логика для subscribe.php и админки.
 */
final class WebhookSetup
{
    /**
     * @return list<string>
     */
    public static function updateTypes(): array
    {
        return [
            'bot_started',
            'message_created',
            'message_callback',
            'bot_added',
        ];
    }

    /**
     * URL webhook.php относительно текущего HTTP-запроса (корень бота на вебе).
     */
    public static function suggestedWebhookUrl(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') {
            return '';
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = dirname($script);
        if (preg_match('#/admin$#i', $dir)) {
            $dir = dirname($dir);
        }
        $dir = rtrim($dir, '/');
        if ($dir === '.' || $dir === '/') {
            $dir = '';
        }
        return 'https://' . $host . ($dir === '' ? '' : $dir) . '/webhook.php';
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function resolveWebhookUrl(array $config, ?string $override = null): string
    {
        $override = $override !== null ? trim($override) : '';
        if ($override !== '') {
            return $override;
        }
        $fromCfg = trim((string) ($config['public_webhook_url'] ?? ''));
        if ($fromCfg !== '') {
            return $fromCfg;
        }
        return self::suggestedWebhookUrl();
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function validateWebhookSecret(array $config): ?string
    {
        $secret = (string) ($config['webhook_secret'] ?? '');
        if ($secret === '' || !preg_match('/^[a-zA-Z0-9_-]{5,256}$/', $secret)) {
            return 'webhook_secret в config.php: 5–256 символов, только [a-zA-Z0-9_-]';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function register(array $config, string $webhookUrl): array
    {
        if (strncmp($webhookUrl, 'https://', 8) !== 0) {
            throw new RuntimeException('URL вебхука должен начинаться с https://');
        }
        $secretErr = self::validateWebhookSecret($config);
        if ($secretErr !== null) {
            throw new RuntimeException($secretErr);
        }
        $token = trim((string) ($config['token'] ?? ''));
        if ($token === '') {
            throw new RuntimeException('token в config.php не задан');
        }

        require_once __DIR__ . '/MaxClient.php';
        $client = new MaxClient(
            (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
            $token
        );
        return $client->postSubscription(
            $webhookUrl,
            self::updateTypes(),
            (string) $config['webhook_secret']
        );
    }
}
