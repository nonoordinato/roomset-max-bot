<?php
declare(strict_types=1);

require_once __DIR__ . '/UserStore.php';
require_once __DIR__ . '/Database.php';

/**
 * Профили пользователей: JSON (как раньше) + опционально MySQL bot_users.
 */
final class ProfileStore
{
    private UserStore $json;
    private ?PDO $pdo;
    private bool $dbReady;
    private bool $storagePrimary;
    private bool $jsonMirror;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(string $projectRoot, array $config)
    {
        $this->json = new UserStore($projectRoot);
        $pdo = Database::isConfigured($config) ? Database::connect($config) : null;
        $this->pdo = $pdo;
        $this->dbReady = $pdo !== null && Database::schemaReady($pdo);
        $db = is_array($config['database'] ?? null) ? $config['database'] : [];
        $this->storagePrimary = $this->dbReady && !empty($db['storage_primary']);
        $this->jsonMirror = !$this->storagePrimary || !array_key_exists('json_mirror', $db) || !empty($db['json_mirror']);
    }

    public function usesDatabase(): bool
    {
        return $this->dbReady;
    }

    public function pdo(): ?PDO
    {
        return $this->dbReady ? $this->pdo : null;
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
        if ($this->dbReady) {
            $fromDb = $this->loadFromDb($userId);
            if ($fromDb !== null) {
                return $fromDb;
            }
            if ($this->storagePrimary) {
                return null;
            }
        }
        $fromJson = $this->json->load($userId);
        if ($fromJson !== null && $this->dbReady) {
            $this->upsertDbFromProfile($userId, $fromJson);
        }

        return $fromJson;
    }

    public function getDealerId(int $userId): int
    {
        $u = $this->load($userId);
        if ($u === null) {
            return 0;
        }

        return max(0, (int) ($u['dealer_id'] ?? 0));
    }

    public function assignDealer(int $userId, int $dealerId, ?int $outletId = null, ?string $deeplinkCode = null): void
    {
        $u = $this->load($userId) ?? ['user_id' => $userId];
        $u['user_id'] = $userId;
        $u['dealer_id'] = $dealerId > 0 ? $dealerId : null;
        $u['outlet_id'] = $outletId !== null && $outletId > 0 ? $outletId : null;
        if ($deeplinkCode !== null && trim($deeplinkCode) !== '') {
            $u['deeplink_code'] = trim($deeplinkCode);
        }
        $this->persist($userId, $u);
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
        $this->persist($userId, $u);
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
        $this->persist($userId, $u);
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
        $this->persist($userId, $u);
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
        $this->persist($userId, $u);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithContact(): array
    {
        if ($this->dbReady) {
            $stmt = $this->pdo->query(
                'SELECT * FROM bot_users WHERE contact_at IS NOT NULL AND contact_at > 0'
            );
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $out[] = $this->rowToProfile($row);
            }

            if ($out !== [] || $this->storagePrimary) {
                return $out;
            }
        }

        return $this->json->listWithContact();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(?int $dealerId = null): array
    {
        if ($this->dbReady) {
            if ($dealerId !== null && $dealerId > 0) {
                $stmt = $this->pdo->prepare('SELECT * FROM bot_users WHERE dealer_id = :did');
                $stmt->execute(['did' => $dealerId]);
            } else {
                $stmt = $this->pdo->query('SELECT * FROM bot_users ORDER BY started_at DESC');
            }
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $out[] = $this->rowToProfile($row);
            }
            if ($out !== [] || $this->storagePrimary) {
                return $out;
            }
        }
        $all = $this->loadAllFromJson();
        if ($dealerId === null || $dealerId <= 0) {
            return $all;
        }
        $filtered = [];
        foreach ($all as $u) {
            if ((int) ($u['dealer_id'] ?? 0) === $dealerId) {
                $filtered[] = $u;
            }
        }

        return $filtered;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function persist(int $userId, array $data): void
    {
        $data['user_id'] = $userId;
        if (!isset($data['drip_sent']) || !is_array($data['drip_sent'])) {
            $data['drip_sent'] = [];
        }
        if ($this->dbReady) {
            $this->upsertDbFromProfile($userId, $data);
        }
        if (!$this->dbReady || $this->jsonMirror) {
            $this->json->write($userId, $data);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadAllFromJson(): array
    {
        $dirRef = new ReflectionClass(UserStore::class);
        $prop = $dirRef->getProperty('dir');
        $prop->setAccessible(true);
        $dir = (string) $prop->getValue($this->json);
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (glob($dir . '/*.json') ?: [] as $path) {
            $raw = @file_get_contents($path);
            if ($raw === false || $raw === '') {
                continue;
            }
            try {
                /** @var array<string, mixed> $data */
                $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                continue;
            }
            $out[] = $data;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadFromDb(int $userId): ?array
    {
        if (!$this->dbReady) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM bot_users WHERE max_user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return $this->rowToProfile($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function rowToProfile(array $row): array
    {
        $dripRaw = $row['drip_sent_json'] ?? '[]';
        $drip = [];
        if (is_string($dripRaw)) {
            try {
                $dec = json_decode($dripRaw, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($dec)) {
                    $drip = $dec;
                }
            } catch (Throwable $e) {
                $drip = [];
            }
        } elseif (is_array($dripRaw)) {
            $drip = $dripRaw;
        }
        $profile = [
            'user_id' => (int) ($row['max_user_id'] ?? 0),
            'dealer_id' => isset($row['dealer_id']) ? (int) $row['dealer_id'] : null,
            'outlet_id' => isset($row['outlet_id']) ? (int) $row['outlet_id'] : null,
            'deeplink_code' => isset($row['deeplink_code']) ? (string) $row['deeplink_code'] : null,
            'started_at' => isset($row['started_at']) ? (int) $row['started_at'] : null,
            'contact_at' => isset($row['contact_at']) ? (int) $row['contact_at'] : null,
            'contact_name' => isset($row['contact_name']) ? (string) $row['contact_name'] : null,
            'contact_phone' => isset($row['contact_phone']) ? (string) $row['contact_phone'] : null,
            'drip_sent' => $drip,
        ];
        if (!empty($row['drip_dialog_blocked'])) {
            $profile['drip_dialog_blocked'] = true;
            $profile['drip_dialog_blocked_at'] = isset($row['drip_dialog_blocked_at'])
                ? (int) $row['drip_dialog_blocked_at'] : null;
            $profile['drip_dialog_blocked_reason'] = isset($row['drip_dialog_blocked_reason'])
                ? (string) $row['drip_dialog_blocked_reason'] : null;
        }

        return $profile;
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function upsertDbFromProfile(int $userId, array $profile): void
    {
        if (!$this->dbReady) {
            return;
        }
        $drip = $profile['drip_sent'] ?? [];
        if (!is_array($drip)) {
            $drip = [];
        }
        $dripJson = json_encode($drip, JSON_UNESCAPED_UNICODE);
        if ($dripJson === false) {
            $dripJson = '[]';
        }
        $dealerId = isset($profile['dealer_id']) ? (int) $profile['dealer_id'] : null;
        if ($dealerId !== null && $dealerId <= 0) {
            $dealerId = null;
        }
        $outletId = isset($profile['outlet_id']) ? (int) $profile['outlet_id'] : null;
        if ($outletId !== null && $outletId <= 0) {
            $outletId = null;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO bot_users (max_user_id, dealer_id, outlet_id, deeplink_code, started_at, contact_at,
                contact_name, contact_phone, drip_sent_json, drip_dialog_blocked, drip_dialog_blocked_at,
                drip_dialog_blocked_reason)
             VALUES (:uid, :did, :oid, :dl, :st, :ct, :cn, :cp, :dj, :blocked, :bat, :br)
             ON DUPLICATE KEY UPDATE
                dealer_id = VALUES(dealer_id), outlet_id = VALUES(outlet_id), deeplink_code = VALUES(deeplink_code),
                started_at = COALESCE(VALUES(started_at), started_at),
                contact_at = COALESCE(VALUES(contact_at), contact_at),
                contact_name = COALESCE(VALUES(contact_name), contact_name),
                contact_phone = COALESCE(VALUES(contact_phone), contact_phone),
                drip_sent_json = VALUES(drip_sent_json),
                drip_dialog_blocked = VALUES(drip_dialog_blocked),
                drip_dialog_blocked_at = VALUES(drip_dialog_blocked_at),
                drip_dialog_blocked_reason = VALUES(drip_dialog_blocked_reason)'
        );
        $stmt->execute([
            'uid' => $userId,
            'did' => $dealerId,
            'oid' => $outletId,
            'dl' => isset($profile['deeplink_code']) ? (string) $profile['deeplink_code'] : null,
            'st' => isset($profile['started_at']) ? (int) $profile['started_at'] : null,
            'ct' => isset($profile['contact_at']) ? (int) $profile['contact_at'] : null,
            'cn' => isset($profile['contact_name']) ? (string) $profile['contact_name'] : null,
            'cp' => isset($profile['contact_phone']) ? (string) $profile['contact_phone'] : null,
            'dj' => $dripJson,
            'blocked' => !empty($profile['drip_dialog_blocked']) ? 1 : 0,
            'bat' => isset($profile['drip_dialog_blocked_at']) ? (int) $profile['drip_dialog_blocked_at'] : null,
            'br' => isset($profile['drip_dialog_blocked_reason']) ? (string) $profile['drip_dialog_blocked_reason'] : null,
        ]);
    }
}