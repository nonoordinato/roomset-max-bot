<?php
declare(strict_types=1);

/**
 * Режим тестирования: флаг в data/test_mode (включается в админке).
 */
final class TestMode
{
    public static function filePath(string $projectRoot): string
    {
        return rtrim($projectRoot, '/\\') . '/data/test_mode';
    }

    public static function isEnabled(string $projectRoot): bool
    {
        $path = self::filePath($projectRoot);
        if (!is_readable($path)) {
            return false;
        }
        $raw = trim((string) @file_get_contents($path));
        if ($raw === '') {
            return false;
        }
        if ($raw === '1' || strtolower($raw) === 'on' || strtolower($raw) === 'true') {
            return true;
        }
        if ($raw[0] === '{') {
            try {
                /** @var array<string, mixed> $data */
                $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                return !empty($data['enabled']);
            } catch (Throwable $e) {
                return false;
            }
        }
        return false;
    }

    public static function setEnabled(string $projectRoot, bool $enabled): void
    {
        $path = self::filePath($projectRoot);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать каталог data/');
        }
        if (!$enabled) {
            if (is_file($path)) {
                @unlink($path);
            }
            return;
        }
        if (@file_put_contents($path, "1\n", LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать data/test_mode');
        }
    }
}
