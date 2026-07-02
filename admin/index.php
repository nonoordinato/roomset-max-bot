<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
$config = $ctx['config'];
$base = $ctx['base'];
$campaignPath = $ctx['campaign_path'];
$funnelPath = $ctx['funnel_path'];
$message = '';
$error = '';
$loginError = adminLoginError($config);

$tab = (string) ($_GET['tab'] ?? $_POST['tab'] ?? 'funnel');
if (!in_array($tab, ['funnel', 'drip', 'users', 'log', 'data', 'webhook'], true)) {
    $tab = 'funnel';
}

$webhookSuggested = '';
$webhookResolved = '';
$webhookResultJson = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && adminIsAuthed()) {
    adminRequireAuth();
    try {
        if (isset($_POST['action']) && $_POST['action'] === 'register_webhook') {
            require_once $base . '/src/WebhookSetup.php';
            $urlInput = trim((string) ($_POST['webhook_url'] ?? ''));
            $webhookUrl = WebhookSetup::resolveWebhookUrl(
                $config,
                $urlInput !== '' ? $urlInput : null
            );
            $r = WebhookSetup::register($config, $webhookUrl);
            $webhookResultJson = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $message = 'Бот успешно подключён к серверу.';
            $tab = 'webhook';
        } elseif ($tab === 'drip' && isset($_POST['action']) && $_POST['action'] === 'save_all') {
            $ids = $_POST['step_id'] ?? [];
            $days = $_POST['after_days'] ?? [];
            $texts = $_POST['text'] ?? [];
            $enabled = $_POST['enabled'] ?? [];
            $imageTokens = $_POST['image_tokens'] ?? [];
            $videoTokens = $_POST['video_token'] ?? [];
            $fileTokens = $_POST['file_token'] ?? [];
            $linkButtons = $_POST['link_buttons'] ?? [];
            $actionButtons = $_POST['action_buttons'] ?? [];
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
            if (isset($_POST['new_step_id']) && trim((string) $_POST['new_step_id']) !== '') {
                $newImgRaw = (string) ($_POST['new_image_tokens'] ?? '');
                $newImgList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $newImgRaw) ?: [])));
                $steps[] = [
                    'id' => trim((string) $_POST['new_step_id']),
                    'after_days' => max(0, (int) ($_POST['new_after_days'] ?? 2)),
                    'enabled' => !empty($_POST['new_enabled']),
                    'text' => (string) ($_POST['new_text'] ?? ''),
                    'image_tokens' => $newImgList,
                    'video_token' => trim((string) ($_POST['new_video_token'] ?? '')),
                    'file_token' => trim((string) ($_POST['new_file_token'] ?? '')),
                    'link_buttons' => adminParseLinkButtonLines((string) ($_POST['new_link_buttons'] ?? '')),
                    'action_buttons' => adminParseActionButtonLines((string) ($_POST['new_action_buttons'] ?? '')),
                ];
            }
            adminSaveSteps($campaignPath, $steps);
            require_once $base . '/src/MediaHealth.php';
            MediaHealth::pruneInactive($base, MediaHealth::tokensFromDripSteps($steps));
            $message = 'Изменения сохранены.';
            $tab = 'drip';
        } elseif ($tab === 'funnel' && isset($_POST['action']) && $_POST['action'] === 'save_funnel') {
            adminSaveFunnel($funnelPath, $_POST);
            require_once $base . '/src/MediaHealth.php';
            $savedFunnel = adminLoadFunnel($funnelPath, $config);
            MediaHealth::pruneInactive($base, MediaHealth::tokensFromFunnel($savedFunnel));
            $message = 'Воронка сохранена.';
            $tab = 'funnel';
        } elseif ($tab === 'data' && isset($_POST['action']) && $_POST['action'] === 'save_test_mode') {
            adminSetTestMode($base, !empty($_POST['test_mode_enabled']));
            $message = !empty($_POST['test_mode_enabled'])
                ? 'Режим тестирования включён.'
                : 'Режим тестирования выключен.';
            $tab = 'data';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$steps = adminLoadSteps($campaignPath);
$funnel = adminLoadFunnel($funnelPath, $config);
require_once $base . '/src/MediaHealth.php';
$funnelMediaTokens = MediaHealth::tokensFromFunnel($funnel);
$dripMediaTokens = MediaHealth::tokensFromDripSteps($steps);
$funnelMediaBrokenCount = count(MediaHealth::brokenAmong($base, $funnelMediaTokens));
$dripMediaBrokenCount = count(MediaHealth::brokenAmong($base, $dripMediaTokens));
$users = adminLoadAllUsers($base);
$userStats = adminUserStats($users);
$logPath = adminLogFilePath($config, $base);
require_once $base . '/src/BotLog.php';
$logLines = max(50, min(2000, (int) ($_GET['lines'] ?? 200)));
$logTail = adminTailLog($logPath, $logLines);
$logLineCount = $logTail === '' ? 0 : count(preg_split('/\r\n|\r|\n/', $logTail) ?: []);
$groupChatId = adminReadDataFile($base, 'group_chat_id');
$sourceFiles = adminListUserStartSourceFiles($base);
$testModeEnabled = adminIsAuthed() && adminIsTestMode($base);

if (adminIsAuthed()) {
    require_once $base . '/src/WebhookSetup.php';
    $webhookSuggested = WebhookSetup::suggestedWebhookUrl();
    $webhookResolved = WebhookSetup::resolveWebhookUrl($config, null);
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Панель бота MAX</title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body class="admin">
<div class="shell">

<?php if (!adminIsAuthed()): ?>

    <header class="top">
        <div>
            <div class="brand">Room Set</div>
            <div class="brand-sub">Панель бота</div>
        </div>
    </header>

    <div class="login-box">
        <h1 class="page-title">Вход</h1>
        <p class="lead">Введите пароль доступа. Его выдаёт администратор сайта.</p>
        <?php if ($loginError !== ''): ?>
            <div class="alert alert--err login-error" role="alert">
                <strong class="alert-title">Не удалось войти</strong>
                <p class="alert-body"><?= adminH($loginError) ?></p>
            </div>
        <?php endif; ?>
        <form method="post">
            <label class="field-label" for="password">Пароль</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <button type="submit" class="btn">Войти</button>
        </form>
    </div>

<?php else: ?>

    <header class="top">
        <div>
            <div class="brand">Room Set</div>
            <div class="brand-sub">Панель бота</div>
        </div>
    </header>

    <nav class="nav">
        <?= adminNavTab($tab, 'funnel', 'Воронка', $funnelMediaBrokenCount) ?>
        <?= adminNavTab($tab, 'drip', 'Рассылки', $dripMediaBrokenCount) ?>
        <?= adminNavTab($tab, 'webhook', 'Подключение') ?>
        <?= adminNavTab($tab, 'users', 'Клиенты') ?>
        <?= adminNavTab($tab, 'log', 'Журнал') ?>
        <?= adminNavTab($tab, 'data', 'Служебное') ?>
    </nav>

    <?php if ($testModeEnabled): ?>
        <div class="alert alert--warn test-mode-banner">
            <strong class="alert-title">Режим тестирования включён</strong>
            <p class="alert-body">При «Начать» и при контакте клиент сразу получает шоурум, меню и всю цепочку рассылки — без учёта выключенных шагов и задержек по дням. Cron рассылку не отправляет. Выключите в разделе «Служебное» перед продакшеном.</p>
        </div>
    <?php endif; ?>

    <?php if ($message !== ''): ?><div class="alert alert--ok"><?= adminH($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><?= adminRenderError($error) ?><?php endif; ?>

    <?php if ($tab === 'webhook'): ?>

        <h1 class="page-title">Подключение бота</h1>
        <p class="lead">Связывает бота в MAX с этим сайтом. Обычно нажимают один раз при установке или после смены адреса сайта.</p>

        <div class="section-label">Связь с платформой MAX</div>
        <div class="card">
            <p class="field-hint">Проверьте, что сервер может обращаться к API MAX. При ошибках SSL на хостинге разработчик настраивает файл сертификатов в config.php.</p>
            <button type="button" class="btn btn--ghost" id="apiCheckBtn">Проверить связь с MAX</button>
            <div id="apiCheckResult" class="api-check-result" hidden></div>
        </div>

        <div class="section-label">Регистрация вебхука</div>

        <?php
        $secretErr = WebhookSetup::validateWebhookSecret($config);
        if ($secretErr !== null): ?>
            <div class="alert alert--err">Настройка не завершена. Обратитесь к разработчику: не задан защитный ключ сервера.</div>
        <?php endif; ?>

        <form method="post" class="card">
            <input type="hidden" name="tab" value="webhook">
            <input type="hidden" name="action" value="register_webhook">
            <label class="field-label" for="webhook_url">Адрес приёма сообщений</label>
            <input type="url" id="webhook_url" name="webhook_url" value="<?= adminH(trim((string) ($_POST['webhook_url'] ?? $webhookResolved))) ?>" required>
            <?php if ($webhookSuggested !== '' && $webhookSuggested !== $webhookResolved): ?>
                <p class="field-hint">Рекомендуемый адрес: <?= adminH($webhookSuggested) ?></p>
            <?php endif; ?>
            <button type="submit" class="btn">Подключить бота</button>
        </form>

        <?php if ($webhookResultJson !== ''): ?>
            <details class="tech" open>
                <summary>Ответ платформы MAX (для разработчика)</summary>
                <pre><?= adminH($webhookResultJson) ?></pre>
            </details>
        <?php endif; ?>

    <?php elseif ($tab === 'users'): ?>

        <h1 class="page-title">Клиенты</h1>
        <p class="lead">Кто открыл бота, оставил контакт и какие сообщения из цепочки уже получил.</p>

        <div class="stats">
            <div class="stat"><strong><?= (int) $userStats['total'] ?></strong><span>всего</span></div>
            <div class="stat"><strong><?= (int) $userStats['with_contact'] ?></strong><span>оставили контакт</span></div>
            <div class="stat"><strong><?= (int) $userStats['started_only'] ?></strong><span>только открыли</span></div>
            <div class="stat"><strong><?= (int) $userStats['drip_steps_sent'] ?></strong><span>сообщений рассылки</span></div>
        </div>

        <?php if ($users === []): ?>
            <p class="empty-state">Пока нет клиентов. Как только кто-то нажмёт «Начать» в боте, запись появится здесь.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Клиент</th>
                            <th>Открыл бота</th>
                            <th>Оставил контакт</th>
                            <th>Получил сообщения</th>
                            <th>Откуда пришёл</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php
                        $ds = $u['drip_sent'] ?? [];
                        $dsText = is_array($ds) && $ds !== [] ? implode(', ', array_map('strval', $ds)) : '—';
                        ?>
                        <tr>
                            <td><?= adminFormatClientCell($u) ?></td>
                            <td><?= adminH(adminFormatTime($u['started_at'] ?? null)) ?></td>
                            <td><?= adminH(adminFormatTime($u['contact_at'] ?? null)) ?></td>
                            <td><?= adminH($dsText) ?></td>
                            <td><?= adminH((string) ($u['_source'] ?? '')) ?: '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'log'): ?>

        <h1 class="page-title">Журнал</h1>
        <p class="lead">Последние события и сообщения об ошибках. Если бот ведёт себя странно — покажите этот раздел разработчику.</p>

        <form class="inline-form" method="get">
            <input type="hidden" name="tab" value="log">
            <label class="field-label" for="lines">Показать строк</label>
            <select name="lines" id="lines">
                <?php foreach ([100, 200, 500, 1000, 2000] as $n): ?>
                    <option value="<?= $n ?>" <?= $logLines === $n ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn--ghost">Обновить</button>
        </form>

        <p class="field-hint log-hint">
            Показаны последние <strong><?= (int) $logLineCount ?></strong> строк из файла (запрошено до <?= (int) $logLines ?>).
            Постраничного листания нет — вся выборка в одной прокручиваемой панели ниже.
            <?php
            $logSize = is_file($logPath) ? (int) filesize($logPath) : 0;
            $logMax = BotLog::maxBytesFromConfig($config);
            if ($logSize > 0 && $logMax > 0):
                $logMb = round($logSize / 1024 / 1024, 1);
                $maxMb = round($logMax / 1024 / 1024, 1);
                ?>
                Размер файла: <strong><?= adminH((string) $logMb) ?> МБ</strong> из лимита <?= adminH((string) $maxMb) ?> МБ (<code>log_max_bytes</code> в config) — при превышении старые строки обрезаются автоматически.
            <?php endif; ?>
        </p>

        <div class="log-legend">
            <span><i style="background:#c41e1e"></i> ошибка</span>
            <span><i style="background:#404040"></i> рассылка</span>
            <span><i style="background:#8a8a8a"></i> уведомление в группу</span>
            <span><i style="background:#c4c4c4"></i> прочее</span>
            <span><i style="background:#0a0a0a"></i> действие в боте</span>
        </div>

        <?php if ($logTail === ''): ?>
            <p class="empty-state">Записей пока нет или журнал недоступен.</p>
        <?php else: ?>
            <div class="log-panel"><?= adminFormatLogHtml($logTail) ?></div>
            <details class="tech">
                <summary>Путь к файлу журнала (для разработчика)</summary>
                <pre><?= adminH($logPath) ?></pre>
            </details>
        <?php endif; ?>

    <?php elseif ($tab === 'data'): ?>

        <h1 class="page-title">Служебное</h1>
        <p class="lead">Технические данные для поддержки. Воронка и рассылка — в соответствующих разделах.</p>

        <div class="stats">
            <div class="stat"><strong><?= count($sourceFiles) ?></strong><span>меток «откуда пришёл»</span></div>
            <div class="stat"><strong><?= count($steps) ?></strong><span>сообщений в цепочке</span></div>
        </div>

        <div class="section-label">Режим тестирования</div>
        <form method="post" class="card">
            <input type="hidden" name="tab" value="data">
            <input type="hidden" name="action" value="save_test_mode">
            <p class="field-hint">Для проверки воронки: при «Начать» и при контакте клиент сразу получает шоурум, меню и все сообщения цепочки — без учёта включённости шагов и сроков. Повторный запуск может дублировать сообщения.</p>
            <?php adminStepSwitch('test_mode_enabled', $testModeEnabled, 'test_mode_enabled', 'Режим тестирования включён'); ?>
            <button type="submit" class="btn" style="margin-top:1rem">Сохранить</button>
        </form>

        <div class="section-label">Чат команды</div>
        <div class="card">
            <?php if ($groupChatId === ''): ?>
                <p class="field-hint">Чат для уведомлений менеджерам ещё не привязан. Добавьте бота в группу MAX — привязка произойдёт автоматически.</p>
            <?php else: ?>
                <p>Идентификатор чата:</p>
                <pre class="mono"><?= adminH(trim($groupChatId)) ?></pre>
            <?php endif;
            $cfgGroup = (int) ($config['group_chat_id'] ?? 0);
            if ($cfgGroup !== 0): ?>
                <p class="field-hint">Задано вручную в настройках: <?= (int) $cfgGroup ?></p>
            <?php endif; ?>
        </div>

        <div class="section-label">Откуда приходили клиенты</div>
        <?php if ($sourceFiles === []): ?>
            <p class="empty-state">Пока нет данных о рекламных метках.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Клиент</th><th>Метка</th></tr></thead>
                    <tbody>
                    <?php foreach ($sourceFiles as $sf):
                        $uid = (int) preg_replace('/\.txt$/', '', basename($sf));
                        $src = trim((string) @file_get_contents($sf));
                        ?>
                        <tr>
                            <td class="mono"><?= $uid ?></td>
                            <td><?= adminH($src) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php
        $funnelRaw = is_readable($funnelPath) ? (string) @file_get_contents($funnelPath) : '';
        if ($funnelRaw !== ''): ?>
            <details class="tech">
                <summary>Исходные данные воронки (data/funnel.json)</summary>
                <pre><?= adminH($funnelRaw) ?></pre>
            </details>
        <?php endif;
        $campaignRaw = is_readable($campaignPath) ? (string) @file_get_contents($campaignPath) : '';
        if ($campaignRaw !== ''): ?>
            <details class="tech">
                <summary>Исходные данные цепочки рассылки (для разработчика)</summary>
                <pre><?= adminH($campaignRaw) ?></pre>
            </details>
        <?php endif; ?>

    <?php elseif ($tab === 'funnel'): ?>

        <?php require __DIR__ . '/partials/funnel-tab.php'; ?>

    <?php elseif ($tab === 'drip'): ?>

        <h1 class="page-title">Рассылки</h1>
        <p class="lead">Автоматические сообщения в MAX после того, как клиент оставил контакт. Каждое сообщение уходит через заданное число дней — расписание проверяет cron на сервере.</p>

        <?= adminMediaHealthBannerHtml($base, $dripMediaTokens) ?>

        <div class="section-label">1. Загрузка вложений в MAX</div>
        <div class="card">
            <ol class="workflow">
                <li>Выберите тип файла и нажмите <strong>Отправить в MAX</strong>.</li>
                <li>Скопируйте <strong>код вложения</strong> из блока «Результат загрузки».</li>
                <li>Раскройте нужное сообщение в цепочке (блок 2 ниже) и вставьте код в поле фото, видео или документа.</li>
            </ol>
            <form id="uploadForm" class="js-upload-form" data-result-id="uploadResult" data-copy-id="copyTokenBtn" enctype="multipart/form-data">
                <label class="field-label" for="uploadType">Тип файла</label>
                <select name="type" id="uploadType" class="js-upload-type">
                    <option value="image">Фото</option>
                    <option value="video">Видео</option>
                    <option value="file">Документ</option>
                </select>
                <label class="field-label" for="uploadFile">Файл с компьютера</label>
                <input type="file" name="file" id="uploadFile" class="js-upload-file" required>
                <button type="submit" class="btn">Отправить в MAX</button>
            </form>
            <div class="upload-actions">
                <span class="field-label" style="margin:0">Результат загрузки</span>
                <button type="button" class="btn btn--ghost js-copy-token" id="copyTokenBtn" hidden>Скопировать код</button>
            </div>
            <pre id="uploadResult" class="upload-result js-upload-result"></pre>
        </div>

        <form method="post">
            <input type="hidden" name="tab" value="drip">
            <input type="hidden" name="action" value="save_all">

            <div class="section-label">2. Сообщения цепочки</div>
            <p class="field-hint" style="margin-top:-0.5rem;margin-bottom:1rem">Раскройте сообщение, чтобы изменить текст, срок и вложения. Метка нужна только для списка — клиент её не видит.</p>

            <?php foreach ($steps as $i => $step):
                $stepOn = !empty($step['enabled']);
                ?>
                <details class="step-card"<?= $i === 0 ? ' open' : '' ?>>
                    <summary><?php adminStepSummaryHead(adminStepSummaryTitle($step), $stepOn, adminStepSummaryMetaDays($step)); ?></summary>
                    <div class="step-body<?= $stepOn ? '' : ' step-body--disabled' ?>">
                        <?php adminStepSwitch('enabled[' . (int) $i . ']', $stepOn, 'drip_enabled_' . (int) $i, 'Сообщение включено'); ?>

                        <label class="field-label">Метка (только в этой панели)</label>
                        <input type="text" name="step_id[]" value="<?= adminH((string) ($step['id'] ?? '')) ?>" required placeholder="Например: Напоминание через 2 дня">

                        <label class="field-label">Через сколько дней после контакта</label>
                        <input type="number" name="after_days[]" min="0" value="<?= (int) ($step['after_days'] ?? 0) ?>">

                        <label class="field-label">Текст в MAX</label>
                        <textarea name="text[]" placeholder="Текст, который увидит клиент в чате"><?= adminH((string) ($step['text'] ?? '')) ?></textarea>

                        <div class="attachments-block">
                            <p class="attachments-intro">Вложения необязательны. Код вставляется из блока «Результат загрузки» выше.</p>
                            <label class="field-label">Коды фото</label>
                            <textarea name="image_tokens[]" rows="2" placeholder="По одному коду на строку"><?= adminH(implode("\n", is_array($step['image_tokens'] ?? null) ? $step['image_tokens'] : [])) ?></textarea>
                            <?php
                            $stepImgRaw = implode("\n", is_array($step['image_tokens'] ?? null) ? $step['image_tokens'] : []);
                            echo adminMediaTokensMultilineWarningHtml($base, $stepImgRaw);
                            ?>

                            <label class="field-label">Код видео</label>
                            <input type="text" name="video_token[]" value="<?= adminH((string) ($step['video_token'] ?? '')) ?>" placeholder="Один код после загрузки видео">
                            <?= adminMediaTokenWarningHtml($base, (string) ($step['video_token'] ?? '')) ?>

                            <label class="field-label">Код документа</label>
                            <input type="text" name="file_token[]" value="<?= adminH((string) ($step['file_token'] ?? '')) ?>" placeholder="Один код после загрузки файла">
                            <?= adminMediaTokenWarningHtml($base, (string) ($step['file_token'] ?? '')) ?>

                            <label class="field-label">Кнопки-ссылки (необязательно)</label>
                            <p class="field-hint">По одной на строку: <code>Подпись|https://ссылка</code> — открывают сайт, канал MAX и т.д.</p>
                            <textarea name="link_buttons[]" rows="2" placeholder="Официальный канал|https://max.ru/..."><?= adminH(adminFormatLinkButtonLines(is_array($step['link_buttons'] ?? null) ? $step['link_buttons'] : [])) ?></textarea>

                            <label class="field-label">CTA — связаться с менеджером (необязательно)</label>
                            <p class="field-hint">По одной на строку: <code>Подпись|Метка для менеджеров|Ответ клиенту</code>. Третья часть необязательна. При нажатии клиент получает ответ, в группу уходит уведомление.</p>
                            <textarea name="action_buttons[]" rows="3" placeholder="Перезвоните мне|Запрос перезвона|Спасибо! Перезвоним в течение часа.&#10;Хочу заказать|Клиент хочет заказать"><?= adminH(adminFormatActionButtonLines(is_array($step['action_buttons'] ?? null) ? $step['action_buttons'] : [])) ?></textarea>
                        </div>
                    </div>
                </details>
            <?php endforeach; ?>

            <details class="step-card step-card--add">
                <summary>Добавить сообщение в цепочку</summary>
                <div class="step-body">
                    <p class="attachments-intro">Заполните поля и нажмите «Сохранить изменения» внизу — новое сообщение добавится к цепочке.</p>
                    <?php adminStepSwitch('new_enabled', false, 'drip_new_enabled', 'Сообщение включено'); ?>

                    <label class="field-label">Метка (только в этой панели)</label>
                    <input type="text" name="new_step_id" placeholder="Например: Через 7 дней">

                    <label class="field-label">Через сколько дней после контакта</label>
                    <input type="number" name="new_after_days" min="0" value="2">

                    <label class="field-label">Текст в MAX</label>
                    <textarea name="new_text" placeholder="Текст нового сообщения"></textarea>

                    <div class="attachments-block">
                        <p class="attachments-intro">Вложения необязательны. Код вставляется из блока «Результат загрузки» выше.</p>
                        <label class="field-label">Коды фото</label>
                        <textarea name="new_image_tokens" rows="2" placeholder="По одному коду на строку"></textarea>

                        <label class="field-label">Код видео</label>
                        <input type="text" name="new_video_token" placeholder="Один код после загрузки видео">

                        <label class="field-label">Код документа</label>
                        <input type="text" name="new_file_token" placeholder="Один код после загрузки файла">

                        <label class="field-label">Кнопки-ссылки (необязательно)</label>
                        <p class="field-hint">Подпись|https://ссылка</p>
                        <textarea name="new_link_buttons" rows="2" placeholder="Официальный канал|https://max.ru/..."></textarea>

                        <label class="field-label">CTA — связаться с менеджером (необязательно)</label>
                        <p class="field-hint">Подпись|Метка для менеджеров|Ответ клиенту</p>
                        <textarea name="new_action_buttons" rows="3" placeholder="Перезвоните мне|Запрос перезвона"></textarea>
                    </div>
                </div>
            </details>

            <button type="submit" class="btn">Сохранить изменения</button>
        </form>

    <?php endif; ?>

<?php endif; ?>

</div>
<?php if (adminIsAuthed()): ?>
<script src="assets/admin.js"></script>
<?php endif; ?>
</body>
</html>
