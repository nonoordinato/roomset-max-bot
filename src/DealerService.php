<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/FunnelContent.php';

/**
 * Справочник дилеров, deeplink, merge воронки на дилера.
 */
final class DealerService
{
    public const DEEPLINK_CODE_MIN_LEN = 2;
    public const DEEPLINK_CODE_MAX_LEN = 10;

    /** Служебный дилер сети Room Set (импорт / головной). Не удаляется. */
    public const SLUG_NETWORK_OWNER = 'default';

    private ?PDO $pdo;
    /** @var array<string, mixed> */
    private array $config;

  /**
   * @param array<string, mixed> $config
   */
    public function __construct(?PDO $pdo, array $config)
    {
        $this->pdo = $pdo;
        $this->config = $config;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $pdo = Database::isConfigured($config) ? Database::connect($config) : null;
        if ($pdo !== null && !Database::schemaReady($pdo)) {
            $pdo = null;
        }

        return new self($pdo, $config);
    }

    public function isActive(): bool
    {
        return $this->pdo !== null;
    }

    public function multiDealerEnabled(): bool
    {
        if (!$this->isActive()) {
            return false;
        }
        if (array_key_exists('multi_dealer', $this->config) && empty($this->config['multi_dealer'])) {
            return false;
        }

        return $this->countActiveDealers() > 0;
    }

    public function countActiveDealers(): int
    {
        if ($this->pdo === null) {
            return 0;
        }
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM dealers WHERE is_active = 1');

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveForCityPicker(): array
    {
        if ($this->pdo === null) {
            return [];
        }
        $stmt = $this->pdo->query(
            'SELECT id, city_name, name FROM dealers WHERE is_active = 1 ORDER BY sort_order ASC, city_name ASC'
        );
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return $rows;
    }

    /**
     * @return array{dealer_id: int, outlet_id: int|null}|null
     */
    public function resolveDeeplink(?string $code): ?array
    {
        if ($this->pdo === null || $code === null) {
            return null;
        }
        $code = strtolower(trim($code));
        if ($code === '') {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT d.dealer_id, d.outlet_id
             FROM deeplink_codes d
             INNER JOIN dealers dl ON dl.id = d.dealer_id AND dl.is_active = 1
             WHERE LOWER(d.code) = :code'
        );
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $dealerId = (int) $row['dealer_id'];
        $outletId = isset($row['outlet_id']) ? (int) $row['outlet_id'] : null;
        if ($outletId === 0) {
            $outletId = null;
        }

        return ['dealer_id' => $dealerId, 'outlet_id' => $outletId];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $dealerId): ?array
    {
        if ($this->pdo === null || $dealerId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM dealers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $dealerId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

  /**
   * Если дилер ровно один — его id, иначе 0.
   */
    public function soleActiveDealerId(): int
    {
        if ($this->pdo === null) {
            return 0;
        }
        $stmt = $this->pdo->query('SELECT id FROM dealers WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 2');
        $rows = $stmt->fetchAll();
        if (count($rows) !== 1) {
            return 0;
        }

        return (int) $rows[0]['id'];
    }

    public function needsCityPicker(int $dealerIdOnProfile): bool
    {
        if (!$this->multiDealerEnabled() || $dealerIdOnProfile > 0) {
            return false;
        }
        if ($this->countActiveDealers() === 1) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $baseConfig
     * @return array<string, mixed>
     */
    public function mergeConfigForDealer(array $baseConfig, int $dealerId): array
    {
        $dealer = $this->findById($dealerId);
        if ($dealer === null) {
            return $baseConfig;
        }
        // Сеть Room Set: только глобальный контент («Контент ROOM SET»), без settings_json.
        if (self::isNetworkOwnerDealer($dealer)) {
            return $baseConfig;
        }
        $raw = $dealer['settings_json'] ?? null;
        if ($raw === null || $raw === '') {
            return $baseConfig;
        }
        if (is_string($raw)) {
            try {
                /** @var array<string, mixed> $settings */
                $settings = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable $e) {
                return $baseConfig;
            }
        } elseif (is_array($raw)) {
            $settings = $raw;
        } else {
            return $baseConfig;
        }
        if ($settings === []) {
            return $baseConfig;
        }

        return FunnelContent::mergeDealerOverrides($baseConfig, $settings);
    }

    /**
     * @param array<string, mixed> $baseConfig
     * Заголовок лида (`bitrix_lead_title`) — общий для всех CRM.
     * @return array<string, mixed> bitrix-поля для лида
     */
    public function bitrixConfigForDealer(int $dealerId, array $baseConfig): array
    {
        $dealer = $this->findById($dealerId);
        if ($dealer === null) {
            return [
                'bitrix24_webhook_url' => $baseConfig['bitrix24_webhook_url'] ?? '',
                'bitrix_lead_title' => $baseConfig['bitrix_lead_title'] ?? 'Лид из MAX',
                'bitrix_source_id' => $baseConfig['bitrix_source_id'] ?? '',
                'bitrix_source_description' => $baseConfig['bitrix_source_description'] ?? '',
            ];
        }
        $webhook = trim((string) ($dealer['bitrix_webhook_url'] ?? ''));
        if ($webhook === '') {
            $webhook = trim((string) ($baseConfig['bitrix24_webhook_url'] ?? ''));
        }
        $title = trim((string) ($dealer['bitrix_lead_title'] ?? ''));
        if ($title === '') {
            $title = (string) ($baseConfig['bitrix_lead_title'] ?? 'Лид из MAX');
        }
        $sourceId = trim((string) ($dealer['bitrix_source_id'] ?? ''));
        if ($sourceId === '' && array_key_exists('bitrix_source_id', $baseConfig)) {
            $sourceId = trim((string) $baseConfig['bitrix_source_id']);
        }
        $sourceDesc = trim((string) ($dealer['bitrix_source_description'] ?? ''));
        if ($sourceDesc === '' && array_key_exists('bitrix_source_description', $baseConfig)) {
            $sourceDesc = trim((string) $baseConfig['bitrix_source_description']);
        }

        return [
            'bitrix24_webhook_url' => $webhook,
            'bitrix_lead_title' => $title,
            'bitrix_source_id' => $sourceId,
            'bitrix_source_description' => $sourceDesc,
        ];
    }

    public function groupChatIdForDealer(int $dealerId): int
    {
        $dealer = $this->findById($dealerId);
        if ($dealer === null) {
            return 0;
        }

        return (int) ($dealer['max_group_chat_id'] ?? 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllDealers(): array
    {
        if ($this->pdo === null) {
            return [];
        }
        $stmt = $this->pdo->query('SELECT * FROM dealers ORDER BY sort_order ASC, city_name ASC');
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll() ?: [];
        usort($rows, static function (array $a, array $b): int {
            $aOwner = self::isNetworkOwnerDealer($a) ? 0 : 1;
            $bOwner = self::isNetworkOwnerDealer($b) ? 0 : 1;
            if ($aOwner !== $bOwner) {
                return $aOwner <=> $bOwner;
            }
            $sa = (int) ($a['sort_order'] ?? 0);
            $sb = (int) ($b['sort_order'] ?? 0);
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }

            return strcmp((string) ($a['city_name'] ?? ''), (string) ($b['city_name'] ?? ''));
        });

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $dealer
     */
    public static function isNetworkOwnerDealer(?array $dealer): bool
    {
        if ($dealer === null) {
            return false;
        }

        return trim((string) ($dealer['slug'] ?? '')) === self::SLUG_NETWORK_OWNER;
    }

    public function isNetworkOwnerDealerId(int $dealerId): bool
    {
        if ($dealerId <= 0) {
            return false;
        }

        return self::isNetworkOwnerDealer($this->findById($dealerId));
    }

    /**
     * @return array<int, int> dealer_id => количество меток
     */
    public function deeplinkCountsByDealerId(): array
    {
        if ($this->pdo === null) {
            return [];
        }
        try {
            $stmt = $this->pdo->query(
                'SELECT dealer_id, COUNT(*) AS cnt FROM deeplink_codes GROUP BY dealer_id'
            );
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) ($row['dealer_id'] ?? 0)] = (int) ($row['cnt'] ?? 0);
        }

        return $out;
    }

    /**
     * Латинский уникальный ключ дилера в БД (не показывается клиенту в боте).
     */
    public static function slugifyLabel(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return 'dealer';
        }
        if (function_exists('transliterator_transliterate')) {
            $converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        } else {
            $text = self::translitRuApprox($text);
        }
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');
        if ($text === '') {
            $text = 'dealer';
        }

        return substr($text, 0, 64);
    }

    /**
     * Логин панели: только латиница и цифры, без пробелов и знаков.
     */
    public static function loginFromName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'dealer';
        }
        if (function_exists('transliterator_transliterate')) {
            $converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
            if (is_string($converted) && $converted !== '') {
                $name = $converted;
            }
        } else {
            $name = self::translitRuApprox($name);
        }
        $name = strtolower($name);
        $name = preg_replace('/[^a-z0-9]+/', '', $name) ?? '';
        if ($name === '') {
            $name = 'dealer';
        }
        if (strlen($name) < 3) {
            $name = str_pad($name, 3, '0');
        }

        return substr($name, 0, 64);
    }

    private static function translitRuApprox(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
            'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];
        $out = '';
        $len = mb_strlen($lower, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($lower, $i, 1, 'UTF-8');
            $out .= $map[$ch] ?? $ch;
        }

        return $out;
    }

    private function ensureUniqueSlug(string $base, ?int $exceptId = null): string
    {
        $slug = substr($base, 0, 64);
        if ($this->slugIsFree($slug, $exceptId)) {
            return $slug;
        }
        for ($n = 2; $n < 5000; $n++) {
            $suffix = '-' . $n;
            $candidate = substr($base, 0, max(1, 64 - strlen($suffix))) . $suffix;
            if ($this->slugIsFree($candidate, $exceptId)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Не удалось сгенерировать уникальный код дилера');
    }

    private function slugIsFree(string $slug, ?int $exceptId): bool
    {
        if ($this->pdo === null) {
            return true;
        }
        $sql = 'SELECT id FROM dealers WHERE slug = :slug';
        $params = ['slug' => $slug];
        if ($exceptId !== null && $exceptId > 0) {
            $sql .= ' AND id != :id';
            $params['id'] = $exceptId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch() === false;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7' . substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            $digits = '7' . $digits;
        }
        if (strlen($digits) !== 11 || $digits[0] !== '7') {
            return trim($phone);
        }

        return '+7 '
            . substr($digits, 1, 3) . ' '
            . substr($digits, 4, 3) . '-'
            . substr($digits, 7, 2) . '-'
            . substr($digits, 9, 2);
    }

    public function saveDealer(?int $id, array $fields): int
    {
        if ($this->pdo === null) {
            throw new RuntimeException('База данных не подключена');
        }
        Database::migrateDealerProfileColumns($this->pdo);
        $now = time();
        $existing = ($id !== null && $id > 0) ? $this->findById($id) : null;
        $name = trim((string) ($fields['name'] ?? ''));
        $city = trim((string) ($fields['city_name'] ?? ''));
        $phone = self::normalizePhone((string) ($fields['phone'] ?? ''));
        $email = trim((string) ($fields['email'] ?? ''));
        $contactPerson = trim((string) ($fields['contact_person'] ?? ''));
        $address = trim((string) ($fields['address'] ?? ''));
        $website = trim((string) ($fields['website'] ?? ''));
        $socialGroup = trim((string) ($fields['social_group_url'] ?? ''));
        $maxProfile = trim((string) ($fields['max_profile_url'] ?? ''));
        $groupId = (int) ($fields['max_group_chat_id'] ?? 0);
        $bitrix = trim((string) ($fields['bitrix_webhook_url'] ?? ''));
        $amoWebhook = trim((string) ($fields['amo_crm_webhook_url'] ?? ''));
        $bitrixTitle = trim((string) ($fields['bitrix_lead_title'] ?? ''));
        $bitrixSourceId = trim((string) ($fields['bitrix_source_id'] ?? ''));
        $bitrixSourceDesc = trim((string) ($fields['bitrix_source_description'] ?? ''));
        if ($amoWebhook !== '' && filter_var($amoWebhook, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Укажите корректный URL вебхука amoCRM');
        }
        $touchSettings = array_key_exists('settings_json', $fields);
        $settingsJson = $touchSettings ? trim((string) $fields['settings_json']) : null;
        $isActive = !empty($fields['is_active']) ? 1 : 0;
        $sortOrder = $existing !== null ? (int) ($existing['sort_order'] ?? 0) : 0;
        if ($name === '') {
            throw new InvalidArgumentException('Укажите название');
        }
        if ($city === '') {
            throw new InvalidArgumentException('Укажите город');
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Укажите корректный email');
        }
        $slug = '';
        if ($existing !== null) {
            $slug = trim((string) ($existing['slug'] ?? ''));
        }
        if ($slug === '') {
            $base = self::slugifyLabel($name !== '' ? $name : $city);
            $slug = $this->ensureUniqueSlug($base, ($id !== null && $id > 0) ? $id : null);
        }
        if ($touchSettings) {
            if ($settingsJson !== '') {
                try {
                    json_decode($settingsJson, true, 512, JSON_THROW_ON_ERROR);
                } catch (Throwable $e) {
                    throw new InvalidArgumentException('settings_json: невалидный JSON');
                }
            } else {
                $settingsJson = null;
            }
        }
        $bind = [
            'slug' => $slug,
            'name' => $name,
            'city' => $city,
            'phone' => $phone,
            'email' => $email,
            'contact' => $contactPerson,
            'address' => $address !== '' ? $address : null,
            'website' => $website,
            'social' => $socialGroup,
            'maxprof' => $maxProfile,
            'gid' => $groupId,
            'bitrix' => $bitrix !== '' ? $bitrix : null,
            'amo' => $amoWebhook !== '' ? $amoWebhook : null,
            'btitle' => $bitrixTitle !== '' ? $bitrixTitle : null,
            'bsid' => $bitrixSourceId !== '' ? $bitrixSourceId : null,
            'bsdesc' => $bitrixSourceDesc !== '' ? $bitrixSourceDesc : null,
            'active' => $isActive,
            'sort' => $sortOrder,
            'ua' => $now,
        ];
        if ($id === null || $id <= 0) {
            $bind['settings'] = $settingsJson;
            $bind['ca'] = $now;
            $stmt = $this->pdo->prepare(
                'INSERT INTO dealers (slug, name, city_name, phone, email, contact_person, address, website,
                    social_group_url, max_profile_url, max_group_chat_id, bitrix_webhook_url, amo_crm_webhook_url,
                    bitrix_lead_title, bitrix_source_id, bitrix_source_description, settings_json,
                    is_active, sort_order, created_at, updated_at)
                 VALUES (:slug, :name, :city, :phone, :email, :contact, :address, :website, :social, :maxprof,
                    :gid, :bitrix, :amo, :btitle, :bsid, :bsdesc, :settings, :active, :sort, :ca, :ua)'
            );
            $stmt->execute($bind);

            return (int) $this->pdo->lastInsertId();
        }
        $bind['id'] = $id;
        $settingsSql = '';
        if ($touchSettings) {
            $bind['settings'] = $settingsJson;
            $settingsSql = ', settings_json = :settings';
        }
        $stmt = $this->pdo->prepare(
            'UPDATE dealers SET slug = :slug, name = :name, city_name = :city, phone = :phone, email = :email,
                contact_person = :contact, address = :address, website = :website, social_group_url = :social,
                max_profile_url = :maxprof, max_group_chat_id = :gid, bitrix_webhook_url = :bitrix,
                amo_crm_webhook_url = :amo,
                bitrix_lead_title = :btitle, bitrix_source_id = :bsid, bitrix_source_description = :bsdesc,
                is_active = :active, sort_order = :sort, updated_at = :ua'
            . $settingsSql
            . ' WHERE id = :id'
        );
        $stmt->execute($bind);

        return $id;
    }

    public function deleteDealer(int $id): void
    {
        if ($this->pdo === null || $id <= 0) {
            return;
        }
        if ($this->isNetworkOwnerDealerId($id)) {
            throw new InvalidArgumentException(
                'Дилера сети Room Set удалить нельзя — это головная запись для ваших клиентов и настроек.'
            );
        }
        require_once __DIR__ . '/DripCampaignRepository.php';
        if (DripCampaignRepository::tableReady($this->pdo)) {
            $stmt = $this->pdo->prepare('DELETE FROM drip_campaigns WHERE dealer_id = :id');
            $stmt->execute(['id' => $id]);
        }
        $stmt = $this->pdo->prepare('DELETE FROM dealers WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function updateSettingsJson(int $dealerId, array $settings): void
    {
        if ($this->pdo === null || $dealerId <= 0) {
            throw new RuntimeException('База данных не подключена');
        }
        if ($this->isNetworkOwnerDealerId($dealerId)) {
            throw new InvalidArgumentException(
                'Воронка сети Room Set редактируется только в разделе «Контент ROOM SET» → «Воронка».'
            );
        }
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('json_encode settings failed');
        }
        $stmt = $this->pdo->prepare('UPDATE dealers SET settings_json = :j, updated_at = :t WHERE id = :id');
        $stmt->execute(['j' => $json, 't' => time(), 'id' => $dealerId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDeeplinkCodes(): array
    {
        if ($this->pdo === null) {
            return [];
        }
        $stmt = $this->pdo->query(
            'SELECT code, dealer_id, outlet_id FROM deeplink_codes ORDER BY code ASC'
        );
        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDeeplinkCodesForDealer(int $dealerId): array
    {
        if ($this->pdo === null || $dealerId <= 0) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT code, dealer_id, outlet_id FROM deeplink_codes WHERE dealer_id = :id ORDER BY code ASC'
        );
        $stmt->execute(['id' => $dealerId]);
        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll();
    }

    public static function normalizeAndValidateDeeplinkCode(string $code): string
    {
        $code = strtolower(trim($code));
        if ($code === '') {
            throw new InvalidArgumentException('Укажите метку.');
        }
        $len = strlen($code);
        if ($len < self::DEEPLINK_CODE_MIN_LEN || $len > self::DEEPLINK_CODE_MAX_LEN) {
            throw new InvalidArgumentException(
                'Метка: от ' . self::DEEPLINK_CODE_MIN_LEN . ' до '
                . self::DEEPLINK_CODE_MAX_LEN . ' символов.'
            );
        }
        if (!preg_match('/^[a-z0-9._\-]+$/', $code)) {
            throw new InvalidArgumentException(
                'Метка: только латиница (a–z), цифры, точка, дефис и подчёркивание — без пробелов и кириллицы.'
            );
        }
        if (!preg_match('/[a-z]/', $code)) {
            throw new InvalidArgumentException('В метке должна быть хотя бы одна латинская буква (a–z).');
        }

        return $code;
    }

    /**
     * @return array{code: string, dealer_id: int, outlet_id: int|null}|null
     */
    public function findDeeplinkByCode(string $code): ?array
    {
        if ($this->pdo === null) {
            return null;
        }
        try {
            $code = self::normalizeAndValidateDeeplinkCode($code);
        } catch (InvalidArgumentException) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT code, dealer_id, outlet_id FROM deeplink_codes WHERE code = :code LIMIT 1'
        );
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $outletId = isset($row['outlet_id']) ? (int) $row['outlet_id'] : null;
        if ($outletId === 0) {
            $outletId = null;
        }

        return [
            'code' => (string) $row['code'],
            'dealer_id' => (int) $row['dealer_id'],
            'outlet_id' => $outletId,
        ];
    }

    public function saveDeeplinkCode(string $code, int $dealerId, ?int $outletId = null): void
    {
        if ($this->pdo === null) {
            throw new RuntimeException('База данных не подключена');
        }
        if ($dealerId <= 0) {
            throw new InvalidArgumentException('Сохраните дилера перед добавлением метки.');
        }
        $code = self::normalizeAndValidateDeeplinkCode($code);
        $existing = $this->findDeeplinkByCode($code);
        if ($existing !== null) {
            if ($existing['dealer_id'] === $dealerId) {
                throw new InvalidArgumentException('Метка «' . $code . '» уже добавлена для этого дилера.');
            }
            $owner = $this->findById($existing['dealer_id']);
            $ownerLabel = $owner !== null
                ? trim((string) ($owner['name'] ?? ''))
                : '';
            if ($ownerLabel === '' && $owner !== null) {
                $ownerLabel = trim((string) ($owner['city_name'] ?? ''));
            }
            if ($ownerLabel === '') {
                $ownerLabel = 'другой дилер';
            }
            throw new InvalidArgumentException(
                'Метка «' . $code . '» уже используется («' . $ownerLabel . '»). Придумайте другую метку.'
            );
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO deeplink_codes (code, dealer_id, outlet_id) VALUES (:code, :did, :oid)'
        );
        $stmt->execute([
            'code' => $code,
            'did' => $dealerId,
            'oid' => $outletId,
        ]);
    }

    public function deleteDeeplinkCode(string $code): void
    {
        if ($this->pdo === null) {
            return;
        }
        try {
            $code = self::normalizeAndValidateDeeplinkCode($code);
        } catch (InvalidArgumentException) {
            return;
        }
        $stmt = $this->pdo->prepare('DELETE FROM deeplink_codes WHERE code = :code');
        $stmt->execute(['code' => $code]);
    }

    public function pdo(): ?PDO
    {
        return $this->pdo;
    }
}