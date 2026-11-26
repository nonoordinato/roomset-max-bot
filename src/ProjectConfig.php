<?php
declare(strict_types=1);

/**
 * Конфиг проекта: config.php + переопределения подключения бота из data/bot_connection.json.
 */
final class ProjectConfig
{
    /** @var list<string> */
    public const CONNECTION_KEYS = [
        'token',
        'webhook_secret',
        'public_webhook_url',
        'api_base',
        'api_ssl_verify',
        'api_ca_bundle',
        'group_chat_id',
        'group_notify_on_start',
        'bitrix24_webhook_url',
        'bitrix_lead_title',
        'bitrix_source_id',
        'bitrix_source_description',
    ];

    private const OVERLAY_FILE = 'data/bot_connection.json';

    /**
     * @return array<string, mixed>
     */
    public static function load(string $base): array
    {
        $path = self::configPath($base);
        if (!is_readable($path)) {
            throw new RuntimeException('config.php not found');
        }
        /** @var array<string, mixed> $config */
        $config = require $path;
        $overlay = self::loadOverlay($base);
        if ($overlay === []) {
            return $config;
        }
        foreach (self::CONNECTION_KEYS as $key) {
            if (array_key_exists($key, $overlay)) {
                $config[$key] = $overlay[$key];
            }
        }

        return $config;
    }

    public static function configPath(string $base): string
    {
        return rtrim($base, '/\\') . '/config.php';
    }

    public static function overlayPath(string $base): string
    {
        return rtrim($base, '/\\') . '/' . self::OVERLAY_FILE;
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadOverlay(string $base): array
    {
        $path = self::overlayPath($base);
        if (!is_readable($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach (self::CONNECTION_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }

        return $out;
    }

    public static function overlayWritable(string $base): bool
    {
        $path = self::overlayPath($base);
        $dir = dirname($path);
        if (is_file($path)) {
            return is_writable($path);
        }

        return is_dir($dir) && is_writable($dir);
    }

    /**
     * @param array<string, mixed> $settings только ключи CONNECTION_KEYS
     */
    public static function saveOverlay(string $base, array $settings): void
    {
        if (!self::overlayWritable($base)) {
            throw new RuntimeException('Нет прав на запись data/bot_connection.json');
        }
        $path = self::overlayPath($base);
        $existing = self::loadOverlay($base);
        $merged = $existing;
        foreach (self::CONNECTION_KEYS as $key) {
            if (array_key_exists($key, $settings)) {
                $merged[$key] = $settings[$key];
            }
        }
        $payload = [
            'updated_at' => gmdate('c'),
        ];
        foreach (self::CONNECTION_KEYS as $key) {
            if (array_key_exists($key, $merged)) {
                $payload[$key] = $merged[$key];
            }
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать настройки подключения');
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось сохранить data/bot_connection.json');
        }
    }

    public static function caBundlePathForStorage(string $input): string
    {
        $input = trim(str_replace('\\', '/', $input));
        if ($input === '') {
            return '';
        }
        if (preg_match('#^__DIR__\s*\.\s*[\'\"]([^\'\"]+)[\'\"]#', $input, $m)) {
            return ltrim($m[1], '/');
        }
        if (preg_match('#^[A-Za-z]:/#', $input) || strncmp($input, '/', 1) === 0) {
            return $input;
        }

        return ltrim($input, '/');
    }

    /**
     * Для отображения в форме: относительный путь или как в overlay.
     */
    public static function caBundlePathForForm(array $config): string
    {
        $raw = trim((string) ($config['api_ca_bundle'] ?? ''));
        if ($raw === '') {
            return '';
        }
        if (preg_match('#^__DIR__\s*\.\s*[\'\"]([^\'\"]+)[\'\"]#', $raw, $m)) {
            return ltrim($m[1], '/');
        }

        return $raw;
    }
}