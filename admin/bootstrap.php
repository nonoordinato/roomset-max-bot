<?php
declare(strict_types=1);

/**
 * @return array{base: string, config: array<string, mixed>, campaign_path: string}
 */
function adminBootstrap(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $base = dirname(__DIR__);
    require_once $base . '/src/ProjectConfig.php';
    if (!is_readable(ProjectConfig::configPath($base))) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'config.php not found';
        exit;
    }

    /** @var array<string, mixed> $config */
    $config = ProjectConfig::load($base);

    require_once $base . '/src/Database.php';
    require_once $base . '/src/AdminAuth.php';

    if (isset($_GET['action']) && (string) $_GET['action'] === 'logout') {
        AdminAuth::logout();
        header('Location: index.php');
        exit;
    }

    $pdo = Database::isConfigured($config) ? Database::connect($config) : null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'login') {
        $login = (string) ($_POST['login'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if ($pdo === null || !AdminAuth::tableReady($pdo)) {
            $_SESSION['admin_login_error'] = 'База не готова. Установите схему и импортируйте данные (см. Служебное).';
        } elseif (!AdminAuth::attempt($pdo, $login, $password)) {
            $_SESSION['admin_login_error'] = 'Неверный логин или пароль.';
        }
        header('Location: index.php' . (isset($_GET['tab']) ? '?tab=' . rawurlencode((string) $_GET['tab']) : ''));
        exit;
    }

    return [
        'base' => $base,
        'config' => $config,
        'campaign_path' => $base . '/data/drip_campaign.json',
        'funnel_path' => $base . '/data/funnel.json',
        'pdo' => $pdo,
    ];
}

function adminIsAuthed(): bool
{
    require_once dirname(__DIR__) . '/src/AdminAuth.php';

    return AdminAuth::isLoggedIn();
}

/**
 * @return array{id: int, login: string, role: string, dealer_id: int|null}|null
 */
function adminCurrentUser(): ?array
{
    require_once dirname(__DIR__) . '/src/AdminAuth.php';

    return AdminAuth::current();
}

/**
 * Сообщение при неудачной попытке входа (пустая строка, если попытки не было).
 */
function adminLoginError(array $config): string
{
    if (adminIsAuthed()) {
        return '';
    }
    if (!empty($_SESSION['admin_login_error'])) {
        $msg = (string) $_SESSION['admin_login_error'];
        unset($_SESSION['admin_login_error']);

        return $msg;
    }

    return '';
}

function adminCanAccessTab(string $tab): bool
{
    $user = adminCurrentUser();
    if ($user === null) {
        return false;
    }
    if ($tab === 'settings') {
        return true;
    }
    if ($user['role'] === 'owner') {
        return true;
    }
    $dealerTabs = ['funnel', 'users', 'analytics'];

    return in_array($tab, $dealerTabs, true);
}

function adminRequireAuth(): void
{
    if (!adminIsAuthed()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'forbidden';
        exit;
    }
}

function adminRequireOwner(): void
{
    adminRequireAuth();
    $user = adminCurrentUser();
    if ($user === null || ($user['role'] ?? '') !== 'owner') {
        throw new RuntimeException('Раздел доступен только владельцу сети.');
    }
}

function adminSuggestWebhookSecret(): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';
    $len = strlen($chars);
    $out = '';
    for ($i = 0; $i < 32; $i++) {
        $out .= $chars[random_int(0, $len - 1)];
    }

    return $out;
}

/**
 * Сохранение настроек подключения (data/bot_connection.json + эффективный конфиг).
 *
 * @param array<string, mixed> $config эффективный конфиг до сохранения
 * @param array<string, mixed> $post
 */
function adminSaveBotConnectionSettings(string $base, array $config, array $post): void
{
    adminRequireOwner();
    require_once $base . '/src/ProjectConfig.php';
    require_once $base . '/src/WebhookSetup.php';

    if (!ProjectConfig::overlayWritable($base)) {
        throw new RuntimeException('Папка data/ недоступна для записи — настройки нельзя сохранить.');
    }

    $token = trim((string) ($post['bot_token'] ?? ''));
    if ($token === '') {
        $token = trim((string) ($config['token'] ?? ''));
    }
    if ($token === '') {
        throw new InvalidArgumentException('Укажите токен бота MAX.');
    }

    $webhookSecret = trim((string) ($post['bot_webhook_secret'] ?? ''));
    if ($webhookSecret === '') {
        $webhookSecret = trim((string) ($config['webhook_secret'] ?? ''));
    }
    $secretErr = WebhookSetup::validateWebhookSecret(array_merge($config, ['webhook_secret' => $webhookSecret]));
    if ($secretErr !== null) {
        throw new InvalidArgumentException($secretErr);
    }

    $publicWebhook = trim((string) ($post['public_webhook_url'] ?? ''));
    if ($publicWebhook !== '' && filter_var($publicWebhook, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('public_webhook_url: некорректный URL.');
    }
    if ($publicWebhook !== '' && strncmp($publicWebhook, 'https://', 8) !== 0) {
        throw new InvalidArgumentException('public_webhook_url должен начинаться с https://');
    }

    $apiBase = trim((string) ($post['api_base'] ?? ''));
    if ($apiBase === '') {
        $apiBase = 'https://platform-api2.max.ru';
    }
    if (filter_var($apiBase, FILTER_VALIDATE_URL) === false || strncmp($apiBase, 'https://', 8) !== 0) {
        throw new InvalidArgumentException('api_base должен быть https:// URL.');
    }
    $apiBase = rtrim($apiBase, '/');

    $caBundle = ProjectConfig::caBundlePathForStorage((string) ($post['api_ca_bundle'] ?? ''));

    $groupChatRaw = trim((string) ($post['group_chat_id'] ?? ''));
    $groupChatId = $groupChatRaw === '' ? 0 : (int) $groupChatRaw;

    $bitrixUrl = trim((string) ($post['bitrix24_webhook_url'] ?? ''));
    if ($bitrixUrl !== '' && filter_var($bitrixUrl, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('bitrix24_webhook_url: некорректный URL.');
    }
    if ($bitrixUrl !== '' && !preg_match('#^https://#i', $bitrixUrl)) {
        throw new InvalidArgumentException('bitrix24_webhook_url должен начинаться с https://');
    }

    $settings = [
        'token' => $token,
        'webhook_secret' => $webhookSecret,
        'public_webhook_url' => $publicWebhook,
        'api_base' => $apiBase,
        'api_ssl_verify' => !empty($post['api_ssl_verify']),
        'api_ca_bundle' => $caBundle,
        'group_chat_id' => $groupChatId,
        'group_notify_on_start' => !empty($post['group_notify_on_start']),
        'bitrix24_webhook_url' => $bitrixUrl,
        'bitrix_lead_title' => trim((string) ($post['bitrix_lead_title'] ?? '')),
        'bitrix_source_id' => trim((string) ($post['bitrix_source_id'] ?? '')),
        'bitrix_source_description' => trim((string) ($post['bitrix_source_description'] ?? '')),
    ];

    ProjectConfig::saveOverlay($base, $settings);
    adminBotHeaderStatusClearCache();
}

function adminBotConnectionFormDefaults(array $config, string $base): array
{
    require_once $base . '/src/ProjectConfig.php';

    return [
        'public_webhook_url' => trim((string) ($config['public_webhook_url'] ?? '')),
        'api_base' => trim((string) ($config['api_base'] ?? 'https://platform-api2.max.ru')),
        'api_ssl_verify' => !array_key_exists('api_ssl_verify', $config) || $config['api_ssl_verify'] !== false,
        'api_ca_bundle' => ProjectConfig::caBundlePathForForm($config),
        'group_chat_id' => (string) ($config['group_chat_id'] ?? '0'),
        'group_notify_on_start' => !empty($config['group_notify_on_start']),
        'token_set' => trim((string) ($config['token'] ?? '')) !== '',
        'webhook_secret_set' => trim((string) ($config['webhook_secret'] ?? '')) !== '',
        'token_masked' => adminConfigSecretLabel((string) ($config['token'] ?? '')),
        'webhook_secret_masked' => adminConfigSecretLabel((string) ($config['webhook_secret'] ?? '')),
        'overlay_saved' => is_readable(ProjectConfig::overlayPath($base)),
        'overlay_writable' => ProjectConfig::overlayWritable($base),
        'bitrix24_webhook_url' => trim((string) ($config['bitrix24_webhook_url'] ?? '')),
        'bitrix_lead_title' => trim((string) ($config['bitrix_lead_title'] ?? '')),
        'bitrix_source_id' => trim((string) ($config['bitrix_source_id'] ?? '')),
        'bitrix_source_description' => trim((string) ($config['bitrix_source_description'] ?? '')),
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function adminLoadSteps(string $path): array
{
    require_once dirname(__DIR__) . '/src/DripCampaignRepository.php';

    return DripCampaignRepository::loadStepsFromFile($path);
}

/**
 * @param list<array<string, mixed>> $steps
 */
function adminSaveSteps(string $path, array $steps): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать data/');
    }
    $json = json_encode(['steps' => $steps], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        throw new RuntimeException('json_encode failed');
    }
    if (@file_put_contents($path, $json, LOCK_EX) === false) {
        throw new RuntimeException('Не удалось записать drip_campaign.json');
    }
}

/**
 * @return list<array<string, mixed>>
 */
function adminLoadDripSteps(string $base, ?PDO $pdo, int $dealerId = 0): array
{
    require_once $base . '/src/DripCampaignRepository.php';
    if ($pdo !== null && Database::schemaReady($pdo)) {
        Database::ensureDripCampaignsSchema($pdo, $base);
        if ($dealerId > 0) {
            return DripCampaignRepository::loadStepsForEdit($pdo, $dealerId, $base);
        }

        return DripCampaignRepository::loadGlobalSteps($pdo, $base);
    }

    return adminLoadSteps($base . '/data/drip_campaign.json');
}

/**
 * @param list<array<string, mixed>> $steps
 */
function adminSaveDripSteps(string $base, ?PDO $pdo, int $dealerId, array $steps, string $filePath): void
{
    require_once $base . '/src/DripCampaignRepository.php';
    if ($pdo !== null && Database::schemaReady($pdo)) {
        Database::ensureDripCampaignsSchema($pdo, $base);
        if (!DripCampaignRepository::tableReady($pdo)) {
            throw new RuntimeException('Таблица drip_campaigns недоступна. Установите схему БД.');
        }
        DripCampaignRepository::saveSteps($pdo, $dealerId, $steps);

        return;
    }
    if ($dealerId > 0) {
        throw new RuntimeException('Рассылки дилера доступны только при подключённой БД.');
    }
    adminSaveSteps($filePath, $steps);
}

/**
 * @param array<string, mixed> $post
 * @return list<array<string, mixed>>
 */
function adminDripStepsFromPost(array $post): array
{
    $ids = $post['step_id'] ?? [];
    $days = $post['after_days'] ?? [];
    $texts = $post['text'] ?? [];
    $enabled = $post['enabled'] ?? [];
    $imageTokens = $post['image_tokens'] ?? [];
    $videoTokens = $post['video_token'] ?? [];
    $fileTokens = $post['file_token'] ?? [];
    $linkButtons = $post['link_buttons'] ?? [];
    $actionButtons = $post['action_buttons'] ?? [];
    $steps = [];
    if (is_array($ids)) {
        foreach ($ids as $i => $id) {
            $stepId = trim((string) $id);
            if ($stepId === '') {
                continue;
            }
            $imgRaw = is_array($imageTokens) ? (string) ($imageTokens[$i] ?? '') : '';
            $imgList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $imgRaw) ?: [])));
            $steps[] = [
                'id' => $stepId,
                'after_days' => max(0, (int) ($days[$i] ?? 0)),
                'enabled' => isset($enabled[$i]),
                'text' => is_array($texts) ? (string) ($texts[$i] ?? '') : '',
                'image_tokens' => $imgList,
                'video_token' => is_array($videoTokens) ? trim((string) ($videoTokens[$i] ?? '')) : '',
                'file_token' => is_array($fileTokens) ? trim((string) ($fileTokens[$i] ?? '')) : '',
                'link_buttons' => adminParseLinkButtonLines(is_array($linkButtons) ? (string) ($linkButtons[$i] ?? '') : ''),
                'action_buttons' => adminParseActionButtonLines(is_array($actionButtons) ? (string) ($actionButtons[$i] ?? '') : ''),
            ];
        }
    }
    if (isset($post['new_step_id']) && trim((string) $post['new_step_id']) !== '') {
        $newImgRaw = (string) ($post['new_image_tokens'] ?? '');
        $newImgList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $newImgRaw) ?: [])));
        $steps[] = [
            'id' => trim((string) $post['new_step_id']),
            'after_days' => max(0, (int) ($post['new_after_days'] ?? 2)),
            'enabled' => !empty($post['new_enabled']),
            'text' => (string) ($post['new_text'] ?? ''),
            'image_tokens' => $newImgList,
            'video_token' => trim((string) ($post['new_video_token'] ?? '')),
            'file_token' => trim((string) ($post['new_file_token'] ?? '')),
            'link_buttons' => adminParseLinkButtonLines((string) ($post['new_link_buttons'] ?? '')),
            'action_buttons' => adminParseActionButtonLines((string) ($post['new_action_buttons'] ?? '')),
        ];
    }

    require_once dirname(__DIR__) . '/src/DripCampaignRepository.php';

    return DripCampaignRepository::normalizeSteps($steps);
}

function adminH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminMediaUploadButton(string $type, string $targetId, string $label = ''): string
{
    $defaults = [
        'image' => 'Добавить фото',
        'video' => 'Добавить видео',
        'file' => 'Добавить файл',
    ];
    if ($label === '') {
        $label = $defaults[$type] ?? 'Добавить';
    }

    return '<button type="button" class="btn btn--sm btn--ghost js-inline-media-upload" data-upload-type="' . adminH($type)
        . '" data-target-id="' . adminH($targetId) . '">' . adminH($label) . '</button>';
}

function adminMediaFieldLabel(string $for, string $text, string $uploadType, string $targetId): void
{
    echo '<div class="media-attach-item__head">';
    echo '<span class="media-attach-item__title" id="' . adminH($for) . '-label">' . adminH($text) . '</span>';
    echo '<span class="inline-media-upload-status js-inline-media-upload-status" id="' . adminH($targetId)
        . '-upload-status" role="status" hidden aria-live="polite"></span>';
    echo adminMediaUploadButton($uploadType, $targetId);
    echo '</div>';
}

/**
 * Поле кода вложения MAX: только загрузка и удаление, без ручного ввода.
 *
 * @param 'input'|'textarea' $control
 */
function adminMediaTokenField(
    string $targetId,
    string $labelText,
    string $uploadType,
    string $name,
    string $value,
    string $control = 'input',
    int $textareaRows = 2
): void {
    $multiline = $control === 'textarea';
    echo '<section class="media-attach-item" aria-labelledby="' . adminH($targetId) . '-label">';
    adminMediaFieldLabel($targetId, $labelText, $uploadType, $targetId);
    echo '<div class="media-token-field js-media-token-field" data-target-id="' . adminH($targetId) . '"';
    echo ' data-multiline="' . ($multiline ? '1' : '0') . '">';
    if ($multiline) {
        echo '<textarea name="' . adminH($name) . '" id="' . adminH($targetId) . '" class="js-media-token-store" hidden'
            . ' rows="' . (int) $textareaRows . '">' . adminH($value) . '</textarea>';
    } else {
        echo '<input type="hidden" name="' . adminH($name) . '" id="' . adminH($targetId) . '"'
            . ' class="js-media-token-store" value="' . adminH($value) . '">';
    }
    echo '<ul class="media-token-list js-media-token-list"></ul>';
    echo '</div></section>';
}

function adminFileControl(string $id, string $name = 'file', bool $required = true, string $inputClass = 'js-upload-file'): string
{
    $req = $required ? ' required' : '';
    $reqAttr = $required ? ' data-msg-required="Выберите файл"' : '';

    return '<div class="field field--file">' .
        '<div class="file-control js-file-control" data-empty="Файл не выбран">' .
        '<input type="file" name="' . adminH($name) . '" id="' . adminH($id) . '" ' .
        'class="file-control-input ' . adminH($inputClass) . '"' . $req . $reqAttr . '>' .
        '<label class="file-control-trigger" for="' . adminH($id) . '">Выбрать файл</label>' .
        '<span class="file-control-name">Файл не выбран</span></div>' .
        '<p class="field-error" id="' . adminH($id) . '-error" hidden></p></div>';
}

function adminNavTab(string $current, string $tab, string $label, int $warnBadge = 0): string
{
    $active = $current === $tab ? ' side-nav-link--active' : '';
    $q = $tab === 'funnel' ? '?' : ('?tab=' . rawurlencode($tab));
    $badge = $warnBadge > 0
        ? ' <span class="side-nav-badge" title="Проблемные коды вложений">' . (int) $warnBadge . '</span>'
        : '';
    return '<a class="side-nav-link' . $active . '" href="' . adminH($q) . '">' . adminH($label) . $badge . '</a>';
}

function adminNavLink(string $href, string $label, bool $active): string
{
    $cls = $active ? ' side-nav-link--active' : '';

    return '<a class="side-nav-link' . $cls . '" href="' . adminH($href) . '">' . adminH($label) . '</a>';
}

/**
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function adminLoadFunnel(string $path, array $config): array
{
    require_once dirname(__DIR__) . '/src/FunnelContent.php';
    return FunnelContent::loadForAdmin($path, $config);
}

/**
 * @param array<string, mixed> $post
 */
function adminSaveFunnel(string $path, array $post): void
{
    require_once dirname(__DIR__) . '/src/FunnelContent.php';
    FunnelContent::save($path, FunnelContent::fromPost($post));
}

/**
 * @param array<string, mixed> $dealer
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function adminLoadDealerFunnelForEdit(array $dealer, string $funnelPath, array $config): array
{
    $global = adminLoadFunnel($funnelPath, $config);
    $raw = $dealer['settings_json'] ?? null;
    if ($raw === null || $raw === '') {
        return $global;
    }
    if (is_string($raw)) {
        try {
            /** @var array<string, mixed> $over */
            $over = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return $global;
        }
    } elseif (is_array($raw)) {
        $over = $raw;
    } else {
        return $global;
    }

    return array_merge($global, $over);
}

/**
 * @param array<string, mixed> $post
 */
function adminDealerFunnelFromPost(array $post): array
{
    require_once dirname(__DIR__) . '/src/FunnelContent.php';

    return FunnelContent::fromPost($post);
}

function adminFormatLogHtml(string $text): string
{
    if ($text === '') {
        return '';
    }
    $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
    $out = [];
    foreach ($lines as $line) {
        $class = 'log-line';
        $lower = strtolower($line);
        if (strpos($lower, 'error') !== false || strpos($lower, 'ошибк') !== false) {
            $class .= ' log-line--error';
        } elseif (strpos($lower, 'media fallback') !== false) {
            $class .= ' log-line--error';
        } elseif (strpos($line, '[test]') !== false) {
            $class .= ' log-line--event';
        } elseif (strpos($line, '[drip]') !== false) {
            $class .= ' log-line--drip';
        } elseif (strpos($line, '[group]') !== false) {
            $class .= ' log-line--group';
        } elseif (strpos($line, '[bot]') !== false) {
            $class .= ' log-line--bot';
        } elseif (preg_match('/bot_started|message_created|message_callback|bot_added/', $line)) {
            $class .= ' log-line--event';
        }
        $out[] = '<div class="' . $class . '">' . adminH($line) . '</div>';
    }
    return implode('', $out);
}

/**
 * @return array{error: string, title: string, hint: string}
 */
function adminApiErrorPayload(Throwable $e): array
{
    $explained = adminExplainError($e->getMessage());
    return [
        'error' => $e->getMessage(),
        'title' => $explained['title'],
        'hint' => $explained['body'],
    ];
}

/**
 * @return array{title: string, body: string, technical: string, warning: bool}
 */
function adminExplainError(string $message): array
{
    $technical = $message;
    $lower = strtolower($message);

    if (strpos($lower, 'stream:') !== false && strpos($lower, 'operation failed') !== false
        || strpos($lower, 'ssl:') !== false) {
        return [
            'title' => 'Не удалось связаться с MAX',
            'body' => 'PHP не может проверить SSL-сертификат platform-api2.max.ru (НУЦ Минцифры). '
                . 'В config.php укажите \'api_ssl_verify\' => false — соединение остаётся по HTTPS, отключается только проверка сертификата. '
                . 'На Windows и Beget это обычный обход; на проде параллельно можно поставить сертификаты НУЦ в систему.',
            'technical' => $technical,
            'warning' => false,
        ];
    }

    if (strpos($lower, 'token не найден') !== false || strpos($lower, 'token') !== false && strpos($lower, 'загрузк') !== false) {
        return [
            'title' => 'Файл залит, но код вложения не получен',
            'body' => 'MAX принял файл, но бот не смог извлечь token из ответа. Обновите src/MaxClient.php на сервере. '
                . 'Для фото token часто лежит в URL загрузки; для видео — в ответе шага /uploads. '
                . 'Попробуйте загрузить снова; если не помогло — пришлите разработчику технический текст ниже.',
            'technical' => $technical,
            'warning' => false,
        ];
    }

    if (strpos($lower, 'api_ca_bundle') !== false
        || (strpos($lower, 'не найден') !== false && strpos($lower, 'прочитать') !== false)) {
        return [
            'title' => 'Файл сертификатов не подключён',
            'body' => 'В config.php указан api_ca_bundle, но PHP на сервере не видит файл certs/ca-bundle.pem. '
                . 'Проверьте: файл залит в папку certs/ рядом с webhook.php, права 644, путь именно в config.php на сервере (не в config.example.php).',
            'technical' => $technical,
            'warning' => false,
        ];
    }

    if (strpos($lower, 'ssl certificate') !== false
        || strpos($lower, 'unable to get local issuer') !== false
        || strpos($lower, 'certificate problem') !== false) {
        return [
            'title' => 'Не удалось связаться с платформой MAX',
            'body' => 'Хостинг не доверяет SSL-сертификату platform-api2.max.ru (НУЦ Минцифры). '
                . 'Обычно помогает api_ca_bundle в config.php и файл certs/ca-bundle.pem на сервере. '
                . 'Если файл уже указан — смотрите блок диагностики ниже: PHP должен видеть файл и размер ~190 КБ.',
            'technical' => $technical,
            'warning' => false,
        ];
    }

    if (strpos($lower, 'forbidden') !== false || strpos($message, '403') !== false) {
        return [
            'title' => 'Доступ запрещён',
            'body' => 'Проверьте пароль или обратитесь к разработчику.',
            'technical' => $technical,
            'warning' => true,
        ];
    }

    return [
        'title' => 'Что-то пошло не так',
        'body' => 'Если непонятно, что делать — скопируйте технический текст ниже и отправьте разработчику.',
        'technical' => $technical,
        'warning' => false,
    ];
}

function adminRenderError(string $message): string
{
    $e = adminExplainError($message);
    $class = $e['warning'] ? 'alert--warn' : 'alert--err';
    $html = '<div class="alert ' . $class . '">';
    $html .= '<strong class="alert-title">' . adminH($e['title']) . '</strong>';
    $html .= '<p class="alert-body">' . adminH($e['body']) . '</p>';
    if ($e['technical'] !== '') {
        $html .= '<p class="alert-tech">' . adminH($e['technical']) . '</p>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function adminNormalizeWebhookUrl(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return strtolower(rtrim($url, '/'));
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
    $host = strtolower((string) $parts['host']);
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $path = (string) ($parts['path'] ?? '');
    if ($path === '') {
        $path = '/';
    }
    $path = rtrim($path, '/');
    if ($path === '') {
        $path = '/';
    }

    return $scheme . '://' . $host . $port . $path;
}

function adminWebhookUrlsMatch(string $registered, string $expected): bool
{
    $a = adminNormalizeWebhookUrl($registered);
    $b = adminNormalizeWebhookUrl($expected);
    if ($a === '' || $b === '') {
        return false;
    }

    return $a === $b;
}

/**
 * Проверка API и подписок вебхука в MAX (без кэша).
 *
 * @return array{
 *   api_ok: bool,
 *   subscriptions: list<string>,
 *   matched_url: string|null,
 *   expected_url: string,
 *   public_url: string,
 *   mode: 'matched'|'any_https'|'none'|'mismatch'|'api_error',
 *   error: string
 * }
 */
function adminBotWebhookDiagnostics(array $config, string $base): array
{
    require_once $base . '/src/WebhookSetup.php';
    $publicUrl = trim((string) ($config['public_webhook_url'] ?? ''));
    $expectedUrl = WebhookSetup::resolveWebhookUrl($config, null);
    $compareUrl = $publicUrl !== '' ? $publicUrl : $expectedUrl;

    $result = [
        'api_ok' => false,
        'bot_username' => '',
        'subscriptions' => [],
        'matched_url' => null,
        'expected_url' => $expectedUrl,
        'public_url' => $publicUrl,
        'mode' => 'api_error',
        'error' => '',
    ];

    try {
        require_once $base . '/src/MaxClient.php';
        $client = MaxClient::fromConfig($config, $base);
        $me = $client->get('/me');
        $result['api_ok'] = true;
        $result['bot_username'] = ltrim(trim((string) ($me['username'] ?? '')), '@');

        $subsPayload = $client->getSubscriptions();
        $raw = is_array($subsPayload['subscriptions'] ?? null) ? $subsPayload['subscriptions'] : [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $url = trim((string) ($row['url'] ?? ''));
            if ($url !== '' && strncmp($url, 'https://', 8) === 0) {
                $result['subscriptions'][] = $url;
            }
        }

        if ($result['subscriptions'] === []) {
            $result['mode'] = 'none';

            return $result;
        }

        foreach ($result['subscriptions'] as $url) {
            if ($compareUrl !== '' && adminWebhookUrlsMatch($url, $compareUrl)) {
                $result['matched_url'] = $url;
                $result['mode'] = 'matched';

                return $result;
            }
        }

        if ($publicUrl === '') {
            foreach ($result['subscriptions'] as $url) {
                $path = parse_url($url, PHP_URL_PATH);
                if (is_string($path) && preg_match('#/webhook\.php$#i', $path)) {
                    $result['matched_url'] = $url;
                    $result['mode'] = 'any_https';

                    return $result;
                }
            }
        }

        $result['mode'] = 'mismatch';

        return $result;
    } catch (Throwable $e) {
        $result['error'] = $e->getMessage();

        return $result;
    }
}

/**
 * @param array{
 *   api_ok: bool,
 *   subscriptions: list<string>,
 *   matched_url: string|null,
 *   expected_url: string,
 *   public_url: string,
 *   mode: string,
 *   error: string
 * } $diag
 * @return array{ok: bool, label: string, title: string}
 */
function adminBotHeaderFromDiagnostics(array $diag): array
{
    $offline = static function (string $title): array {
        return [
            'ok' => false,
            'label' => 'Бот не работает',
            'title' => $title,
        ];
    };

    if (!$diag['api_ok']) {
        $msg = $diag['error'] !== '' ? $diag['error'] : 'Неизвестная ошибка';

        return $offline('Нет связи с API MAX. ' . $msg);
    }

    if ($diag['mode'] === 'none') {
        return $offline(
            'Связь с MAX есть, но вебхук не зарегистрирован. Нажмите «Подключить бота» ниже.'
        );
    }

    if ($diag['mode'] === 'mismatch') {
        $registered = $diag['subscriptions'][0] ?? '';
        $expected = $diag['public_url'] !== '' ? $diag['public_url'] : $diag['expected_url'];
        $title = 'Связь с MAX есть. Активный вебхук: ' . $registered;
        if ($expected !== '') {
            $title .= '. Ожидается: ' . $expected;
        }
        if ($diag['public_url'] === '' && $diag['expected_url'] !== $registered) {
            $title .= '. Задайте public_webhook_url в config.php на боевой адрес — админка открыта с другого хоста.';
        }

        return $offline($title);
    }

    $activeUrl = (string) ($diag['matched_url'] ?? '');
    $title = 'Связь с MAX в порядке. События приходят на ' . $activeUrl;
    if ($diag['mode'] === 'any_https' && $diag['public_url'] === '') {
        $title .= '. Для точной проверки укажите public_webhook_url в config.php.';
    }

    return [
        'ok' => true,
        'label' => 'Бот работает',
        'title' => $title,
    ];
}

/**
 * API + вебхук для шапки и раздела «Подключение бота» (кэш ~90 с).
 *
 * @return array{
 *   header: array{ok: bool, label: string, title: string},
 *   diag: array<string, mixed>
 * }
 */
function adminBotOperationalState(array $config, string $base, bool $forceRefresh = false): array
{
    $cacheKey = 'admin_bot_operational_v3';
    if (
        !$forceRefresh
        && isset($_SESSION[$cacheKey])
        && is_array($_SESSION[$cacheKey])
        && (int) ($_SESSION[$cacheKey]['expires'] ?? 0) > time()
        && is_array($_SESSION[$cacheKey]['header'] ?? null)
        && is_array($_SESSION[$cacheKey]['diag'] ?? null)
    ) {
        return [
            'header' => $_SESSION[$cacheKey]['header'],
            'diag' => $_SESSION[$cacheKey]['diag'],
        ];
    }

    $token = trim((string) ($config['token'] ?? ''));
    if ($token === '') {
        $header = [
            'ok' => false,
            'label' => 'Бот не работает',
            'title' => 'В config.php не задан token бота.',
        ];
        $diag = [
            'api_ok' => false,
            'subscriptions' => [],
            'matched_url' => null,
            'expected_url' => '',
            'public_url' => '',
            'mode' => 'api_error',
            'error' => 'token не задан',
        ];
        $_SESSION[$cacheKey] = ['header' => $header, 'diag' => $diag, 'expires' => time() + 90];

        return ['header' => $header, 'diag' => $diag];
    }

    require_once $base . '/src/WebhookSetup.php';
    $secretErr = WebhookSetup::validateWebhookSecret($config);
    if ($secretErr !== null) {
        $header = [
            'ok' => false,
            'label' => 'Бот не работает',
            'title' => $secretErr,
        ];
        $diag = [
            'api_ok' => false,
            'subscriptions' => [],
            'matched_url' => null,
            'expected_url' => WebhookSetup::resolveWebhookUrl($config, null),
            'public_url' => trim((string) ($config['public_webhook_url'] ?? '')),
            'mode' => 'api_error',
            'error' => $secretErr,
        ];
        $_SESSION[$cacheKey] = ['header' => $header, 'diag' => $diag, 'expires' => time() + 90];

        return ['header' => $header, 'diag' => $diag];
    }

    $diag = adminBotWebhookDiagnostics($config, $base);
    $header = adminBotHeaderFromDiagnostics($diag);
    $_SESSION[$cacheKey] = ['header' => $header, 'diag' => $diag, 'expires' => time() + 90];

    return ['header' => $header, 'diag' => $diag];
}

/**
 * @return array{ok: bool, label: string, title: string}
 */
function adminBotHeaderStatus(array $config, string $base, bool $forceRefresh = false): array
{
    return adminBotOperationalState($config, $base, $forceRefresh)['header'];
}

function adminBotHeaderStatusClearCache(): void
{
    unset(
        $_SESSION['admin_bot_header_status_v1'],
        $_SESSION['admin_bot_operational_v2'],
        $_SESSION['admin_bot_operational_v3']
    );
}

function adminConfigSecretLabel(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return 'Не задан';
    }
    $len = strlen($value);
    if ($len <= 4) {
        return 'Задан (' . $len . ' симв.)';
    }

    return 'Задан (••••' . substr($value, -4) . ')';
}

/**
 * Параметры подключения бота из config.php для раздела «Подключение бота».
 *
 * @return list<array{key: string, label: string, value: string, hint: string}>
 */
function adminBotConnectionConfigRows(array $config, string $base): array
{
    require_once $base . '/src/MaxClient.php';
    $ca = MaxClient::caBundleDiagnostics($config, $base);

    $sslOn = MaxClient::sslVerifyFromConfig($config);

    $caValue = trim((string) ($config['api_ca_bundle'] ?? ''));
    if ($caValue === '') {
        $caDisplay = 'Не задан';
    } elseif ($ca['readable']) {
        $caDisplay = $ca['resolved'] !== '' ? $ca['resolved'] : $caValue;
    } else {
        $caDisplay = $caValue . ' (файл не найден или недоступен)';
    }

    $rows = [
        [
            'key' => 'token',
            'label' => 'Токен бота MAX',
            'value' => adminConfigSecretLabel((string) ($config['token'] ?? '')),
            'hint' => 'Authorization в API. Копируется из личного кабинета MAX.',
        ],
        [
            'key' => 'webhook_secret',
            'label' => 'Секрет вебхука',
            'value' => adminConfigSecretLabel((string) ($config['webhook_secret'] ?? '')),
            'hint' => 'Заголовок X-Max-Bot-Api-Secret. Должен совпадать с подпиской в MAX.',
        ],
        [
            'key' => 'public_webhook_url',
            'label' => 'Публичный URL вебхука',
            'value' => trim((string) ($config['public_webhook_url'] ?? '')) !== ''
                ? trim((string) $config['public_webhook_url'])
                : '— (берётся из адреса сайта)',
            'hint' => 'Для статуса в шапке, если админка открыта не с боевого домена.',
        ],
        [
            'key' => 'api_base',
            'label' => 'Базовый URL API',
            'value' => (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
            'hint' => 'Обычно https://platform-api2.max.ru',
        ],
        [
            'key' => 'api_ssl_verify',
            'label' => 'Проверка SSL (PHP → MAX)',
            'value' => $sslOn ? 'Включена' : 'Отключена (api_ssl_verify => false)',
            'hint' => 'На части хостингов без НУЦ Минцифры нужно false.',
        ],
        [
            'key' => 'api_ca_bundle',
            'label' => 'Файл сертификатов CA',
            'value' => $caDisplay,
            'hint' => 'Например certs/ca-minimal.pem на сервере.',
        ],
        [
            'key' => 'group_chat_id',
            'label' => 'ID группы (fallback)',
            'value' => (string) (int) ($config['group_chat_id'] ?? 0) === '0'
                ? 'Не задан'
                : (string) (int) $config['group_chat_id'],
            'hint' => 'Устаревший глобальный fallback. У дилеров — в карточке дилера.',
        ],
    ];

    return $rows;
}

/**
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function adminCheckApi(array $config, string $base): array
{
    require_once $base . '/src/MaxClient.php';
    $ca = MaxClient::caBundleDiagnostics($config, $base);
    $pem = $ca['resolved'] !== '' && is_readable($ca['resolved'])
        ? MaxClient::loadCaPemContent($ca['resolved'])
        : '';
    $certCount = $pem !== '' ? substr_count($pem, '-----BEGIN CERTIFICATE-----') : 0;
    $curlInfo = function_exists('curl_version') ? curl_version() : [];
    $baseMeta = [
        'api_base' => (string) ($config['api_base'] ?? ''),
        'api_ca_bundle' => $ca['path'],
        'api_ca_bundle_resolved' => $ca['resolved'],
        'api_ca_bundle_exists' => $ca['exists'],
        'api_ca_bundle_readable' => $ca['readable'],
        'api_ca_bundle_size' => $ca['size'],
        'api_ca_bundle_cert_count' => $certCount,
        'php_version' => PHP_VERSION,
        'curl_version' => is_array($curlInfo) ? ($curlInfo['version'] ?? '') : '',
        'ssl_version' => is_array($curlInfo) ? ($curlInfo['ssl_version'] ?? '') : '',
        'ca_blob_supported' => defined('CURLOPT_CAINFO_BLOB'),
        'api_ca_runtime' => $ca['resolved'] !== '' ? dirname($ca['resolved']) . '/.runtime-ca.pem' : '',
        'api_ssl_verify' => MaxClient::sslVerifyFromConfig($config),
    ];
    try {
        $client = MaxClient::fromConfig($config, $base);
        $me = $client->get('/me');
        return array_merge($baseMeta, [
            'ok' => true,
            'bot' => [
                'user_id' => $me['user_id'] ?? null,
                'name' => $me['name'] ?? null,
                'username' => $me['username'] ?? null,
            ],
        ]);
    } catch (Throwable $e) {
        $hint = 'Соберите certs/ca-minimal.pem (php scripts/build-ca-bundle.php) и укажите api_ca_bundle в config.php на сервере.';
        if (!$ca['configured']) {
            $hint = 'В config.php на сервере не задан api_ca_bundle — добавьте: __DIR__ . \'/certs/ca-minimal.pem\'';
        } elseif (!$ca['exists'] || !$ca['readable']) {
            $hint = 'Файл сертификатов не найден или недоступен для PHP. Залейте certs/ca-minimal.pem на сервер.';
        } elseif ($ca['readable'] && $certCount < 2) {
            $hint = 'В ca-bundle.pem не найдены PEM-сертификаты (возможно, битая кодировка при загрузке по FTP). Перезалейте файл в бинарном режиме или используйте ca-minimal.pem.';
        } elseif ($ca['readable']) {
            $hint = 'На Beget OpenSSL часто не принимает НУЦ даже с ca-minimal.pem. В config.php на сервере временно добавьте: \'api_ssl_verify\' => false, — затем снова проверьте связь. Параллельно — тикет в поддержку Beget про сертификаты Минцифры для PHP/cURL.';
        }
        return array_merge($baseMeta, [
            'ok' => false,
            'error' => $e->getMessage(),
            'hint' => $hint,
        ]);
    }
}

/**
 * @return list<int>
 */
function adminCollectKnownMaxGroupChatIds(array $config, string $base, int $probeChatId = 0): array
{
    require_once $base . '/src/MaxChatRegistry.php';
    require_once $base . '/src/DealerService.php';
    $ids = [];
    foreach (MaxChatRegistry::load($base) as $row) {
        $id = (int) ($row['chat_id'] ?? 0);
        if ($id !== 0) {
            $ids[$id] = true;
        }
    }
    $cfgId = (int) ($config['group_chat_id'] ?? 0);
    if ($cfgId !== 0) {
        $ids[$cfgId] = true;
    }
    $dealerService = DealerService::fromConfig($config);
    if ($dealerService->isActive()) {
        foreach ($dealerService->listAllDealers() as $dealer) {
            $gid = (int) ($dealer['max_group_chat_id'] ?? 0);
            if ($gid !== 0) {
                $ids[$gid] = true;
            }
        }
    }
    if ($probeChatId !== 0) {
        $ids[$probeChatId] = true;
    }

    return array_keys($ids);
}

/**
 * @param array<string, mixed> $config
 * @return array{ok: bool, chats: list<array{chat_id: int, title: string, type: string, source: string}>, error?: string, warning?: string, hint?: string}
 */
function adminMaxChatsForAdmin(array $config, string $base, int $probeChatId = 0): array
{
    require_once $base . '/src/MaxClient.php';
    require_once $base . '/src/MaxChatRegistry.php';
    $probeChatId = $probeChatId !== 0 ? $probeChatId : 0;
    /** @var array<int, array{chat_id: int, title: string, type: string, source: string}> $merged */
    $merged = [];
    foreach (MaxChatRegistry::load($base) as $row) {
        $id = (int) ($row['chat_id'] ?? 0);
        if ($id === 0) {
            continue;
        }
        $merged[$id] = [
            'chat_id' => $id,
            'title' => (string) ($row['title'] ?? ''),
            'type' => 'group',
            'source' => 'seen',
        ];
    }
    foreach (adminCollectKnownMaxGroupChatIds($config, $base, $probeChatId) as $id) {
        if (!isset($merged[$id])) {
            $merged[$id] = [
                'chat_id' => $id,
                'title' => '',
                'type' => 'group',
                'source' => 'configured',
            ];
        }
    }

    $apiErrors = [];
    $enriched = 0;
    try {
        $client = MaxClient::fromConfig($config, $base);
        foreach (array_keys($merged) as $chatId) {
            try {
                $chat = $client->getChat($chatId);
                $type = strtolower(trim((string) ($chat['type'] ?? 'chat')));
                if ($type === 'channel') {
                    unset($merged[$chatId]);
                    continue;
                }
                $title = trim((string) ($chat['title'] ?? ''));
                if ($title !== '') {
                    $merged[$chatId]['title'] = $title;
                    MaxChatRegistry::remember($base, $chatId, $title);
                }
                $status = strtolower(trim((string) ($chat['status'] ?? 'active')));
                if ($status === 'removed' || $status === 'left') {
                    MaxChatRegistry::forget($base, $chatId);
                    unset($merged[$chatId]);
                    continue;
                }
                $merged[$chatId]['type'] = $type !== '' ? $type : 'chat';
                $merged[$chatId]['source'] = 'api';
                $enriched++;
            } catch (Throwable $e) {
                $apiErrors[$chatId] = $e->getMessage();
            }
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'chats' => [], 'error' => $e->getMessage()];
    }

    $list = array_values($merged);
    usort($list, static function (array $a, array $b): int {
        $ta = $a['title'] !== '' ? $a['title'] : (string) $a['chat_id'];
        $tb = $b['title'] !== '' ? $b['title'] : (string) $b['chat_id'];

        return strcasecmp($ta, $tb);
    });
    if ($list === [] && $apiErrors !== []) {
        return [
            'ok' => false,
            'chats' => [],
            'error' => 'Не удалось получить данные ни по одной группе. ' . reset($apiErrors),
        ];
    }

    $out = ['ok' => true, 'chats' => $list];
    if ($probeChatId !== 0 && isset($apiErrors[$probeChatId])) {
        $out['warning'] = 'Проверка ID ' . $probeChatId . ': ' . $apiErrors[$probeChatId];
    } elseif ($apiErrors !== [] && $enriched === 0) {
        $out['warning'] = reset($apiErrors);
    }
    $out['hint'] = 'Новая группа появится после события MAX «бот добавлен в чат». '
        . 'Если не появилась — удалите бота из группы и добавьте снова, затем обновите список. '
        . 'Можно ввести chat_id в поле выше и нажать «Обновить» для проверки.';

    return $out;
}

/**
 * @param array<string, mixed> $step
 */
function adminStepSummaryTitle(array $step): string
{
    $id = trim((string) ($step['id'] ?? ''));
    return $id !== '' ? $id : 'Сообщение без метки';
}

function adminStepSummaryMetaDays(array $step): string
{
    $days = (int) ($step['after_days'] ?? 0);
    return 'через ' . $days . ' дн. после контакта';
}

function adminStepStatusText(bool $enabled): string
{
    return $enabled ? 'включён' : 'отключён';
}

function adminStepStatusClass(bool $enabled): string
{
    return $enabled ? 'step-status step-status--on js-step-status' : 'step-status step-status--off js-step-status';
}

/**
 * @param array<string, mixed> $funnel
 */
function adminFunnelStepEnabled(array $funnel, string $key): bool
{
    if (!array_key_exists($key, $funnel)) {
        return true;
    }
    return !empty($funnel[$key]);
}

function adminStepSummaryHead(string $title, ?bool $enabled, string $meta = ''): void
{
    echo '<span class="step-summary__row">';
    echo '<span class="step-summary__head">';
    echo '<span class="step-summary__title">' . adminH($title) . '</span>';
    if ($enabled !== null) {
        echo '<span class="' . adminStepStatusClass($enabled) . '">' . adminH(adminStepStatusText($enabled)) . '</span>';
    }
    echo '</span>';
    if ($meta !== '') {
        echo '<span class="step-summary__meta">' . adminH($meta) . '</span>';
    }
    echo '</span>';
}

function adminStepSwitch(string $name, bool $checked, string $id, string $label = 'Шаг включён'): void
{
    echo '<label class="switch-row" for="' . adminH($id) . '">';
    echo '<span class="switch">';
    echo '<input type="checkbox" class="js-step-enabled" name="' . adminH($name) . '" id="' . adminH($id) . '" value="1"';
    if ($checked) {
        echo ' checked';
    }
    echo '>';
    echo '<span class="switch__slider" aria-hidden="true"></span>';
    echo '</span>';
    echo '<span class="switch-row__label">' . adminH($label) . '</span>';
    echo '</label>';
}

function adminFlashSet(string $type, string $message): void
{
    $_SESSION['admin_flash'] = [
        'type' => $type === 'error' ? 'error' : 'ok',
        'message' => $message,
    ];
}

/**
 * @return array{type: string, message: string}|null
 */
function adminFlashTake(): ?array
{
    if (empty($_SESSION['admin_flash']) || !is_array($_SESSION['admin_flash'])) {
        return null;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    $msg = trim((string) ($flash['message'] ?? ''));
    if ($msg === '') {
        return null;
    }

    return [
        'type' => ($flash['type'] ?? '') === 'error' ? 'error' : 'ok',
        'message' => $msg,
    ];
}

function adminRedirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function adminBackLink(string $href, string $label): void
{
    echo '<p class="back-link"><a class="btn btn--ghost btn--sm back-link__btn" href="' . adminH($href) . '">';
    echo '<span class="back-link__arrow" aria-hidden="true">←</span>';
    echo '<span>' . adminH($label) . '</span>';
    echo '</a></p>';
}

function adminBackIconLink(string $href, string $ariaLabel): void
{
    echo '<a class="btn btn--ghost btn--sm btn--icon-only page-title-row__back" href="' . adminH($href) . '"';
    echo ' aria-label="' . adminH($ariaLabel) . '">';
    echo '<span class="page-title-row__back-arrow" aria-hidden="true">←</span>';
    echo '</a>';
}

function adminPageTitleRowOpen(string $href, string $ariaLabel): void
{
    echo '<div class="page-title-row">';
    adminBackIconLink($href, $ariaLabel);
}

function adminPageTitleRowClose(): void
{
    echo '</div>';
}

/**
 * @param list<array{label: string, href?: string|null}> $items
 */
function adminBreadcrumbs(array $items): void
{
    if ($items === []) {
        return;
    }
    echo '<nav class="ui-breadcrumbs" aria-label="Хлебные крошки">';
    echo '<ol class="ui-breadcrumbs__list">';
    $last = count($items) - 1;
    foreach ($items as $i => $item) {
        $label = (string) ($item['label'] ?? '');
        if ($label === '') {
            continue;
        }
        $href = isset($item['href']) ? trim((string) $item['href']) : '';
        $isCurrent = $i === $last || $href === '';
        echo '<li class="ui-breadcrumbs__item' . ($isCurrent ? ' ui-breadcrumbs__item--current' : '') . '">';
        if ($isCurrent) {
            echo '<span aria-current="page">' . adminH($label) . '</span>';
        } else {
            echo '<a class="ui-breadcrumbs__link" href="' . adminH($href) . '">' . adminH($label) . '</a>';
        }
        echo '</li>';
    }
    echo '</ol></nav>';
}

function adminIconSvg(string $name): string
{
    $common = 'class="ui-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" '
        . 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" '
        . 'aria-hidden="true" focusable="false"';
    switch ($name) {
        case 'pencil':
            return '<svg ' . $common . '>'
                . '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>'
                . '<path d="m15 5 4 4"/>'
                . '</svg>';
        case 'document-text':
            return '<svg ' . $common . '>'
                . '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/>'
                . '<path d="M14 2v6h6"/>'
                . '<path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>'
                . '</svg>';
        case 'trash':
            return '<svg ' . $common . '>'
                . '<path d="M3 6h18"/>'
                . '<path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/>'
                . '<path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'
                . '</svg>';
        case 'user':
            return '<svg ' . $common . '>'
                . '<circle cx="12" cy="8" r="4"/>'
                . '<path d="M20 21a8 8 0 0 0-16 0"/>'
                . '</svg>';
        case 'help-circle':
            return '<svg ' . $common . '>'
                . '<circle cx="12" cy="12" r="10"/>'
                . '<path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>'
                . '<path d="M12 17h.01"/>'
                . '</svg>';
        case 'copy':
            return '<svg ' . $common . '>'
                . '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/>'
                . '<path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>'
                . '</svg>';
        default:
            return '';
    }
}

function adminStatusPill(bool $active, string $onLabel = 'Включён', string $offLabel = 'Выключен'): string
{
    if ($active) {
        return '<span class="status-pill status-pill--on">'
            . '<span class="status-pill__icon" aria-hidden="true">✓</span>'
            . adminH($onLabel)
            . '</span>';
    }

    return '<span class="status-pill status-pill--off">'
        . '<span class="status-pill__icon" aria-hidden="true">✕</span>'
        . adminH($offLabel)
        . '</span>';
}

function adminToggleSwitch(string $name, bool $checked, string $id, string $label): void
{
    echo '<label class="switch-row switch-row--top" for="' . adminH($id) . '">';
    echo '<span class="switch">';
    echo '<input type="checkbox" name="' . adminH($name) . '" id="' . adminH($id) . '" value="1"';
    if ($checked) {
        echo ' checked';
    }
    echo '>';
    echo '<span class="switch__slider" aria-hidden="true"></span>';
    echo '</span>';
    echo '<span class="switch-row__label">' . adminH($label) . '</span>';
    echo '</label>';
}

/**
 * @param array<string, mixed> $step
 * @deprecated use adminStepSummaryMetaDays
 */
function adminStepSummaryMeta(array $step): string
{
    $days = (int) ($step['after_days'] ?? 0);
    $enabled = !empty($step['enabled']);
    return 'через ' . $days . ' дн. · ' . ($enabled ? 'включено' : 'выключено');
}

function adminFriendlyUploadResponse(string $raw): string
{
    $trim = trim($raw);
    if ($trim === '') {
        return '';
    }
    if ($trim[0] === '{') {
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($trim, true, 512, JSON_THROW_ON_ERROR);
            if (!empty($data['ok']) && isset($data['token'])) {
                return "Файл загружен.\n\nСкопируйте код ниже и вставьте в поле вложения у нужного сообщения в цепочке:\n\n" . (string) $data['token'];
            }
            if (isset($data['error'])) {
                return 'Не удалось загрузить: ' . (string) $data['error'];
            }
        } catch (Throwable $e) {
            // fallback to raw
        }
    }
    return $trim;
}

/**
 * @param array<string, mixed> $config
 * @return list<array<string, mixed>>
 */
function adminLoadAllUsers(string $base, array $config, ?int $dealerFilter = null): array
{
    require_once $base . '/src/ProfileStore.php';
    require_once $base . '/src/DealerService.php';
    $store = new ProfileStore($base, $config);
    $dealerService = DealerService::fromConfig($config);
    /** @var array<int, array{name: string, city_name: string, phone: string}> $dealerMeta */
    $dealerMeta = [];
    if ($dealerService->isActive()) {
        foreach ($dealerService->listAllDealers() as $d) {
            $id = (int) ($d['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $dealerMeta[$id] = [
                'name' => trim((string) ($d['name'] ?? $d['slug'] ?? '')),
                'city_name' => trim((string) ($d['city_name'] ?? '')),
                'phone' => trim((string) ($d['phone'] ?? '')),
                'slug' => trim((string) ($d['slug'] ?? '')),
            ];
        }
    }
    if ($store->usesDatabase()) {
        $rawList = $store->listAll($dealerFilter);
    } else {
        $rawList = adminLoadAllUsersFromJsonDir($base);
        if ($dealerFilter !== null && $dealerFilter > 0) {
            $rawList = array_values(array_filter(
                $rawList,
                static fn (array $u): bool => (int) ($u['dealer_id'] ?? 0) === $dealerFilter
            ));
        }
    }
    $out = [];
    foreach ($rawList as $data) {
        $uid = (int) ($data['user_id'] ?? 0);
        if ($uid === 0) {
            continue;
        }
        $data['_source'] = adminUserStartSource($base, $uid);
        $did = (int) ($data['dealer_id'] ?? 0);
        if ($did > 0 && isset($dealerMeta[$did])) {
            $meta = $dealerMeta[$did];
            $data['_dealer_name'] = $meta['name'];
            $data['_dealer_city'] = $meta['city_name'];
            $data['_dealer_phone'] = $meta['phone'];
            $data['_dealer_slug'] = $meta['slug'];
            $data['_dealer_is_network'] = $meta['slug'] === DealerService::SLUG_NETWORK_OWNER;
            $data['_dealer_label'] = $meta['city_name'] !== ''
                ? $meta['city_name']
                : ($meta['name'] !== '' ? $meta['name'] : 'дилер #' . $did);
        } else {
            $data['_dealer_name'] = '';
            $data['_dealer_city'] = '';
            $data['_dealer_phone'] = '';
            $data['_dealer_slug'] = '';
            $data['_dealer_is_network'] = false;
            $data['_dealer_label'] = $did > 0 ? 'дилер #' . $did : '';
        }
        $out[] = $data;
    }
    usort($out, static function (array $a, array $b): int {
        $ca = (int) ($a['contact_at'] ?? 0);
        $cb = (int) ($b['contact_at'] ?? 0);
        if ($ca !== $cb) {
            return $cb <=> $ca;
        }
        return ((int) ($b['started_at'] ?? 0)) <=> ((int) ($a['started_at'] ?? 0));
    });

    return $out;
}

/**
 * @return list<array<string, mixed>>
 */
function adminLoadAllUsersFromJsonDir(string $base): array
{
    $dir = $base . '/data/users';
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
        $uid = (int) ($data['user_id'] ?? 0);
        if ($uid === 0 && preg_match('/(\d+)\.json$/', $path, $m)) {
            $uid = (int) $m[1];
            $data['user_id'] = $uid;
        }
        $out[] = $data;
    }

    return $out;
}

function adminUserStartSource(string $base, int $userId): string
{
    $path = $base . '/data/user_start_source/' . $userId . '.txt';
    if (!is_readable($path)) {
        return '';
    }
    return trim((string) @file_get_contents($path));
}

/**
 * @param list<array<string, mixed>> $users
 * @return array{total: int, with_contact: int, started_only: int, drip_steps_sent: int}
 */
function adminUserStats(array $users): array
{
    $withContact = 0;
    $dripSent = 0;
    foreach ($users as $u) {
        if (!empty($u['contact_at'])) {
            $withContact++;
        }
        $ds = $u['drip_sent'] ?? [];
        if (is_array($ds)) {
            $dripSent += count($ds);
        }
    }
    $total = count($users);
    return [
        'total' => $total,
        'with_contact' => $withContact,
        'started_only' => $total - $withContact,
        'drip_steps_sent' => $dripSent,
    ];
}

/**
 * Сводка по deeplink / меткам старта.
 *
 * @param list<array<string, mixed>> $users
 * @return array{
 *     rows: list<array{label: string, total: int, with_contact: int}>,
 *     tagged: int,
 *     unique_sources: int
 * }
 */
function adminAttributionStats(array $users): array
{
    $buckets = [];
    $tagged = 0;
    foreach ($users as $u) {
        $src = trim((string) ($u['_source'] ?? ''));
        if ($src === '') {
            $label = '— без метки';
        } else {
            $tagged++;
            $label = $src;
        }
        if (!isset($buckets[$label])) {
            $buckets[$label] = ['label' => $label, 'total' => 0, 'with_contact' => 0];
        }
        $buckets[$label]['total']++;
        if (!empty($u['contact_at'])) {
            $buckets[$label]['with_contact']++;
        }
    }
    $rows = array_values($buckets);
    usort($rows, static function (array $a, array $b): int {
        if ($a['total'] !== $b['total']) {
            return $b['total'] <=> $a['total'];
        }

        return strcmp($a['label'], $b['label']);
    });
    $unique = 0;
    foreach ($rows as $row) {
        if ($row['label'] !== '— без метки') {
            $unique++;
        }
    }

    return [
        'rows' => $rows,
        'tagged' => $tagged,
        'unique_sources' => $unique,
    ];
}

function adminClientScopeFromRequest(array $query): string
{
    $scope = (string) ($query['client_scope'] ?? '');

    return in_array($scope, ['owner', 'dealer'], true) ? $scope : '';
}

/**
 * Фильтр источника из query: '' = все, '__none__' = без метки, иначе точная метка.
 */
function adminSourceFilterFromRequest(array $query): string
{
    $src = trim((string) ($query['source'] ?? ''));
    if ($src === '' || strlen($src) > 128) {
        return '';
    }

    return $src;
}

/**
 * @param list<array<string, mixed>> $users
 * @return list<string> уникальные метки (без пустых), по алфавиту
 */
function adminCollectUserSources(array $users): array
{
    $set = [];
    foreach ($users as $u) {
        $src = trim((string) ($u['_source'] ?? ''));
        if ($src !== '') {
            $set[$src] = true;
        }
    }
    $list = array_keys($set);
    natcasesort($list);

    return array_values($list);
}

/**
 * @param list<array<string, mixed>> $users
 * @return list<array<string, mixed>>
 */
function adminFilterUsersBySource(array $users, string $sourceFilter): array
{
    if ($sourceFilter === '') {
        return $users;
    }
    if ($sourceFilter === '__none__') {
        return array_values(array_filter(
            $users,
            static fn (array $u): bool => trim((string) ($u['_source'] ?? '')) === ''
        ));
    }

    return array_values(array_filter(
        $users,
        static fn (array $u): bool => trim((string) ($u['_source'] ?? '')) === $sourceFilter
    ));
}

/**
 * @param list<array<string, mixed>> $users
 * @return list<array<string, mixed>>
 */
function adminFilterUsersByClientScope(array $users, string $scope, int $dealerFilter): array
{
    if ($scope === '') {
        if ($dealerFilter > 0) {
            return array_values(array_filter(
                $users,
                static fn (array $u): bool => (int) ($u['dealer_id'] ?? 0) === $dealerFilter
            ));
        }

        return $users;
    }
    if ($scope === 'owner') {
        return array_values(array_filter(
            $users,
            static fn (array $u): bool => (int) ($u['dealer_id'] ?? 0) <= 0
        ));
    }
    if ($dealerFilter > 0) {
        return array_values(array_filter(
            $users,
            static fn (array $u): bool => (int) ($u['dealer_id'] ?? 0) === $dealerFilter
        ));
    }

    return array_values(array_filter(
        $users,
        static fn (array $u): bool => (int) ($u['dealer_id'] ?? 0) > 0
    ));
}

/**
 * @return array<string, int|string|null>
 */
function adminUsersTabUrlParams(
    string $clientScope,
    int $dealerFilter,
    int $perPage,
    ?int $page = null,
    string $sourceFilter = ''
): array {
    $params = ['tab' => 'users'];
    if ($clientScope !== '') {
        $params['client_scope'] = $clientScope;
    }
    if ($dealerFilter > 0 && ($clientScope === '' || $clientScope === 'dealer')) {
        $params['dealer_id'] = $dealerFilter;
    }
    if ($sourceFilter !== '') {
        $params['source'] = $sourceFilter;
    }
    if ($perPage !== 25) {
        $params['per_page'] = $perPage;
    }
    if ($page !== null && $page > 1) {
        $params['page'] = $page;
    }

    return $params;
}

function adminUsersPerPageFromRequest(array $query): int
{
    $allowed = [10, 25, 50, 100];
    $v = (int) ($query['per_page'] ?? 25);
    return in_array($v, $allowed, true) ? $v : 25;
}

/**
 * @param list<mixed> $items
 * @return array{
 *     items: list<mixed>,
 *     total: int,
 *     page: int,
 *     per_page: int,
 *     pages: int,
 *     from: int,
 *     to: int
 * }
 */
function adminPaginateList(array $items, int $page, int $perPage): array
{
    $total = count($items);
    $pages = max(1, (int) ceil($total / max(1, $perPage)));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;
    $slice = array_slice($items, $offset, $perPage);

    return [
        'items' => $slice,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'pages' => $pages,
        'from' => $total === 0 ? 0 : $offset + 1,
        'to' => min($offset + $perPage, $total),
    ];
}

/**
 * @param array<string, int|string|null> $extra
 */
function adminBuildUsersTabUrl(array $extra = []): string
{
    $q = [];
    foreach ($extra as $k => $v) {
        if ($v === null || $v === '' || $v === 0) {
            continue;
        }
        $q[$k] = $v;
    }
    if (!isset($q['tab'])) {
        $q['tab'] = 'users';
    }

    return '?' . http_build_query($q);
}

/**
 * @param array{total: int, page: int, per_page: int, pages: int, from: int, to: int} $pg
 */
function adminRenderListPagination(
    array $pg,
    int $dealerFilter,
    string $tab = 'users',
    string $clientScope = '',
    string $sourceFilter = ''
): void {
    if ($pg['total'] <= 0) {
        return;
    }
    $perPage = (int) $pg['per_page'];
    $page = (int) $pg['page'];
    $pages = (int) $pg['pages'];

    echo '<nav class="list-pagination" aria-label="Страницы списка">';
    echo '<p class="list-pagination__summary">';
    echo 'Показано <strong>' . (int) $pg['from'] . '–' . (int) $pg['to'] . '</strong> из <strong>'
        . (int) $pg['total'] . '</strong>';
    echo '</p>';

    echo '<form class="list-pagination__per-page" method="get">';
    foreach (adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, null, $sourceFilter) as $k => $v) {
        echo '<input type="hidden" name="' . adminH((string) $k) . '" value="' . adminH((string) $v) . '">';
    }
    echo '<label class="list-pagination__per-page-label" for="users_per_page">На странице</label>';
    echo '<select name="per_page" id="users_per_page" class="ui-select--compact" onchange="this.form.submit()">';
    foreach ([10, 25, 50, 100] as $n) {
        echo '<option value="' . $n . '"' . ($perPage === $n ? ' selected' : '') . '>' . $n . '</option>';
    }
    echo '</select></form>';

    if ($pages > 1) {
        echo '<div class="list-pagination__pages">';
        $prev = $page > 1 ? $page - 1 : null;
        $next = $page < $pages ? $page + 1 : null;
        if ($prev !== null) {
            echo '<a class="btn btn--ghost btn--sm" href="'
                . adminH(adminBuildUsersTabUrl(adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, $prev, $sourceFilter)))
                . '">Назад</a>';
        }
        $window = 2;
        $start = max(1, $page - $window);
        $end = min($pages, $page + $window);
        if ($start > 1) {
            echo '<a class="btn btn--ghost btn--sm list-pagination__page" href="'
                . adminH(adminBuildUsersTabUrl(adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, 1, $sourceFilter)))
                . '">1</a>';
            if ($start > 2) {
                echo '<span class="list-pagination__gap" aria-hidden="true">…</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            if ($i === $page) {
                echo '<span class="list-pagination__page list-pagination__page--current" aria-current="page">'
                    . $i . '</span>';
            } else {
                echo '<a class="btn btn--ghost btn--sm list-pagination__page" href="'
                    . adminH(adminBuildUsersTabUrl(adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, $i, $sourceFilter)))
                    . '">' . $i . '</a>';
            }
        }
        if ($end < $pages) {
            if ($end < $pages - 1) {
                echo '<span class="list-pagination__gap" aria-hidden="true">…</span>';
            }
            echo '<a class="btn btn--ghost btn--sm list-pagination__page" href="'
                . adminH(adminBuildUsersTabUrl(adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, $pages, $sourceFilter)))
                . '">' . $pages . '</a>';
        }
        if ($next !== null) {
            echo '<a class="btn btn--ghost btn--sm" href="'
                . adminH(adminBuildUsersTabUrl(adminUsersTabUrlParams($clientScope, $dealerFilter, $perPage, $next, $sourceFilter)))
                . '">Вперёд</a>';
        }
        echo '</div>';
    }
    echo '</nav>';
}

/**
 * Читает хвост журнала (для подсчёта ошибок по клиентам без загрузки всего файла).
 */
function adminReadLogTailBytes(string $path, int $maxBytes = 4_194_304): string
{
    if ($maxBytes < 65536) {
        $maxBytes = 65536;
    }
    if (!is_readable($path)) {
        return '';
    }
    $size = filesize($path);
    if ($size === false || $size === 0) {
        return '';
    }
    if ($size <= $maxBytes) {
        $all = @file_get_contents($path);

        return is_string($all) ? $all : '';
    }
    $fp = @fopen($path, 'rb');
    if ($fp === false) {
        return '';
    }
    fseek($fp, -$maxBytes, SEEK_END);
    $chunk = fread($fp, $maxBytes);
    fclose($fp);
    if (!is_string($chunk) || $chunk === '') {
        return '';
    }
    $firstNl = strpos($chunk, "\n");
    if ($firstNl !== false) {
        $chunk = substr($chunk, $firstNl + 1);
    }

    return $chunk;
}

function adminLogLineUserId(string $line): int
{
    if (preg_match('/user_id=(\d+)/', $line, $m)) {
        return (int) $m[1];
    }
    if (preg_match('/\buser=(\d+)\b/', $line, $m)) {
        return (int) $m[1];
    }

    return 0;
}

function adminLogLineIsUserError(string $line): bool
{
    $lower = mb_strtolower($line, 'UTF-8');
    if (str_contains($line, 'drip sent user=')) {
        return false;
    }
    if (str_contains($line, '[drip-cta]') && !str_contains($lower, 'error') && !str_contains($line, 'не отправлен')) {
        return false;
    }
    if (str_contains($lower, 'drip error user=')) {
        return true;
    }
    if (str_contains($lower, 'bitrix error user_id=')) {
        return true;
    }
    if (str_contains($line, 'Сообщение после контакта user_id=')) {
        return true;
    }
    if (str_contains($lower, 'drip blocked user=')) {
        return true;
    }
    if (str_contains($line, 'не отправлен') && adminLogLineUserId($line) > 0) {
        return true;
    }
    if (adminLogLineUserId($line) > 0 && (str_contains($lower, 'error') || str_contains($lower, 'ошибк'))) {
        return true;
    }

    return false;
}

/**
 * Количество строк об ошибках по user_id в хвосте bot.log (не полная история, если журнал длинный).
 *
 * @return array<int, int>
 */
function adminUserErrorCountsFromLog(string $logPath): array
{
    $text = adminReadLogTailBytes($logPath);
    if ($text === '') {
        return [];
    }
    /** @var array<int, int> $counts */
    $counts = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
        if ($line === '' || !adminLogLineIsUserError($line)) {
            continue;
        }
        $uid = adminLogLineUserId($line);
        if ($uid <= 0) {
            continue;
        }
        $counts[$uid] = ($counts[$uid] ?? 0) + 1;
    }

    return $counts;
}

/**
 * @param array<string, mixed> $users
 * @param array<int, int> $errorCounts
 */
function adminMergeUserLogErrorCounts(array $users, array $errorCounts): array
{
    foreach ($users as $i => $u) {
        $uid = (int) ($u['user_id'] ?? 0);
        $users[$i]['_log_error_count'] = $uid > 0 ? (int) ($errorCounts[$uid] ?? 0) : 0;
    }

    return $users;
}

function adminFormatClientCell(array $u): string
{
    $id = (int) ($u['user_id'] ?? 0);
    $name = trim((string) ($u['contact_name'] ?? ''));
    $phone = trim((string) ($u['contact_phone'] ?? ''));
    $logErrors = (int) ($u['_log_error_count'] ?? 0);
    $hasContact = (int) ($u['contact_at'] ?? 0) > 0;
    $idAlert = !$hasContact || $logErrors > 0;
    $idClass = 'client-cell__id' . ($idAlert ? ' client-cell__id--alert' : '');
    $html = '<div class="client-cell">';
    $html .= '<span class="client-cell__id-row">';
    $html .= '<span class="' . $idClass . '">ID ' . adminH((string) $id) . '</span>';
    if ($logErrors > 0) {
        $errLabel = $logErrors === 1 ? '1 ошибка в журнале' : $logErrors . ' ошибок в журнале';
        $html .= '<a class="client-cell__errors" href="?tab=log&amp;lines=500" title="' . adminH($errLabel)
            . '">' . adminH((string) $logErrors) . '</a>';
    }
    $html .= '</span>';
    if ($name !== '') {
        $html .= '<span class="client-cell__name">' . adminH($name) . '</span>';
    }
    if ($phone !== '') {
        $html .= '<span class="client-cell__phone">' . adminH($phone) . '</span>';
    }
    if ($name === '' && $phone === '') {
        $html .= '<span class="client-cell__anon">Без контакта</span>';
    }
    $html .= '</div>';

    return $html;
}

function adminFormatTableDatetime($ts): string
{
    if ($ts === null || $ts === '' || (int) $ts === 0) {
        return '<span class="table-muted">—</span>';
    }
    $unix = (int) $ts;

    return '<time class="table-datetime table-datetime--stacked" datetime="' . adminH(date('c', $unix)) . '">'
        . '<span class="table-datetime__date">' . adminH(date('d.m.Y', $unix)) . '</span>'
        . '<span class="table-datetime__time">' . adminH(date('H:i', $unix)) . '</span>'
        . '</time>';
}

/**
 * @param list<array<string, mixed>> $allDealers
 * @return array<int, list<array<string, mixed>>>
 */
function adminBuildDripStepsByDealerMap(string $base, ?PDO $pdo, array $allDealers): array
{
    $global = adminLoadDripSteps($base, $pdo, 0);
    $map = [0 => $global];
    foreach ($allDealers as $d) {
        $did = (int) ($d['id'] ?? 0);
        if ($did <= 0 || isset($map[$did])) {
            continue;
        }
        // Сеть Room Set всегда на глобальной цепочке.
        if (DealerService::isNetworkOwnerDealer($d)) {
            $map[$did] = $global;
            continue;
        }
        $map[$did] = adminLoadDripSteps($base, $pdo, $did);
    }

    return $map;
}

/**
 * Следующий шаг drip (как в cron: порядок цепочки, enabled, не в drip_sent).
 *
 * @param array<string, mixed> $user
 * @param array<int, list<array<string, mixed>>> $stepsByDealer
 */
function adminFormatDripQueueCell(array $user, array $stepsByDealer): string
{
    $contactAt = (int) ($user['contact_at'] ?? 0);
    if ($contactAt === 0) {
        return '<span class="table-muted">—</span>';
    }
    if (!empty($user['drip_dialog_blocked'])) {
        return '<span class="queue-chip queue-chip--muted">Остановлена</span>';
    }
    $dealerId = max(0, (int) ($user['dealer_id'] ?? 0));
    $steps = $stepsByDealer[$dealerId] ?? $stepsByDealer[0] ?? [];
    /** @var list<string> $done */
    $done = is_array($user['drip_sent'] ?? null)
        ? array_map(static fn ($v): string => (string) $v, $user['drip_sent'])
        : [];

    foreach ($steps as $step) {
        if (empty($step['enabled'])) {
            continue;
        }
        $stepId = trim((string) ($step['id'] ?? ''));
        if ($stepId === '' || in_array($stepId, $done, true)) {
            continue;
        }

        return '<span class="queue-chip">' . adminH($stepId) . '</span>';
    }

    return '<span class="queue-done">Завершен</span>';
}

function adminFormatContactCell($ts): string
{
    return adminFormatTableDatetime($ts);
}

/**
 * @param mixed $ds
 */
function adminFormatDripSentCell($ds): string
{
    if (!is_array($ds) || $ds === []) {
        return '<span class="table-muted">—</span>';
    }
    $labels = [];
    foreach ($ds as $v) {
        $id = trim((string) $v);
        if ($id !== '') {
            $labels[] = $id;
        }
    }
    if ($labels === []) {
        return '<span class="table-muted">—</span>';
    }
    $html = '<div class="drip-step-tags">';
    foreach ($labels as $label) {
        $html .= '<span class="queue-chip drip-step-tags__item">' . adminH($label) . '</span>';
    }
    $html .= '</div>';

    return $html;
}

function adminFormatSourceCell(string $source): string
{
    $source = trim($source);
    if ($source === '') {
        return '<span class="table-muted">—</span>';
    }

    return '<span class="source-chip">' . adminH($source) . '</span>';
}

/**
 * Публичная ссылка на бота MAX с payload метки.
 * @see https://dev.max.ru/docs/chatbots/bots-coding/prepare/
 */
function adminMaxBotDeeplinkUrl(string $botUsername, string $code): string
{
    $botUsername = ltrim(trim($botUsername), '@');
    $code = trim($code);
    if ($botUsername === '' || $code === '') {
        return '';
    }

    return 'https://max.ru/' . rawurlencode($botUsername) . '?start=' . rawurlencode($code);
}

/**
 * Ник бота из кэша диагностики (без лишнего запроса к API).
 */
function adminBotUsernameFromOperational(?array $botOperational): string
{
    if ($botOperational === null) {
        return '';
    }
    $diag = $botOperational['diag'] ?? null;
    if (!is_array($diag)) {
        return '';
    }

    return ltrim(trim((string) ($diag['bot_username'] ?? '')), '@');
}

/**
 * @param array<string, mixed> $user
 */
function adminFormatDealerCell(array $user): string
{
    $did = (int) ($user['dealer_id'] ?? 0);
    if ($did <= 0) {
        return '<div class="dealer-cell dealer-cell--owner">'
            . '<span class="dealer-badge dealer-badge--network">Владелец</span>'
            . '<span class="dealer-cell__city">глобальный бот, без дилера</span>'
            . '</div>';
    }
    $name = trim((string) ($user['_dealer_name'] ?? ''));
    $city = trim((string) ($user['_dealer_city'] ?? ''));
    $phone = trim((string) ($user['_dealer_phone'] ?? ''));
    $isNetwork = !empty($user['_dealer_is_network'])
        || trim((string) ($user['_dealer_slug'] ?? '')) === DealerService::SLUG_NETWORK_OWNER;
    if ($name === '' && $did > 0) {
        $name = 'дилер #' . $did;
    }
    if ($name === '' && $city === '' && $phone === '') {
        return '<span class="table-muted">—</span>';
    }
    $html = '<div class="dealer-cell' . ($isNetwork ? ' dealer-cell--network' : '') . '">';
    if ($isNetwork) {
        $html .= '<span class="dealer-badge dealer-badge--network">Владелец</span>';
    }
    if ($name !== '') {
        $html .= '<span class="dealer-cell__name">' . adminH($name) . '</span>';
    }
    if ($city !== '') {
        $html .= '<span class="dealer-cell__city">' . adminH($city) . '</span>';
    }
    if ($phone !== '') {
        $html .= '<span class="dealer-cell__phone">' . adminH($phone) . '</span>';
    }
    $html .= '</div>';

    return $html;
}

function adminFormatTime($ts): string
{
    if ($ts === null || $ts === '' || (int) $ts === 0) {
        return '—';
    }
    return date('d.m.Y H:i', (int) $ts);
}

/**
 * @param array<string, mixed> $config
 */
function adminLogFilePath(array $config, string $base): string
{
    $p = trim((string) ($config['logfile'] ?? ''));
    return $p !== '' ? $p : $base . '/data/logs/bot.log';
}

function adminTailLog(string $path, int $maxLines): string
{
    if ($maxLines < 1) {
        $maxLines = 100;
    }
    if ($maxLines > 2000) {
        $maxLines = 2000;
    }
    if (!is_readable($path)) {
        return '';
    }
    $chunk = @file_get_contents($path, false, null, -min(512000, max(1, (int) filesize($path))));
    if ($chunk === false) {
        return '';
    }
    $lines = preg_split('/\r\n|\r|\n/', $chunk) ?: [];
    if (count($lines) > $maxLines) {
        $lines = array_slice($lines, -$maxLines);
    }
    return implode("\n", $lines);
}

function adminReadDataFile(string $base, string $relative): string
{
    $relative = str_replace('\\', '/', $relative);
    if ($relative === '' || strpos($relative, '..') !== false) {
        return '';
    }
    $path = $base . '/data/' . ltrim($relative, '/');
    if (!is_readable($path) || !is_file($path)) {
        return '';
    }
    $realBase = realpath($base . '/data');
    $realPath = realpath($path);
    if ($realBase === false || $realPath === false || strpos($realPath, $realBase) !== 0) {
        return '';
    }
    return (string) @file_get_contents($path);
}

/**
 * @return list<string>
 */
function adminListUserStartSourceFiles(string $base): array
{
    $dir = $base . '/data/user_start_source';
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.txt') ?: [];
    sort($files);
    return $files;
}

function adminIsTestMode(string $base): bool
{
    require_once dirname(__DIR__) . '/src/TestMode.php';
    return TestMode::isEnabled($base);
}

function adminSetTestMode(string $base, bool $enabled): void
{
    require_once dirname(__DIR__) . '/src/TestMode.php';
    TestMode::setEnabled($base, $enabled);
}

/**
 * @param list<array{text: string, url: string}> $buttons
 */
function adminFormatLinkButtonLines(array $buttons): string
{
    $lines = [];
    foreach ($buttons as $btn) {
        $text = trim((string) ($btn['text'] ?? ''));
        $url = trim((string) ($btn['url'] ?? ''));
        if ($text !== '' && $url !== '') {
            $lines[] = $text . '|' . $url;
        }
    }
    return implode("\n", $lines);
}

/**
 * @return list<array{text: string, url: string}>
 */
function adminParseLinkButtonLines(string $raw): array
{
    require_once dirname(__DIR__) . '/src/MessageBuilder.php';
    return MessageBuilder::parseLinkButtonLines($raw);
}

/**
 * @param list<array{text: string, notify: string, reply: string}> $buttons
 */
function adminFormatActionButtonLines(array $buttons): string
{
    require_once dirname(__DIR__) . '/src/MessageBuilder.php';
    return MessageBuilder::formatActionButtonLines($buttons);
}

/**
 * @return list<array{text: string, notify: string, reply: string}>
 */
function adminParseActionButtonLines(string $raw): array
{
    require_once dirname(__DIR__) . '/src/MessageBuilder.php';
    return MessageBuilder::parseActionButtonLines($raw);
}

/**
 * @return array{type: string, last_error: string, last_at: int, count: int}|null
 */
function adminMediaHealthEntry(string $base, string $token): ?array
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }
    require_once dirname(__DIR__) . '/src/MediaHealth.php';
    return MediaHealth::entryForToken($base, $token);
}

function adminMediaTokenWarningHtml(string $base, string $token): string
{
    $entry = adminMediaHealthEntry($base, $token);
    if ($entry === null) {
        return '';
    }
    $type = (string) ($entry['type'] ?? 'file');
    $typeLabel = match ($type) {
        'video' => 'видео',
        'image' => 'фото',
        'audio' => 'аудио',
        default => 'файл',
    };
    $when = adminFormatTime($entry['last_at'] ?? 0);
    $count = (int) ($entry['count'] ?? 1);
    $times = $count === 1 ? '1 раз' : $count . ' раз';
    $body = 'MAX отклонил этот код (' . $typeLabel . ', ' . $times . ', последний раз ' . $when . '). '
        . 'Загрузите ' . $typeLabel . ' заново через блок «Загрузка в MAX» и вставьте новый код. '
        . 'Частая причина — смена бота в config.php.';
    return '<p class="field-warn media-token-warn" role="status">' . adminH($body) . '</p>';
}

function adminMediaTokensMultilineWarningHtml(string $base, string $raw): string
{
    $html = '';
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $html .= adminMediaTokenWarningHtml($base, trim($line));
    }
    return $html;
}

/**
 * @param list<string> $tokens
 */
function adminMediaHealthBannerHtml(string $base, array $tokens): string
{
    require_once dirname(__DIR__) . '/src/MediaHealth.php';
    $broken = MediaHealth::brokenAmong($base, $tokens);
    if ($broken === []) {
        return '';
    }
    $n = count($broken);
    $word = $n === 1 ? 'код вложения' : ($n < 5 ? 'кода вложений' : 'кодов вложений');
    $body = $n . ' ' . $word . ' не принимаются MAX — клиенты получают сообщения без фото/видео/файлов. '
        . 'Перезалейте файлы через «Загрузка в MAX» и обновите коды в полях ниже (отмечены предупреждением).';
    return '<div class="alert alert--warn media-health-banner" role="status">'
        . '<strong class="alert-title">Нужно обновить вложения</strong>'
        . '<p class="alert-body">' . adminH($body) . '</p>'
        . '</div>';
}
