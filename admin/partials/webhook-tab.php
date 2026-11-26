<?php
/** @var array<string, mixed> $config */
/** @var string $base */
/** @var array{header: array{ok: bool, label: string, title: string}, diag: array<string, mixed>}|null $botOperational */
/** @var string $webhookSuggested */
/** @var string $webhookResolved */
/** @var string $webhookResultJson */
require_once $base . '/src/WebhookSetup.php';
require_once $base . '/src/ProjectConfig.php';
$secretErr = WebhookSetup::validateWebhookSecret($config);
$botConn = adminBotConnectionFormDefaults($config, $base);
?>
<h1 class="page-title">Подключение бота</h1>
<p class="lead">Связь с MAX, вебхук и технические параметры. Сохранённые здесь значения пишутся в <code>data/bot_connection.json</code> и перекрывают одноимённые ключи из <code>config.php</code>.</p>

<div class="section-label">Статус</div>
<?php if (!empty($botOperational)): ?>
    <?php
    $opDiag = $botOperational['diag'];
    $opHeader = $botOperational['header'];
    $opAlertClass = !empty($opHeader['ok']) ? 'alert--ok' : 'alert--err';
    ?>
    <div class="alert <?= $opAlertClass ?> bot-operational-summary" role="status">
        <strong class="alert-title"><?= adminH((string) ($opHeader['label'] ?? '')) ?></strong>
        <p class="alert-body"><?= adminH((string) ($opHeader['title'] ?? '')) ?></p>
        <?php if (!empty($opDiag['api_ok']) && ($opDiag['subscriptions'] ?? []) !== []): ?>
            <p class="field-hint">Подписки в MAX: <?= adminH(implode(', ', $opDiag['subscriptions'])) ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="section-label">Настройки подключения</div>
<?php if (!$botConn['overlay_writable']): ?>
    <div class="alert alert--warn" role="alert">
        <strong class="alert-title">Нет записи в data/</strong>
        <p class="alert-body">Проверьте права на папку <code>data/</code> на сервере — без них настройки из панели не сохранить.</p>
    </div>
<?php elseif ($botConn['overlay_saved']): ?>
    <p class="field-hint">Активны переопределения из <code>data/bot_connection.json</code> (поверх config.php).</p>
<?php endif; ?>

<form method="post" class="card form-stack">
    <input type="hidden" name="tab" value="webhook">
    <input type="hidden" name="action" value="save_bot_connection">

    <label class="field-label" for="bot_token">Токен бота MAX</label>
    <input type="password" id="bot_token" name="bot_token" autocomplete="off"
           placeholder="<?= $botConn['token_set'] ? 'Оставьте пустым — сохранить текущий' : 'Вставьте токен из MAX' ?>">
    <p class="field-hint">Сейчас: <?= adminH($botConn['token_masked']) ?></p>

    <label class="field-label" for="bot_webhook_secret">Секрет вебхука</label>
    <div class="form-row-inline">
        <input type="password" id="bot_webhook_secret" name="bot_webhook_secret" class="js-bot-webhook-secret"
               autocomplete="new-password"
               placeholder="<?= $botConn['webhook_secret_set'] ? 'Пусто — не менять' : '5–256 символов [a-zA-Z0-9_-]' ?>">
        <button type="button" class="btn btn--ghost btn--sm js-bot-webhook-secret-gen">Сгенерировать</button>
    </div>
    <p class="field-hint">Сейчас: <?= adminH($botConn['webhook_secret_masked']) ?>. После смены — «Подключить бота» ниже.</p>

    <label class="field-label" for="public_webhook_url">Публичный URL вебхука</label>
    <input type="url" id="public_webhook_url" name="public_webhook_url"
           value="<?= adminH($botConn['public_webhook_url']) ?>"
           placeholder="https://bot.example.ru/webhook.php">
    <p class="field-hint">Для статуса в шапке и при открытии админки не с боевого домена.</p>

    <label class="field-label" for="api_base">Базовый URL API</label>
    <input type="url" id="api_base" name="api_base" value="<?= adminH($botConn['api_base']) ?>" required>

    <label class="field-label" for="api_ca_bundle">Файл CA (от корня проекта)</label>
    <input type="text" id="api_ca_bundle" name="api_ca_bundle"
           value="<?= adminH($botConn['api_ca_bundle']) ?>"
           placeholder="certs/ca-minimal.pem">
    <p class="field-hint">Относительный путь, например <code>certs/ca-minimal.pem</code>.</p>

    <?php adminToggleSwitch('api_ssl_verify', (bool) $botConn['api_ssl_verify'], 'api_ssl_verify', 'Проверять SSL при запросах к API'); ?>

    <label class="field-label" for="group_chat_id">ID группы (глобальный fallback)</label>
    <input type="text" id="group_chat_id" name="group_chat_id"
           value="<?= adminH($botConn['group_chat_id']) ?>" inputmode="numeric"
           placeholder="0">
    <p class="field-hint">Для мульти-дилера ID группы обычно в карточке дилера.</p>

    <?php adminToggleSwitch('group_notify_on_start', (bool) $botConn['group_notify_on_start'], 'group_notify_on_start', 'Уведомлять группу при старте бота'); ?>

    <a id="bitrix-global" class="form-stack__anchor" aria-hidden="true"></a>
    <p class="form-stack__section-title">Bitrix24 (глобальный fallback)</p>
    <p class="field-hint form-stack__section-lead">Используется, если у дилера не задан свой вебхук, заголовок лида или поля источника. В карточке дилера можно переопределить.</p>

    <label class="field-label" for="bitrix24_webhook_url">Входящий вебхук Битрикс24</label>
    <div class="js-bitrix-check-root field-with-action__row integration-field-row">
        <input type="url" id="bitrix24_webhook_url" name="bitrix24_webhook_url" class="js-bitrix-webhook-url"
               value="<?= adminH($botConn['bitrix24_webhook_url']) ?>"
               placeholder="https://ваш-портал.bitrix24.ru/rest/…/">
        <button type="button" class="btn btn--ghost btn--sm js-bitrix-webhook-check">Проверить</button>
    </div>
    <div class="integration-status js-bitrix-webhook-status" data-state="idle" aria-live="polite">
        <span class="integration-status__dot" aria-hidden="true"></span>
        <span class="integration-status__text">Укажите URL и нажмите «Проверить»</span>
    </div>

    <label class="field-label" for="bitrix_lead_title">Заголовок лида по умолчанию</label>
    <input type="text" id="bitrix_lead_title" name="bitrix_lead_title" maxlength="255"
           value="<?= adminH($botConn['bitrix_lead_title']) ?>" placeholder="Лид из MAX">

    <label class="field-label" for="bitrix_source_id">SOURCE_ID (необязательно)</label>
    <input type="text" id="bitrix_source_id" name="bitrix_source_id"
           value="<?= adminH($botConn['bitrix_source_id']) ?>" placeholder="">

    <label class="field-label" for="bitrix_source_description">SOURCE_DESCRIPTION (необязательно)</label>
    <input type="text" id="bitrix_source_description" name="bitrix_source_description"
           value="<?= adminH($botConn['bitrix_source_description']) ?>" placeholder="MAX">

    <button type="submit" class="btn"<?= $botConn['overlay_writable'] ? '' : ' disabled' ?>>Сохранить настройки</button>
</form>

<div class="section-label">Проверка API</div>
<div class="card">
    <p class="field-hint">Проверяет токен (<code>GET /me</code>) с учётом сохранённых настроек.</p>
    <button type="button" class="btn btn--ghost" id="apiCheckBtn">Проверить связь с MAX</button>
    <div id="apiCheckResult" class="api-check-result" hidden></div>
</div>

<div class="section-label">Регистрация вебхука</div>
<?php if ($secretErr !== null): ?>
    <div class="alert alert--err">Настройка не завершена: <?= adminH($secretErr) ?></div>
<?php endif; ?>

<form method="post" class="card form-stack">
    <input type="hidden" name="tab" value="webhook">
    <input type="hidden" name="action" value="register_webhook">
    <label class="field-label" for="webhook_url">Адрес приёма сообщений</label>
    <input type="url" id="webhook_url" name="webhook_url" value="<?= adminH(trim((string) ($_POST['webhook_url'] ?? $webhookResolved))) ?>" required>
    <?php if ($webhookSuggested !== '' && $webhookSuggested !== $webhookResolved): ?>
        <p class="field-hint">Рекомендуемый адрес с этого хоста: <?= adminH($webhookSuggested) ?></p>
    <?php endif; ?>
    <button type="submit" class="btn">Подключить бота</button>
</form>

<?php if ($webhookResultJson !== ''): ?>
    <details class="tech" open>
        <summary>Ответ платформы MAX (для разработчика)</summary>
        <pre><?= adminH($webhookResultJson) ?></pre>
    </details>
<?php endif; ?>

<details class="tech">
    <summary>Только в config.php на сервере</summary>
    <div class="tech-panel__body">
        <ul class="tech-note-list">
            <li>
                <code>install_secret</code>, <code>cron_secret</code>
                <span class="tech-note-list__hint">Скрипты по URL без сессии админки (<code>subscribe.php</code>, <code>cron.php</code>).</span>
            </li>
            <li>
                <code>database</code>
                <span class="tech-note-list__hint">MySQL и мульти-дилер — раздел «Служебное».</span>
            </li>
            <li>
                <code>admin_login</code>, пароли
                <span class="tech-note-list__hint">Вход в панель — «Настройки» и импорт из storage.</span>
            </li>
        </ul>
    </div>
</details>