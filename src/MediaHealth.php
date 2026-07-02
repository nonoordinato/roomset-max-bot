<?php
declare(strict_types=1);

/**
 * Учёт медиа-кодов, которые MAX отклонил (битый токен, другой бот и т.п.).
 * Данные: data/media_health.json — для предупреждений в админке.
 */
final class MediaHealth
{
    /**
     * @param list<array{type: string, token: string}> $items
     */
    public static function record(string $projectRoot, array $items, string $error): void
    {
        if ($items === []) {
            return;
        }
        $path = self::filePath($projectRoot);
        $data = self::loadRaw($projectRoot);
        $now = time();
        foreach ($items as $item) {
            $token = trim((string) ($item['token'] ?? ''));
            if ($token === '') {
                continue;
            }
            $type = trim((string) ($item['type'] ?? 'file'));
            $prev = is_array($data['tokens'][$token] ?? null) ? $data['tokens'][$token] : [];
            $data['tokens'][$token] = [
                'type' => $type,
                'last_error' => self::shortError($error),
                'last_at' => $now,
                'count' => (int) ($prev['count'] ?? 0) + 1,
            ];
        }
        self::save($path, $data);
    }

    /**
     * Удаляет записи для кодов, которых больше нет в воронке / рассылке.
     *
     * @param list<string> $activeTokens
     */
    public static function pruneInactive(string $projectRoot, array $activeTokens): void
    {
        $active = [];
        foreach ($activeTokens as $t) {
            $t = trim($t);
            if ($t !== '') {
                $active[$t] = true;
            }
        }
        $data = self::loadRaw($projectRoot);
        if (!isset($data['tokens']) || !is_array($data['tokens'])) {
            return;
        }
        $changed = false;
        foreach (array_keys($data['tokens']) as $token) {
            if (!isset($active[$token])) {
                unset($data['tokens'][$token]);
                $changed = true;
            }
        }
        if ($changed) {
            self::save(self::filePath($projectRoot), $data);
        }
    }

    /**
     * @param list<string> $tokens
     * @return array<string, array{type: string, last_error: string, last_at: int, count: int}>
     */
    public static function brokenAmong(string $projectRoot, array $tokens): array
    {
        $data = self::loadRaw($projectRoot);
        $store = is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
        $out = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '' || !isset($store[$token]) || !is_array($store[$token])) {
                continue;
            }
            $out[$token] = $store[$token];
        }
        return $out;
    }

    /**
     * @return array{type: string, last_error: string, last_at: int, count: int}|null
     */
    public static function entryForToken(string $projectRoot, string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $broken = self::brokenAmong($projectRoot, [$token]);
        return $broken[$token] ?? null;
    }

    /**
     * @param array<string, mixed> $funnel
     * @return list<string>
     */
    public static function tokensFromFunnel(array $funnel): array
    {
        $tokens = [];
        foreach (['welcome_image_token', 'welcome_video_token', 'showroom_video_token'] as $key) {
            $t = trim((string) ($funnel[$key] ?? ''));
            if ($t !== '') {
                $tokens[] = $t;
            }
        }
        $imgs = $funnel['showroom_image_tokens'] ?? [];
        if (is_array($imgs)) {
            foreach ($imgs as $t) {
                $t = trim((string) $t);
                if ($t !== '') {
                    $tokens[] = $t;
                }
            }
        }
        $buttons = $funnel['menu_buttons'] ?? [];
        if (is_array($buttons)) {
            foreach ($buttons as $btn) {
                if (!is_array($btn)) {
                    continue;
                }
                if (($btn['reply_mode'] ?? '') === 'file') {
                    $t = trim((string) ($btn['reply_file_token'] ?? ''));
                    if ($t !== '') {
                        $tokens[] = $t;
                    }
                }
            }
        }
        return array_values(array_unique($tokens));
    }

    /**
     * @param list<array<string, mixed>> $steps
     * @return list<string>
     */
    public static function tokensFromDripSteps(array $steps): array
    {
        $tokens = [];
        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }
            $vt = trim((string) ($step['video_token'] ?? ''));
            if ($vt !== '') {
                $tokens[] = $vt;
            }
            $ft = trim((string) ($step['file_token'] ?? ''));
            if ($ft !== '') {
                $tokens[] = $ft;
            }
            $imgs = $step['image_tokens'] ?? [];
            if (is_array($imgs)) {
                foreach ($imgs as $t) {
                    $t = trim((string) $t);
                    if ($t !== '') {
                        $tokens[] = $t;
                    }
                }
            }
        }
        return array_values(array_unique($tokens));
    }

    public static function filePath(string $projectRoot): string
    {
        return rtrim($projectRoot, '/\\') . '/data/media_health.json';
    }

    /**
     * @return array{tokens: array<string, array<string, mixed>>}
     */
    private static function loadRaw(string $projectRoot): array
    {
        $path = self::filePath($projectRoot);
        if (!is_readable($path)) {
            return ['tokens' => []];
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return ['tokens' => []];
        }
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return ['tokens' => []];
        }
        if (!isset($data['tokens']) || !is_array($data['tokens'])) {
            $data['tokens'] = [];
        }
        return $data;
    }

    /**
     * @param array{tokens: array<string, array<string, mixed>>} $data
     */
    private static function save(string $path, array $data): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        @file_put_contents($path, $json, LOCK_EX);
    }

    private static function shortError(string $error): string
    {
        $error = trim($error);
        if (strlen($error) > 240) {
            return substr($error, 0, 237) . '...';
        }
        return $error;
    }
}
