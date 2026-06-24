<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$ctx = adminBootstrap();
$config = $ctx['config'];
$base = $ctx['base'];
$campaignPath = $ctx['campaign_path'];
$message = '';
$error = '';

$tab = (string) ($_GET['tab'] ?? $_POST['tab'] ?? 'drip');
if (!in_array($tab, ['drip', 'users', 'log', 'data', 'webhook'], true)) {
    $tab = 'drip';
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
            $message = 'Вебхук зарегистрирован в MAX.';
            $tab = 'webhook';
        } elseif ($tab === 'drip' && isset($_POST['action']) && $_POST['action'] === 'save_all') {
            $ids = $_POST['step_id'] ?? [];
            $days = $_POST['after_days'] ?? [];
            $texts = $_POST['text'] ?? [];
            $enabled = $_POST['enabled'] ?? [];
            $imageTokens = $_POST['image_tokens'] ?? [];
            $videoTokens = $_POST['video_token'] ?? [];
            $fileTokens = $_POST['file_token'] ?? [];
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
                    ];
                }
            }
            if (isset($_POST['new_step_id']) && trim((string) $_POST['new_step_id']) !== '') {
                $steps[] = [
                    'id' => trim((string) $_POST['new_step_id']),
                    'after_days' => max(0, (int) ($_POST['new_after_days'] ?? 2)),
                    'enabled' => !empty($_POST['new_enabled']),
                    'text' => (string) ($_POST['new_text'] ?? ''),
                    'image_tokens' => [],
                    'video_token' => '',
                    'file_token' => '',
                ];
            }
            adminSaveSteps($campaignPath, $steps);
            $message = 'Сохранено.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$steps = adminLoadSteps($campaignPath);
$users = adminLoadAllUsers($base);
$userStats = adminUserStats($users);
$logPath = adminLogFilePath($config, $base);
$logLines = max(50, min(2000, (int) ($_GET['lines'] ?? 200)));
$logTail = adminTailLog($logPath, $logLines);
$groupChatId = adminReadDataFile($base, 'group_chat_id');
$sourceFiles = adminListUserStartSourceFiles($base);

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
    <title>MAX Bot — админка</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1100px; margin: 1.5rem auto; padding: 0 1rem; }
        label { display: block; margin-top: 0.75rem; font-weight: 600; }
        textarea, input[type=text], input[type=number], select { width: 100%; box-sizing: border-box; }
        textarea { min-height: 5rem; }
        .step { border: 1px solid #ccc; padding: 1rem; margin: 1rem 0; border-radius: 6px; }
        .msg { color: green; } .err { color: #b00; }
        button { margin-top: 1rem; padding: 0.5rem 1rem; }
        .hint { color: #555; font-size: 0.9rem; }
        nav { display: flex; flex-wrap: wrap; gap: 0.5rem; margin: 1rem 0 1.5rem; border-bottom: 1px solid #ddd; padding-bottom: 0.75rem; }
        .nav-link { padding: 0.35rem 0.75rem; border-radius: 4px; text-decoration: none; color: #333; background: #f0f0f0; }
        .nav-link.nav-active { background: #333; color: #fff; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 0.75rem; margin: 1rem 0; }
        .stat-card { border: 1px solid #ddd; border-radius: 6px; padding: 0.75rem; background: #fafafa; }
        .stat-card strong { display: block; font-size: 1.5rem; }
        .stat-card span { font-size: 0.85rem; color: #555; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { border: 1px solid #ddd; padding: 0.4rem 0.5rem; text-align: left; vertical-align: top; }
        th { background: #f5f5f5; }
        .log-box { background: #1e1e1e; color: #d4d4d4; padding: 1rem; overflow-x: auto; font-size: 0.8rem; line-height: 1.35; border-radius: 6px; max-height: 70vh; overflow-y: auto; white-space: pre-wrap; word-break: break-word; }
        .mono { font-family: ui-monospace, monospace; font-size: 0.85rem; }
        .data-block { margin: 1rem 0; }
        .inline-form { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; margin: 0.5rem 0 1rem; }
        .inline-form select { width: auto; }
    </style>
</head>
<body>
<h1>MAX Bot</h1>

<?php if (!adminIsAuthed()): ?>
    <p>Вход: пароль из <code>admin_secret</code> в config.php или ссылка <code>?key=...</code></p>
    <form method="post">
        <label>Пароль</label>
        <input type="password" name="password" required>
        <button type="submit">Войти</button>
    </form>
<?php else: ?>
    <nav>
        <?= adminNavTab($tab, 'webhook', 'Вебхук') ?>
        <?= adminNavTab($tab, 'drip', 'Drip') ?>
        <?= adminNavTab($tab, 'users', 'Пользователи') ?>
        <?= adminNavTab($tab, 'log', 'Лог') ?>
        <?= adminNavTab($tab, 'data', 'Файлы data/') ?>
    </nav>

    <?php if ($message !== ''): ?><p class="msg"><?= adminH($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="err"><?= adminH($error) ?></p><?php endif; ?>

    <?php if ($tab === 'webhook'): ?>
        <h2>Вебхук MAX</h2>
        <p class="hint">Регистрация <code>POST /subscriptions</code> для текущего бота (<code>token</code> из config.php). События: <?= adminH(implode(', ', WebhookSetup::updateTypes())) ?>.</p>
        <?php
        $secretErr = WebhookSetup::validateWebhookSecret($config);
        if ($secretErr !== null): ?>
            <p class="err"><?= adminH($secretErr) ?></p>
        <?php endif; ?>
        <p class="hint">API: <code><?= adminH((string) ($config['api_base'] ?? '')) ?></code></p>
        <form method="post" class="step">
            <input type="hidden" name="tab" value="webhook">
            <input type="hidden" name="action" value="register_webhook">
            <label>URL webhook.php</label>
            <input type="url" name="webhook_url" value="<?= adminH(trim((string) ($_POST['webhook_url'] ?? $webhookResolved))) ?>" required>
            <p class="hint">Подсказка с сервера: <code><?= adminH($webhookSuggested) ?></code>. Либо задайте <code>public_webhook_url</code> в config.php.</p>
            <button type="submit">Зарегистрировать / обновить вебхук</button>
        </form>
        <?php if ($webhookResultJson !== ''): ?>
            <h3>Ответ MAX</h3>
            <pre class="mono log-box"><?= adminH($webhookResultJson) ?></pre>
        <?php endif; ?>
        <p class="hint">Альтернатива: <code>subscribe.php?key=install_secret</code> (без входа в админку). После настройки ограничьте доступ к subscribe.php.</p>

    <?php elseif ($tab === 'users'): ?>
        <h2>Пользователи</h2>
        <p class="hint">Данные из <code>data/users/*.json</code> и источников <code>data/user_start_source/</code>.</p>
        <div class="stats">
            <div class="stat-card"><strong><?= (int) $userStats['total'] ?></strong><span>всего профилей</span></div>
            <div class="stat-card"><strong><?= (int) $userStats['with_contact'] ?></strong><span>с контактом</span></div>
            <div class="stat-card"><strong><?= (int) $userStats['started_only'] ?></strong><span>только старт</span></div>
            <div class="stat-card"><strong><?= (int) $userStats['drip_steps_sent'] ?></strong><span>шагов drip отправлено</span></div>
        </div>
        <?php if ($users === []): ?>
            <p>Пока нет файлов в <code>data/users/</code>.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>user_id</th>
                        <th>Старт</th>
                        <th>Контакт</th>
                        <th>Drip отправлено</th>
                        <th>Источник</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <?php
                    $ds = $u['drip_sent'] ?? [];
                    $dsText = is_array($ds) && $ds !== [] ? implode(', ', array_map('strval', $ds)) : '—';
                    ?>
                    <tr>
                        <td class="mono"><?= (int) ($u['user_id'] ?? 0) ?></td>
                        <td><?= adminH(adminFormatTime($u['started_at'] ?? null)) ?></td>
                        <td><?= adminH(adminFormatTime($u['contact_at'] ?? null)) ?></td>
                        <td><?= adminH($dsText) ?></td>
                        <td><?= adminH((string) ($u['_source'] ?? '')) ?: '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    <?php elseif ($tab === 'log'): ?>
        <h2>Лог бота</h2>
        <p class="hint">Хвост файла <code><?= adminH($logPath) ?></code>. Префиксы: <code>[drip]</code>, <code>[group]</code>, <code>[bot]</code>.</p>
        <form class="inline-form" method="get">
            <input type="hidden" name="tab" value="log">
            <label for="lines">Строк:</label>
            <select name="lines" id="lines">
                <?php foreach ([100, 200, 500, 1000, 2000] as $n): ?>
                    <option value="<?= $n ?>" <?= $logLines === $n ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Показать</button>
        </form>
        <?php if ($logTail === ''): ?>
            <p>Лог пуст или файл недоступен.</p>
        <?php else: ?>
            <div class="log-box"><?= adminH($logTail) ?></div>
        <?php endif; ?>

    <?php elseif ($tab === 'data'): ?>
        <h2>Файлы в data/</h2>
        <p class="hint">Только чтение. Редактирование drip — на вкладке Drip.</p>

        <div class="stats">
            <div class="stat-card"><strong><?= count($sourceFiles) ?></strong><span>файлов источников</span></div>
            <div class="stat-card"><strong><?= count($steps) ?></strong><span>шагов в drip_campaign</span></div>
        </div>

        <div class="data-block">
            <h3>group_chat_id</h3>
            <?php if ($groupChatId === ''): ?>
                <p class="hint">Файл <code>data/group_chat_id</code> отсутствует или пуст. В config может быть задан <code>group_chat_id</code>.</p>
            <?php else: ?>
                <pre class="mono"><?= adminH(trim($groupChatId)) ?></pre>
            <?php endif;
            $cfgGroup = (int) ($config['group_chat_id'] ?? 0);
            if ($cfgGroup !== 0): ?>
                <p class="hint">В config.php: <code>group_chat_id = <?= (int) $cfgGroup ?></code></p>
            <?php endif; ?>
        </div>

        <div class="data-block">
            <h3>Источники (user_start_source)</h3>
            <?php if ($sourceFiles === []): ?>
                <p class="hint">Нет файлов в <code>data/user_start_source/</code>.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>user_id</th><th>Источник</th></tr></thead>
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
            <?php endif; ?>
        </div>

        <div class="data-block">
            <h3>drip_campaign.json</h3>
            <?php
            $campaignRaw = is_readable($campaignPath) ? (string) @file_get_contents($campaignPath) : '';
            if ($campaignRaw === ''): ?>
                <p class="hint">Файл не найден.</p>
            <?php else: ?>
                <pre class="mono log-box" style="max-height: 40vh;"><?= adminH($campaignRaw) ?></pre>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <h2>Drip-кампания</h2>
        <p class="hint">Шаги отправляются cron.php по дням от <code>contact_at</code>. Токены медиа — через загрузку ниже.</p>

        <h3>Загрузка в MAX</h3>
        <form id="uploadForm" enctype="multipart/form-data">
            <label>Тип</label>
            <select name="type" id="uploadType">
                <option value="image">image</option>
                <option value="video">video</option>
                <option value="file">file</option>
            </select>
            <label>Файл</label>
            <input type="file" name="file" id="uploadFile" required>
            <button type="submit">Загрузить</button>
        </form>
        <pre id="uploadResult" class="hint"></pre>

        <form method="post">
            <input type="hidden" name="action" value="save_all">
            <h3>Шаги</h3>
            <?php foreach ($steps as $i => $step): ?>
                <div class="step">
                    <label>ID шага</label>
                    <input type="text" name="step_id[]" value="<?= adminH((string) ($step['id'] ?? '')) ?>" required>
                    <label>Через дней после контакта</label>
                    <input type="number" name="after_days[]" min="0" value="<?= (int) ($step['after_days'] ?? 0) ?>">
                    <label><input type="checkbox" name="enabled[<?= (int) $i ?>]" <?= !empty($step['enabled']) ? 'checked' : '' ?>> Включён</label>
                    <label>Текст (markdown)</label>
                    <textarea name="text[]"><?= adminH((string) ($step['text'] ?? '')) ?></textarea>
                    <label>image_tokens (по одному на строку)</label>
                    <textarea name="image_tokens[]"><?= adminH(implode("\n", is_array($step['image_tokens'] ?? null) ? $step['image_tokens'] : [])) ?></textarea>
                    <label>video_token</label>
                    <input type="text" name="video_token[]" value="<?= adminH((string) ($step['video_token'] ?? '')) ?>">
                    <label>file_token</label>
                    <input type="text" name="file_token[]" value="<?= adminH((string) ($step['file_token'] ?? '')) ?>">
                </div>
            <?php endforeach; ?>

            <h3>Новый шаг</h3>
            <div class="step">
                <label>ID</label>
                <input type="text" name="new_step_id" placeholder="day4">
                <label>Через дней</label>
                <input type="number" name="new_after_days" min="0" value="2">
                <label><input type="checkbox" name="new_enabled" checked> Включён</label>
                <label>Текст</label>
                <textarea name="new_text"></textarea>
            </div>

            <button type="submit">Сохранить все шаги</button>
        </form>
        <script>
        document.getElementById('uploadForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData();
            fd.append('type', document.getElementById('uploadType').value);
            fd.append('file', document.getElementById('uploadFile').files[0]);
            const res = await fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            const text = await res.text();
            document.getElementById('uploadResult').textContent = text;
        });
        </script>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
