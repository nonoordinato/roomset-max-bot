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
    $configPath = $base . '/config.php';
    if (!is_readable($configPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'config.php not found';
        exit;
    }

    /** @var array<string, mixed> $config */
    $config = require $configPath;
    $secret = (string) ($config['admin_secret'] ?? '');

    $key = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
    if ($secret !== '' && $key !== '' && hash_equals($secret, $key)) {
        $_SESSION['max_bot_admin'] = true;
    }
    if (!empty($_POST['password']) && $secret !== '' && hash_equals($secret, (string) $_POST['password'])) {
        $_SESSION['max_bot_admin'] = true;
    }

    return [
        'base' => $base,
        'config' => $config,
        'campaign_path' => $base . '/data/drip_campaign.json',
        'funnel_path' => $base . '/data/funnel.json',
    ];
}

function adminIsAuthed(): bool
{
    return !empty($_SESSION['max_bot_admin']);
}

/**
 * Сообщение при неудачной попытке входа (пустая строка, если попытки не было).
 */
function adminLoginError(array $config): string
{
    if (adminIsAuthed()) {
        return '';
    }

    $secret = (string) ($config['admin_secret'] ?? '');
    if ($secret === '') {
        return '';
    }

    $key = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
    if ($key !== '') {
        return 'Неверный ключ доступа.';
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && array_key_exists('password', $_POST)) {
        return 'Неверный пароль.';
    }

    return '';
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

/**
 * @return list<array<string, mixed>>
 */
function adminLoadSteps(string $path): array
{
    if (!is_readable($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return [];
    }
    try {
        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return [];
    }
    $steps = $data['steps'] ?? [];
    return is_array($steps) ? $steps : [];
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

function adminH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminNavTab(string $current, string $tab, string $label, int $warnBadge = 0): string
{
    $active = $current === $tab ? ' nav-active' : '';
    $q = $tab === 'funnel' ? '?' : ('?tab=' . rawurlencode($tab));
    $badge = $warnBadge > 0
        ? ' <span class="nav-badge" title="Проблемные коды вложений">' . (int) $warnBadge . '</span>'
        : '';
    return '<a class="nav-link' . $active . '" href="' . adminH($q) . '">' . adminH($label) . $badge . '</a>';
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
 * @return list<array<string, mixed>>
 */
function adminLoadAllUsers(string $base): array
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
        $data['_source'] = adminUserStartSource($base, $uid);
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

function adminFormatClientCell(array $u): string
{
    $id = (int) ($u['user_id'] ?? 0);
    $name = trim((string) ($u['contact_name'] ?? ''));
    $phone = trim((string) ($u['contact_phone'] ?? ''));
    $html = '<div class="client-cell"><span class="client-id">' . adminH((string) $id) . '</span>';
    if ($name !== '' || $phone !== '') {
        $html .= '<span class="client-meta">';
        if ($name !== '') {
            $html .= adminH($name);
        }
        if ($phone !== '') {
            $html .= ($name !== '' ? '<br>' : '') . adminH($phone);
        }
        $html .= '</span>';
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
