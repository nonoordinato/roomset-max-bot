<?php
declare(strict_types=1);

require_once __DIR__ . '/AdminAuth.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/FunnelContent.php';

/**
 * Импорт data/users, user_start_source, дефолтный дилер из config.
 */
final class StorageMigration
{
    /**
     * @param array<string, mixed> $config
     * @return array{users: int, codes: int, default_dealer_id: int}
     */
    public static function run(string $projectRoot, array $config, PDO $pdo): array
    {
        $defaultDealerId = self::ensureDefaultDealer($pdo, $config, $projectRoot);
        $users = self::importBotUsers($projectRoot, $pdo, $defaultDealerId);
        $codes = self::importDeeplinkCodes($projectRoot, $pdo, $defaultDealerId);
        require_once __DIR__ . '/DripCampaignRepository.php';
        Database::ensureDripCampaignsSchema($pdo, $projectRoot);
        DripCampaignRepository::importGlobalFromFileIfEmpty(
            $pdo,
            DripCampaignRepository::defaultFilePath($projectRoot)
        );
        AdminAuth::ensureOwner($pdo, $config);

        return [
            'users' => $users,
            'codes' => $codes,
            'default_dealer_id' => $defaultDealerId,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function ensureDefaultDealer(PDO $pdo, array $config, string $projectRoot): int
    {
        $stmt = $pdo->prepare('SELECT id FROM dealers WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => 'default']);
        $row = $stmt->fetch();
        if ($row !== false) {
            return (int) $row['id'];
        }
        $groupId = (int) ($config['group_chat_id'] ?? 0);
        if ($groupId === 0) {
            $path = rtrim($projectRoot, '/\\') . '/data/group_chat_id';
            if (is_readable($path)) {
                $raw = trim((string) file_get_contents($path));
                if ($raw !== '' && preg_match('/^-?\d+$/', $raw)) {
                    $groupId = (int) $raw;
                }
            }
        }
        $now = time();
        $funnelPath = FunnelContent::filePath($projectRoot);
        $settings = null;
        if (is_readable($funnelPath)) {
            $raw = (string) file_get_contents($funnelPath);
            try {
                /** @var array<string, mixed> $decoded */
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                $settings = json_encode($decoded, JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                $settings = null;
            }
        }
        $ins = $pdo->prepare(
            'INSERT INTO dealers (slug, name, city_name, max_group_chat_id, bitrix_webhook_url,
                bitrix_lead_title, bitrix_source_id, bitrix_source_description, settings_json,
                is_active, sort_order, created_at, updated_at)
             VALUES (:slug, :name, :city, :gid, :bw, :bt, :bsid, :bsd, :settings, 1, 0, :c, :u)'
        );
        $ins->execute([
            'slug' => 'default',
            'name' => 'Основной (импорт)',
            'city' => 'По умолчанию',
            'gid' => $groupId,
            'bw' => trim((string) ($config['bitrix24_webhook_url'] ?? '')) ?: null,
            'bt' => trim((string) ($config['bitrix_lead_title'] ?? '')) ?: null,
            'bsid' => trim((string) ($config['bitrix_source_id'] ?? '')) ?: null,
            'bsd' => trim((string) ($config['bitrix_source_description'] ?? '')) ?: null,
            'settings' => $settings,
            'c' => $now,
            'u' => $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

    private static function importBotUsers(string $projectRoot, PDO $pdo, int $defaultDealerId): int
    {
        $dir = rtrim($projectRoot, '/\\') . '/data/users';
        if (!is_dir($dir)) {
            return 0;
        }
        $sourceDir = rtrim($projectRoot, '/\\') . '/data/user_start_source';
        $codeToDealer = self::codeDealerMap($pdo);
        $count = 0;
        $upsert = $pdo->prepare(
            'INSERT INTO bot_users (max_user_id, dealer_id, outlet_id, deeplink_code, started_at, contact_at,
                contact_name, contact_phone, drip_sent_json, drip_dialog_blocked, drip_dialog_blocked_at,
                drip_dialog_blocked_reason)
             VALUES (:uid, :did, NULL, :dl, :st, :ct, :cn, :cp, :dj, :blocked, :bat, :br)
             ON DUPLICATE KEY UPDATE
                dealer_id = COALESCE(VALUES(dealer_id), dealer_id),
                deeplink_code = COALESCE(VALUES(deeplink_code), deeplink_code),
                started_at = COALESCE(VALUES(started_at), started_at),
                contact_at = COALESCE(VALUES(contact_at), contact_at),
                contact_name = COALESCE(VALUES(contact_name), contact_name),
                contact_phone = COALESCE(VALUES(contact_phone), contact_phone),
                drip_sent_json = VALUES(drip_sent_json),
                drip_dialog_blocked = VALUES(drip_dialog_blocked),
                drip_dialog_blocked_at = VALUES(drip_dialog_blocked_at),
                drip_dialog_blocked_reason = VALUES(drip_dialog_blocked_reason)'
        );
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
            $uid = (int) ($data['user_id'] ?? 0);
            if ($uid === 0 && preg_match('/(\d+)\.json$/', $path, $m)) {
                $uid = (int) $m[1];
            }
            if ($uid === 0) {
                continue;
            }
            $source = '';
            $srcPath = $sourceDir . '/' . $uid . '.txt';
            if (is_readable($srcPath)) {
                $source = trim((string) file_get_contents($srcPath));
            }
            $dealerId = isset($data['dealer_id']) ? (int) $data['dealer_id'] : 0;
            if ($dealerId <= 0 && $source !== '' && isset($codeToDealer[$source])) {
                $dealerId = $codeToDealer[$source];
            }
            if ($dealerId <= 0) {
                $dealerId = $defaultDealerId;
            }
            $drip = $data['drip_sent'] ?? [];
            if (!is_array($drip)) {
                $drip = [];
            }
            $dripJson = json_encode($drip, JSON_UNESCAPED_UNICODE);
            if ($dripJson === false) {
                $dripJson = '[]';
            }
            $upsert->execute([
                'uid' => $uid,
                'did' => $dealerId,
                'dl' => $source !== '' ? $source : null,
                'st' => isset($data['started_at']) ? (int) $data['started_at'] : null,
                'ct' => isset($data['contact_at']) ? (int) $data['contact_at'] : null,
                'cn' => isset($data['contact_name']) ? (string) $data['contact_name'] : null,
                'cp' => isset($data['contact_phone']) ? (string) $data['contact_phone'] : null,
                'dj' => $dripJson,
                'blocked' => !empty($data['drip_dialog_blocked']) ? 1 : 0,
                'bat' => isset($data['drip_dialog_blocked_at']) ? (int) $data['drip_dialog_blocked_at'] : null,
                'br' => isset($data['drip_dialog_blocked_reason']) ? (string) $data['drip_dialog_blocked_reason'] : null,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * @return array<string, int>
     */
    private static function codeDealerMap(PDO $pdo): array
    {
        $map = [];
        try {
            $stmt = $pdo->query('SELECT code, dealer_id FROM deeplink_codes');
            foreach ($stmt->fetchAll() as $row) {
                $map[(string) $row['code']] = (int) $row['dealer_id'];
            }
        } catch (Throwable $e) {
            return [];
        }

        return $map;
    }

    private static function importDeeplinkCodes(string $projectRoot, PDO $pdo, int $defaultDealerId): int
    {
        $dir = rtrim($projectRoot, '/\\') . '/data/user_start_source';
        if (!is_dir($dir)) {
            return 0;
        }
        $unique = [];
        foreach (glob($dir . '/*.txt') ?: [] as $path) {
            $code = trim((string) @file_get_contents($path));
            if ($code === '') {
                continue;
            }
            $unique[$code] = true;
        }
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO deeplink_codes (code, dealer_id, outlet_id) VALUES (:code, :did, NULL)'
        );
        $n = 0;
        foreach (array_keys($unique) as $code) {
            $ins->execute(['code' => $code, 'did' => $defaultDealerId]);
            if ($ins->rowCount() > 0) {
                $n++;
            }
        }

        return $n;
    }
}