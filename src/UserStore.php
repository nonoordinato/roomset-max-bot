<?php
declare(strict_types=1);

/**
 * Профили пользователей в JSON-файлах (без БД): старт, контакт, отправленные drip-шаги.
 */
final class UserStore
{
    private string $dir;

    public function __construct(string $projectRoot)
    {
        $this->dir = rtrim($projectRoot, '/\\') . '/data/users';
    }

    public function hasContact(int $userId): bool
    {
        $u = $this->load($userId);
        return $u !== null && !empty($u['contact_at']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function load(int $userId): ?array
    {
        $path = $this->path($userId);
        if (!is_readable($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return $data;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function touchStarted(int $userId): void
    {
        $u = $this->load($userId) ?? ['user_id' => $userId];
        if (empty($u['started_at'])) {
            $u['started_at'] = time();
        }
        $u['user_id'] = $userId;
        if (!isset($u['drip_sent']) || !is_array($u['drip_sent'])) {
            $u['drip_sent'] = [];
        }
        $this->save($userId, $u);
    }

    public function markContact(int $userId, ?string $name = null, ?string $phone = null): void
    {
        $u = $this->load($userId) ?? ['user_id' => $userId];
        $u['user_id'] = $userId;
        if (empty($u['started_at'])) {
            $u['started_at'] = time();
        }
        if (empty($u['contact_at'])) {
            $u['contact_at'] = time();
        }
        $name = $name !== null ? trim($name) : '';
        $phone = $phone !== null ? trim($phone) : '';
        if ($name !== '') {
            $u['contact_name'] = $name;
        }
        if ($phone !== '') {
            $u['contact_phone'] = $phone;
        }
        if (!isset($u['drip_sent']) || !is_array($u['drip_sent'])) {
            $u['drip_sent'] = [];
        }
        $this->save($userId, $u);
    }

    public function markDripSent(int $userId, string $stepId): void
    {
        $u = $this->load($userId);
        if ($u === null) {
            return;
        }
        if (!isset($u['drip_sent']) || !is_array($u['drip_sent'])) {
            $u['drip_sent'] = [];
        }
        if (!in_array($stepId, $u['drip_sent'], true)) {
            $u['drip_sent'][] = $stepId;
        }
        $this->save($userId, $u);
    }

    public function isDripDialogBlocked(int $userId): bool
    {
        $u = $this->load($userId);
        return $u !== null && !empty($u['drip_dialog_blocked']);
    }

    public function markDripDialogBlocked(int $userId, string $reason = 'dialog.suspended'): void
    {
        $u = $this->load($userId);
        if ($u === null) {
            return;
        }
        if (!empty($u['drip_dialog_blocked'])) {
            return;
        }
        $u['drip_dialog_blocked'] = true;
        $u['drip_dialog_blocked_at'] = time();
        $u['drip_dialog_blocked_reason'] = $reason;
        $this->save($userId, $u);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithContact(): array
    {
        if (!is_dir($this->dir)) {
            return [];
        }
        $out = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $path) {
            $raw = @file_get_contents($path);
            if ($raw === false) {
                continue;
            }
            try {
                /** @var array<string, mixed> $data */
                $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                continue;
            }
            if (empty($data['contact_at'])) {
                continue;
            }
            $out[] = $data;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function write(int $userId, array $data): void
    {
        $this->save($userId, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(int $userId, array $data): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Не удалось создать каталог users');
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('json_encode users failed');
        }
        if (@file_put_contents($this->path($userId), $json, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать профиль пользователя');
        }
    }

    private function path(int $userId): string
    {
        return $this->dir . '/' . $userId . '.json';
    }
}
