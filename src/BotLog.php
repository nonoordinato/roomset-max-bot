<?php
declare(strict_types=1);

/**
 * Запись в bot.log с ограничением размера файла.
 */
final class BotLog
{
    public static function maxBytesFromConfig(array $config): int
    {
        $v = (int) ($config['log_max_bytes'] ?? 5_242_880);
        if ($v <= 0) {
            return 0;
        }
        return max(262_144, min($v, 52_428_800));
    }

    public static function append(string $path, string $line, int $maxBytes = 0): void
    {
        if ($path === '') {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if ($maxBytes > 0) {
            self::rotateIfNeeded($path, $maxBytes);
        }
        @file_put_contents($path, $line, FILE_APPEND);
    }

    public static function rotateIfNeeded(string $path, int $maxBytes): void
    {
        if (!is_file($path)) {
            return;
        }
        $size = filesize($path);
        if ($size === false || $size <= $maxBytes) {
            return;
        }
        $keep = (int) round($maxBytes * 0.65);
        if ($keep < 65536) {
            $keep = 65536;
        }
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return;
        }
        if ($size > $keep) {
            fseek($fp, -$keep, SEEK_END);
        }
        $chunk = fread($fp, $keep);
        fclose($fp);
        if (!is_string($chunk) || $chunk === '') {
            return;
        }
        $firstNl = strpos($chunk, "\n");
        if ($firstNl !== false) {
            $chunk = substr($chunk, $firstNl + 1);
        }
        $header = date('c') . " [log] --- журнал обрезан (лимит {$maxBytes} байт) ---\n";
        @file_put_contents($path, $header . $chunk, LOCK_EX);
    }
}
