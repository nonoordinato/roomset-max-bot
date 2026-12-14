<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
$config = $ctx['config'];
$base = $ctx['base'];
$campaignPath = $ctx['campaign_path'];
$funnelPath = $ctx['funnel_path'];
/** @var PDO|null $pdo */
$pdo = $ctx['pdo'] ?? null;
$message = '';
$error = '';
$loginError = adminLoginError($config);
$adminUser = adminCurrentUser();

$tab = (string) ($_GET['tab'] ?? $_POST['tab'] ?? 'funnel');
if (!in_array($tab, ['funnel', 'drip', 'users', 'analytics', 'log', 'data', 'webhook', 'dealers', 'settings'], true)) {
    $tab = 'funnel';
}

require_once $base . '/src/Database.php';
require_once $base . '/src/DealerService.php';
require_once $base . '/src/AdminAuth.php';
$dealerService = DealerService::fromConfig($config);
$dbConfigured = Database::isConfigured($config);
$dbSchemaReady = $dealerService->isActive();
$dealerFilter = max(0, (int) ($_GET['dealer_id'] ?? 0));
$clientScope = adminClientScopeFromRequest($_GET);
$sourceFilter = adminSourceFilterFromRequest($_GET);

if (adminIsAuthed() && !adminCanAccessTab($tab)) {
    $tab = 'funnel';
}

if (adminIsAuthed() && adminCanAccessTab('dealers')
    && ($_GET['action'] ?? '') === 'suggest_dealer_login') {
    adminRequireAuth();
    header('Content-Type: application/json; charset=utf-8');
    if ($pdo === null || !AdminAuth::tableReady($pdo)) {
        echo json_encode(['login' => ''], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $name = (string) ($_GET['name'] ?? '');
    $except = (int) ($_GET['account_id'] ?? 0);
    echo json_encode(
        ['login' => AdminAuth::suggestDealerLogin($pdo, $name, $except)],
        JSON_UNESCAPED_UNICODE
    );
    exit;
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
            adminBotHeaderStatusClearCache();
            $message = 'Бот успешно подключён к серверу.';
            $tab = 'webhook';
        } elseif (isset($_POST['action']) && $_POST['action'] === 'save_bot_connection') {
            adminSaveBotConnectionSettings($base, $config, $_POST);
            require_once $base . '/src/ProjectConfig.php';
            $config = ProjectConfig::load($base);
            adminFlashSet('ok', 'Настройки подключения сохранены. При смене секрета или URL зарегистрируйте вебхук ещё раз.');
            adminRedirect('index.php?tab=webhook');
        } elseif ($tab === 'drip' && isset($_POST['action']) && $_POST['action'] === 'save_all') {
            $steps = adminDripStepsFromPost($_POST);
            adminSaveDripSteps($base, $pdo, 0, $steps, $campaignPath);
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
        } elseif ($tab === 'data' && isset($_POST['action']) && $_POST['action'] === 'install_db_schema') {
            $wPdo = Database::connect($config);
            if ($wPdo === null) {
                throw new RuntimeException('Настройте database в config.php');
            }
            Database::installSchema($wPdo, $base);
            $message = 'Схема MySQL установлена (таблицы dealers, bot_users, admin_accounts, …).';
            $tab = 'data';
        } elseif ($tab === 'data' && isset($_POST['action']) && $_POST['action'] === 'migrate_storage') {
            require_once $base . '/src/StorageMigration.php';
            $wPdo = Database::connect($config);
            if ($wPdo === null) {
                throw new RuntimeException('Настройте database в config.php');
            }
            if (!Database::schemaReady($wPdo)) {
                throw new RuntimeException('Сначала установите схему БД.');
            }
            $r = StorageMigration::run($base, $config, $wPdo);
            $message = 'Импорт: ' . $r['users'] . ' клиентов, ' . $r['codes'] . ' кодов deeplink. '
                . 'Дилер по умолчанию #' . $r['default_dealer_id'] . '. Вход: логин из config (admin_login).';
            $tab = 'data';
        } elseif ($tab === 'settings' && isset($_POST['action']) && $_POST['action'] === 'save_account') {
            $wPdo = Database::connect($config);
            if ($wPdo === null || $adminUser === null || !AdminAuth::tableReady($wPdo)) {
                throw new RuntimeException('Нет подключения к учётным записям.');
            }
            $newLogin = (string) ($_POST['login'] ?? '');
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $p1 = trim((string) ($_POST['new_password'] ?? ''));
            $p2 = trim((string) ($_POST['new_password_confirm'] ?? ''));
            if ($p1 !== '' && $p1 !== $p2) {
                throw new InvalidArgumentException('Новые пароли не совпадают.');
            }
            $newPassword = $p1 !== '' ? $p1 : null;
            AdminAuth::updateOwnAccount($wPdo, $adminUser['id'], $currentPassword, $newLogin, $newPassword);
            $adminUser = AdminAuth::current();
            $message = 'Настройки сохранены.';
            $tab = 'settings';
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'save_dealer') {
            $id = isset($_POST['dealer_id']) && (int) $_POST['dealer_id'] > 0 ? (int) $_POST['dealer_id'] : null;
            $savedId = $dealerService->saveDealer($id, $_POST);
            $wPdo = Database::connect($config);
            if ($wPdo !== null && AdminAuth::tableReady($wPdo)) {
                $adminLogin = (string) ($_POST['dealer_admin_login'] ?? '');
                $adminPassRaw = (string) ($_POST['dealer_admin_password'] ?? '');
                $adminPass = trim($adminPassRaw) !== '' ? trim($adminPassRaw) : null;
                AdminAuth::upsertDealerAccount($wPdo, $savedId, $adminLogin, $adminPass);
            }
            adminFlashSet('ok', $id === null ? 'Дилер добавлен.' : 'Дилер сохранён.');
            $panel = (string) ($_POST['dealer_panel'] ?? 'main');
            $panel = $panel === 'tags' ? 'tags' : 'main';
            adminRedirect('index.php?tab=dealers&edit_dealer=' . $savedId . '&dealer_panel=' . $panel);
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'delete_dealer') {
            $dealerService->deleteDealer((int) ($_POST['dealer_id'] ?? 0));
            adminFlashSet('ok', 'Дилер удалён.');
            adminRedirect('index.php?tab=dealers');
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'save_deeplink') {
            $dealerId = (int) ($_POST['deeplink_dealer_id'] ?? 0);
            $outlet = (int) ($_POST['outlet_id'] ?? 0);
            $dealerService->saveDeeplinkCode(
                (string) ($_POST['code'] ?? ''),
                $dealerId,
                $outlet > 0 ? $outlet : null
            );
            adminFlashSet('ok', 'Метка сохранена.');
            adminRedirect('index.php?tab=dealers&edit_dealer=' . max(1, $dealerId) . '&dealer_panel=tags');
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'delete_deeplink') {
            $dealerId = (int) ($_POST['deeplink_dealer_id'] ?? 0);
            $dealerService->deleteDeeplinkCode((string) ($_POST['code'] ?? ''));
            adminFlashSet('ok', 'Метка удалена.');
            adminRedirect('index.php?tab=dealers&edit_dealer=' . max(1, $dealerId) . '&dealer_panel=tags');
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'save_dealer_funnel') {
            $did = (int) ($_POST['dealer_texts_id'] ?? $_POST['dealer_funnel_id'] ?? 0);
            if ($did <= 0) {
                throw new InvalidArgumentException('Не указан дилер');
            }
            if ($dealerService->isNetworkOwnerDealerId($did)) {
                throw new InvalidArgumentException(
                    'Воронка сети — только в «Контент ROOM SET» → «Воронка».'
                );
            }
            $dealerService->updateSettingsJson($did, adminDealerFunnelFromPost($_POST));
            adminFlashSet('ok', 'Воронка дилера сохранена.');
            adminRedirect('index.php?tab=dealers&dealer_texts=' . $did . '&texts_panel=funnel');
        } elseif ($tab === 'dealers' && isset($_POST['action']) && $_POST['action'] === 'save_dealer_drip') {
            $did = (int) ($_POST['dealer_texts_id'] ?? 0);
            if ($did <= 0) {
                throw new InvalidArgumentException('Не указан дилер');
            }
            if ($dealerService->isNetworkOwnerDealerId($did)) {
                throw new InvalidArgumentException(
                    'Рассылки сети — только в «Контент ROOM SET» → «Рассылки».'
                );
            }
            $steps = adminDripStepsFromPost($_POST);
            adminSaveDripSteps($base, $pdo, $did, $steps, $campaignPath);
            require_once $base . '/src/MediaHealth.php';
            MediaHealth::pruneInactive($base, MediaHealth::tokensFromDripSteps($steps));
            adminFlashSet('ok', 'Рассылки дилера сохранены.');
            adminRedirect('index.php?tab=dealers&dealer_texts=' . $did . '&texts_panel=drip');
        }
    } catch (Throwable $e) {
        $postTab = (string) ($_POST['tab'] ?? $tab);
        $postAction = (string) ($_POST['action'] ?? '');
        if ($postTab === 'dealers' && $postAction === 'save_dealer') {
            adminFlashSet('error', $e->getMessage());
            $did = (int) ($_POST['dealer_id'] ?? 0);
            $panel = (string) ($_POST['dealer_panel'] ?? 'main');
            $panelQ = $panel === 'tags' ? '&dealer_panel=tags' : '&dealer_panel=main';
            adminRedirect(
                $did > 0
                    ? 'index.php?tab=dealers&edit_dealer=' . $did . $panelQ
                    : 'index.php?tab=dealers&dealer_new=1'
            );
        }
        if ($postTab === 'dealers' && $postAction === 'save_deeplink') {
            adminFlashSet('error', $e->getMessage());
            $dealerId = (int) ($_POST['deeplink_dealer_id'] ?? 0);
            adminRedirect('index.php?tab=dealers&edit_dealer=' . max(1, $dealerId) . '&dealer_panel=tags');
        }
        if ($postTab === 'webhook' && $postAction === 'save_bot_connection') {
            adminFlashSet('error', $e->getMessage());
            adminRedirect('index.php?tab=webhook');
        }
        if ($postTab === 'dealers' && ($postAction === 'save_dealer_funnel' || $postAction === 'save_dealer_drip')) {
            adminFlashSet('error', $e->getMessage());
            $did = (int) ($_POST['dealer_texts_id'] ?? $_POST['dealer_funnel_id'] ?? 0);
            $panel = $postAction === 'save_dealer_drip' ? 'drip' : 'funnel';
            adminRedirect(
                $did > 0
                    ? 'index.php?tab=dealers&dealer_texts=' . $did . '&texts_panel=' . $panel
                    : 'index.php?tab=dealers'
            );
        }
        $error = $e->getMessage();
    }
}

if ($pdo !== null && $dbSchemaReady) {
    Database::ensureDripCampaignsSchema($pdo, $base);
}
$steps = adminLoadDripSteps($base, $pdo, 0);
$funnel = adminLoadFunnel($funnelPath, $config);
require_once $base . '/src/MediaHealth.php';
$funnelMediaTokens = MediaHealth::tokensFromFunnel($funnel);
$dripMediaTokens = MediaHealth::tokensFromDripSteps($steps);
$funnelMediaBrokenCount = count(MediaHealth::brokenAmong($base, $funnelMediaTokens));
$dripMediaBrokenCount = count(MediaHealth::brokenAmong($base, $dripMediaTokens));
$usersLoadDealer = ($dealerFilter > 0 && ($clientScope === '' || $clientScope === 'dealer'))
    ? $dealerFilter
    : null;
$users = adminLoadAllUsers($base, $config, $usersLoadDealer);
$users = adminFilterUsersByClientScope($users, $clientScope, $dealerFilter);
$userSourceOptions = adminCollectUserSources($users);
$users = adminFilterUsersBySource($users, $sourceFilter);
$userLogErrorCounts = adminUserErrorCountsFromLog(adminLogFilePath($config, $base));
$users = adminMergeUserLogErrorCounts($users, $userLogErrorCounts);
$userStats = adminUserStats($users);
$usersPerPage = adminUsersPerPageFromRequest($_GET);
$usersPageNum = max(1, (int) ($_GET['page'] ?? 1));
$usersPage = adminPaginateList($users, $usersPageNum, $usersPerPage);
$allDealers = $dealerService->isActive() ? $dealerService->listAllDealers() : [];
$dripStepsByDealer = adminBuildDripStepsByDealerMap($base, $pdo, $allDealers);
$dealerTagCounts = $dealerService->isActive() ? $dealerService->deeplinkCountsByDealerId() : [];
$editDealerId = max(0, (int) ($_GET['edit_dealer'] ?? 0));
$dealerNew = isset($_GET['dealer_new']);
$editDealer = $editDealerId > 0 ? $dealerService->findById($editDealerId) : null;
$dealerFormMode = $dealerNew || $editDealerId > 0;
$dealerPanel = (string) ($_GET['dealer_panel'] ?? 'main');
if (!in_array($dealerPanel, ['main', 'tags'], true)) {
    $dealerPanel = 'main';
}
if ($editDealer === null) {
    $dealerPanel = 'main';
}
$dealerAdminAccount = null;
if ($editDealer !== null && $pdo !== null && AdminAuth::tableReady($pdo)) {
    $dealerAdminAccount = AdminAuth::findDealerAccount($pdo, (int) ($editDealer['id'] ?? 0));
}
$dealerDeeplinkCodes = ($editDealer !== null && $dealerService->isActive())
    ? $dealerService->listDeeplinkCodesForDealer((int) ($editDealer['id'] ?? 0))
    : [];
$dealerTextsId = max(0, (int) ($_GET['dealer_texts'] ?? $_GET['dealer_funnel'] ?? 0));
$dealerTextsDealer = $dealerTextsId > 0 ? $dealerService->findById($dealerTextsId) : null;
if (
    adminIsAuthed()
    && $dealerTextsDealer !== null
    && DealerService::isNetworkOwnerDealer($dealerTextsDealer)
) {
    $panel = (string) ($_GET['texts_panel'] ?? 'funnel');
    adminFlashSet(
        'ok',
        'Контент сети Room Set правится в «Контент ROOM SET», а не в карточке дилера.'
    );
    adminRedirect($panel === 'drip' ? 'index.php?tab=drip' : 'index.php?tab=funnel');
}
$dealerTextsPanel = (string) ($_GET['texts_panel'] ?? 'funnel');
if (!in_array($dealerTextsPanel, ['funnel', 'drip'], true)) {
    $dealerTextsPanel = 'funnel';
}
$dealerFunnelForm = null;
$dealerDripSteps = [];
$dealerDripHasOverride = false;
if ($dealerTextsDealer !== null) {
    $dealerFunnelForm = adminLoadDealerFunnelForEdit($dealerTextsDealer, $funnelPath, $config);
    $dealerDripSteps = adminLoadDripSteps($base, $pdo, $dealerTextsId);
    if ($pdo !== null) {
        require_once $base . '/src/DripCampaignRepository.php';
        $dealerDripHasOverride = DripCampaignRepository::hasDealerOverride($pdo, $dealerTextsId);
    }
}
$logPath = adminLogFilePath($config, $base);
require_once $base . '/src/BotLog.php';
$logLines = max(50, min(2000, (int) ($_GET['lines'] ?? 200)));
$logTail = adminTailLog($logPath, $logLines);
$logLineCount = $logTail === '' ? 0 : count(preg_split('/\r\n|\r|\n/', $logTail) ?: []);
$groupChatId = adminReadDataFile($base, 'group_chat_id');
$attributionStats = adminAttributionStats($users);
$testModeEnabled = adminIsAuthed() && adminIsTestMode($base);
$adminFlash = adminFlashTake();

if (
    adminIsAuthed()
    && $tab === 'dealers'
    && $editDealerId > 0
    && $editDealer === null
    && $dealerTextsId <= 0
) {
    adminFlashSet('error', 'Дилер не найден.');
    adminRedirect('index.php?tab=dealers');
}

if (adminIsAuthed()) {
    require_once $base . '/src/WebhookSetup.php';
    $webhookSuggested = WebhookSetup::suggestedWebhookUrl();
    $webhookResolved = WebhookSetup::resolveWebhookUrl($config, null);
    $botOperational = adminBotOperationalState($config, $base);
    $botHeaderStatus = $botOperational['header'];
} else {
    $botOperational = null;
    $botHeaderStatus = null;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Панель управления ботом MAX</title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/admin.css">
    <link rel="stylesheet" href="assets/admin-dashboard.css">
    <link rel="stylesheet" href="assets/admin-ui.css">
</head>
<body class="admin<?= adminIsAuthed() ? ' admin--dashboard' : '' ?>">
<?php if (!adminIsAuthed()): ?>

<div class="shell shell--auth">
    <?php require __DIR__ . '/partials/login.php'; ?>
</div>

<?php else: ?>

<div class="app-layout">
    <?php require __DIR__ . '/partials/layout-sidebar.php'; ?>
    <main class="main-panel">
        <?php require __DIR__ . '/partials/layout-main-top.php'; ?>
        <div class="main-panel-inner">
        <?php require __DIR__ . '/partials/layout-alerts.php'; ?>

    <?php if ($tab === 'webhook'): ?>

        <?php require __DIR__ . '/partials/webhook-tab.php'; ?>

    <?php elseif ($tab === 'analytics'): ?>

        <?php require __DIR__ . '/partials/analytics-tab.php'; ?>

    <?php elseif ($tab === 'users'): ?>

        <?php require __DIR__ . '/partials/users-tab.php'; ?>

    <?php elseif ($tab === 'dealers'): ?>

        <?php
        if ($pdo !== null) {
            Database::migrateDealerProfileColumns($pdo);
            $allDealers = $dealerService->listAllDealers();
            $dealerTagCounts = $dealerService->deeplinkCountsByDealerId();
        }
        ?>

        <?php if ($dealerTextsDealer !== null && $dealerFunnelForm !== null): ?>
            <?php require __DIR__ . '/partials/dealers-texts-page.php'; ?>
        <?php elseif ($dealerFormMode): ?>
            <?php require __DIR__ . '/partials/dealers-form-page.php'; ?>
        <?php else: ?>
            <?php require __DIR__ . '/partials/dealers-list.php'; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'log'): ?>

        <h1 class="page-title">Журнал</h1>
        <p class="lead">Последние события и сообщения об ошибках. Если бот ведёт себя странно — покажите этот раздел разработчику.</p>

        <form class="ui-filter-bar" method="get">
            <input type="hidden" name="tab" value="log">
            <label class="field-label ui-filter-bar__label" for="lines">Показать строк</label>
            <div class="ui-filter-bar__controls">
                <select name="lines" id="lines" class="ui-select--auto">
                    <?php foreach ([100, 200, 500, 1000, 2000] as $n): ?>
                        <option value="<?= $n ?>" <?= $logLines === $n ? 'selected' : '' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn--ghost btn--sm">Обновить</button>
            </div>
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

    <?php elseif ($tab === 'settings'): ?>

        <?php require __DIR__ . '/partials/settings-tab.php'; ?>

    <?php elseif ($tab === 'data'): ?>

        <h1 class="page-title">Служебное</h1>
        <p class="lead">Технические данные для поддержки. Воронка и рассылка — в соответствующих разделах.</p>

        <div class="section-label">Режим тестирования</div>
        <form method="post" class="card">
            <input type="hidden" name="tab" value="data">
            <input type="hidden" name="action" value="save_test_mode">
            <p class="field-hint">Для проверки воронки: при «Начать» и при контакте клиент сразу получает шоурум, меню и все сообщения цепочки — без учёта включённости шагов и сроков. Повторный запуск может дублировать сообщения.</p>
            <?php adminStepSwitch('test_mode_enabled', $testModeEnabled, 'test_mode_enabled', 'Режим тестирования включён'); ?>
            <button type="submit" class="btn" style="margin-top:1rem">Сохранить</button>
        </form>

        <?php if ($dbConfigured): ?>
            <div class="section-label">База данных</div>
            <div class="card card--stack">
                <p class="field-hint">Шаг 1: таблицы. Шаг 2: импорт из <code>data/users</code> и меток — дилер «default», учётка владельца из <code>admin_login</code> / <code>admin_password</code> (или <code>admin_secret</code> при первом импорте).</p>
                <div class="btn-row">
                    <form method="post" class="inline-form">
                        <input type="hidden" name="tab" value="data">
                        <input type="hidden" name="action" value="install_db_schema">
                        <button type="submit" class="btn">1. Установить схему БД</button>
                    </form>
                    <form method="post" class="inline-form" onsubmit="return confirm('Импорт перезапишет данные в bot_users и создаст дилера default, если его нет. Продолжить?');">
                        <input type="hidden" name="tab" value="data">
                        <input type="hidden" name="action" value="migrate_storage">
                        <button type="submit" class="btn btn--ghost">2. Импорт из storage</button>
                    </form>
                </div>
                <?php if ($pdo !== null && AdminAuth::tableReady($pdo)): ?>
                    <p class="field-hint">В системе <?= (int) AdminAuth::countAccounts($pdo) ?> учётных записей. Смена входа — в разделе <a href="?tab=settings">Настройки</a>.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="section-label">Чат команды</div>
        <div class="card">
            <p class="field-hint">Для мульти-дилера группу указывают в карточке дилера («ID группы MAX»). Ниже — все чаты, где есть бот.</p>
            <?php if ($groupChatId !== ''): ?>
                <p class="field-hint">Legacy-файл <code>data/group_chat_id</code>: <code><?= adminH(trim($groupChatId)) ?></code></p>
            <?php endif;
            $cfgGroup = (int) ($config['group_chat_id'] ?? 0);
            if ($cfgGroup !== 0): ?>
                <p class="field-hint">Fallback в config.php: <?= (int) $cfgGroup ?></p>
            <?php endif; ?>
            <?php
            $maxChatsTargetInputId = null;
            require __DIR__ . '/partials/max-chats-picker.php';
            ?>
        </div>

        <p class="field-hint">Метки переходов в бота — в разделе <a href="?tab=analytics">Аналитика → Источники</a>.</p>

        <?php
        $funnelRaw = is_readable($funnelPath) ? (string) @file_get_contents($funnelPath) : '';
        if ($funnelRaw !== ''): ?>
            <details class="tech">
                <summary>Исходные данные воронки (data/funnel.json)</summary>
                <pre><?= adminH($funnelRaw) ?></pre>
            </details>
        <?php endif;
        $campaignRaw = json_encode(['steps' => $steps], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($campaignRaw !== false && $campaignRaw !== '' && $campaignRaw !== 'null'): ?>
            <details class="tech">
                <summary>Глобальная цепочка рассылки (БД или файл)</summary>
                <pre><?= adminH($campaignRaw) ?></pre>
            </details>
        <?php endif; ?>

    <?php elseif ($tab === 'funnel'): ?>

        <?php require __DIR__ . '/partials/funnel-tab.php'; ?>

    <?php elseif ($tab === 'drip'): ?>
        <?php
        $dripDealerMode = false;
        $dealerDripHasOverride = false;
        require __DIR__ . '/partials/drip-tab.php';
        ?>

    <?php endif; ?>

        </div>
    </main>
</div>

<?php endif; ?>
<?php if (!empty($adminFlash)): ?>
<script type="application/json" id="adminFlashData"><?= json_encode($adminFlash, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
<div class="toast-host" id="adminToastHost" aria-live="polite" aria-atomic="true"></div>
<template id="tpl-media-token-remove-icon"><?= adminIconSvg('trash') ?></template>
<script src="assets/admin.js"></script>
</body>
</html>
