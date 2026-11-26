<?php
declare(strict_types=1);

/**
 * PDO MySQL для мульти-дилера. Без Composer, shared-хостинг.
 */
final class Database
{
    private static ?PDO $pdo = null;

    /**
     * @param array<string, mixed> $config
     */
    public static function isConfigured(array $config): bool
    {
        $db = $config['database'] ?? null;
        if (!is_array($db)) {
            return false;
        }
        if (array_key_exists('enabled', $db) && empty($db['enabled'])) {
            return false;
        }
        $host = trim((string) ($db['host'] ?? ''));
        $name = trim((string) ($db['dbname'] ?? $db['database'] ?? ''));
        $user = trim((string) ($db['username'] ?? $db['user'] ?? ''));

        return $host !== '' && $name !== '' && $user !== '';
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function connect(array $config): ?PDO
    {
        if (!self::isConfigured($config)) {
            return null;
        }
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        /** @var array<string, mixed> $db */
        $db = $config['database'];
        $host = (string) $db['host'];
        $port = (int) ($db['port'] ?? 3306);
        $name = (string) ($db['dbname'] ?? $db['database']);
        $user = (string) ($db['username'] ?? $db['user']);
        $pass = (string) ($db['password'] ?? $db['pass'] ?? '');
        $charset = (string) ($db['charset'] ?? 'utf8mb4');
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        self::$pdo = new PDO($dsn, $user, $pass, $options);

        return self::$pdo;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function schemaReady(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM dealers LIMIT 1');

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function installSchema(PDO $pdo, string $projectRoot): void
    {
        $sqlDir = rtrim($projectRoot, '/\\') . '/sql';
        $files = glob($sqlDir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        if ($files === []) {
            throw new RuntimeException('Нет файлов миграции в sql/');
        }
        foreach ($files as $path) {
            self::execSqlFile($pdo, $path);
        }
        self::migrateDealerProfileColumns($pdo);
        self::ensureDripCampaignsSchema($pdo, $projectRoot);
    }

    public static function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public static function ensureDripCampaignsSchema(PDO $pdo, string $projectRoot): void
    {
        if (self::tableExists($pdo, 'drip_campaigns')) {
            return;
        }
        $path = rtrim($projectRoot, '/\\') . '/sql/002_drip_campaigns_mysql.sql';
        if (!is_readable($path)) {
            return;
        }
        self::execSqlFile($pdo, $path);
        require_once rtrim($projectRoot, '/\\') . '/src/DripCampaignRepository.php';
        DripCampaignRepository::importGlobalFromFileIfEmpty($pdo, DripCampaignRepository::defaultFilePath($projectRoot));
    }

    public static function migrateDealerProfileColumns(PDO $pdo): void
    {
        if (!self::columnExists($pdo, 'dealers', 'slug')) {
            return;
        }
        $specs = [
            'phone' => "VARCHAR(32) NOT NULL DEFAULT ''",
            'email' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'contact_person' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'address' => 'TEXT NULL',
            'website' => "VARCHAR(512) NOT NULL DEFAULT ''",
            'social_group_url' => "VARCHAR(512) NOT NULL DEFAULT ''",
            'max_profile_url' => "VARCHAR(512) NOT NULL DEFAULT ''",
            'amo_crm_webhook_url' => 'TEXT NULL',
        ];
        foreach ($specs as $col => $def) {
            if (!self::columnExists($pdo, 'dealers', $col)) {
                $pdo->exec("ALTER TABLE dealers ADD COLUMN `{$col}` {$def}");
            }
        }
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute(['t' => $table, 'c' => $column]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private static function execSqlFile(PDO $pdo, string $path): void
    {
        if (!is_readable($path)) {
            throw new RuntimeException('Не удалось прочитать ' . basename($path));
        }
        $sql = (string) file_get_contents($path);
        $parts = preg_split('/;\s*\n/', $sql) ?: [];
        foreach ($parts as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            $pdo->exec($stmt);
        }
    }
}