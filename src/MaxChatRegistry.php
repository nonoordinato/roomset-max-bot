<?php
declare(strict_types=1);

/**
 * Группы MAX, где бот уже был (событие bot_added) — подсказка для админки.
 */
final class MaxChatRegistry
{
    public static function filePath(string $projectRoot): string
    {
        return rtrim($projectRoot, '/\\') . '/data/known_max_chats.json';
    }

    /**
     * @return list<array{chat_id: int, title: string, first_seen_at: int, last_seen_at: int}>
     */
    public static function load(string $projectRoot): array
    {
        $path = self::filePath($projectRoot);
        if (!is_readable($path)) {
            return [];
        }
        $raw = (string) file_get_contents($path);
        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true) ?: [];
        $chats = $data['chats'] ?? [];
        if (!is_array($chats)) {
            return [];
        }
        $out = [];
        foreach ($chats as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['chat_id'] ?? 0);
            if ($id === 0) {
                continue;
            }
            $out[] = [
                'chat_id' => $id,
                'title' => trim((string) ($row['title'] ?? '')),
                'first_seen_at' => (int) ($row['first_seen_at'] ?? 0),
                'last_seen_at' => (int) ($row['last_seen_at'] ?? 0),
            ];
        }

        return $out;
    }

    public static function remember(string $projectRoot, int $chatId, string $title = ''): void
    {
        if ($chatId === 0) {
            return;
        }
        $path = self::filePath($projectRoot);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $chats = self::load($projectRoot);
        $now = time();
        $title = trim($title);
        $updated = false;
        foreach ($chats as $i => $row) {
            if ($row['chat_id'] === $chatId) {
                if ($title !== '') {
                    $chats[$i]['title'] = $title;
                }
                $chats[$i]['last_seen_at'] = $now;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            $chats[] = [
                'chat_id' => $chatId,
                'title' => $title,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ];
        }
        $payload = json_encode(
            ['chats' => $chats, 'updated_at' => $now],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );
        if ($payload !== false) {
            @file_put_contents($path, $payload . "\n", LOCK_EX);
        }
    }

    public static function forget(string $projectRoot, int $chatId): void
    {
        if ($chatId === 0) {
            return;
        }
        $chats = self::load($projectRoot);
        $before = count($chats);
        $chats = array_values(array_filter(
            $chats,
            static fn (array $row): bool => (int) ($row['chat_id'] ?? 0) !== $chatId
        ));
        if (count($chats) === $before) {
            return;
        }
        $now = time();
        $payload = json_encode(
            ['chats' => $chats, 'updated_at' => $now],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );
        if ($payload !== false) {
            @file_put_contents(self::filePath($projectRoot), $payload . "\n", LOCK_EX);
        }
    }
}