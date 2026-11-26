<?php
/** @var list<array<string, mixed>> $steps */
/** @var string $base */
/** @var bool $dripDealerMode */
/** @var int|null $dripDealerId */
/** @var bool $dealerDripHasOverride */
require_once dirname(__DIR__, 2) . '/src/MediaHealth.php';
$dripDealerMode = !empty($dripDealerMode);
$dripDealerId = isset($dripDealerId) ? (int) $dripDealerId : 0;
$dealerDripHasOverride = !empty($dealerDripHasOverride);

$dripStepTotal = count($steps);
$dripEnabledCount = 0;
foreach ($steps as $step) {
    if (!empty($step['enabled'])) {
        $dripEnabledCount++;
    }
}
$dripDisabledCount = $dripStepTotal - $dripEnabledCount;
$dripMediaTokens = MediaHealth::tokensFromDripSteps($steps);
?>

<?php if (!$dripDealerMode): ?>
    <h1 class="page-title">Рассылки</h1>
    <p class="lead">Автоматические сообщения в MAX после того, как клиент оставил контакт. Каждое сообщение уходит через заданное число дней — расписание проверяет cron на сервере.</p>
<?php else: ?>
    <?php if ($dealerDripHasOverride): ?>
        <p class="field-hint">Для этого дилера сохранена <strong>своя</strong> цепочка рассылки.</p>
    <?php else: ?>
        <p class="field-hint">Показана <strong>глобальная</strong> цепочка. Сохранение создаст отдельную рассылку для дилера.</p>
    <?php endif; ?>
<?php endif; ?>

<div class="stats">
    <div class="stat">
        <strong><?= $dripStepTotal ?></strong>
        <span>сообщений в цепочке</span>
    </div>
    <div class="stat stat--on">
        <strong><?= $dripEnabledCount ?></strong>
        <span class="stat__label"><span class="stat__dot" aria-hidden="true"></span>включено</span>
    </div>
    <div class="stat stat--off">
        <strong><?= $dripDisabledCount ?></strong>
        <span class="stat__label"><span class="stat__dot" aria-hidden="true"></span>отключено</span>
    </div>
</div>

<?= adminMediaHealthBannerHtml($base, $dripMediaTokens) ?>

<form method="post">
    <input type="hidden" name="tab" value="<?= $dripDealerMode ? 'dealers' : 'drip' ?>">
    <input type="hidden" name="action" value="<?= $dripDealerMode ? 'save_dealer_drip' : 'save_all' ?>">
    <?php if ($dripDealerMode && $dripDealerId > 0): ?>
        <input type="hidden" name="dealer_texts_id" value="<?= $dripDealerId ?>">
    <?php endif; ?>

    <div class="section-label">Сообщения цепочки</div>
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
                    <?php
                    $dripImgId = 'drip_step_img_' . (int) $i;
                    $stepImgRaw = implode("\n", is_array($step['image_tokens'] ?? null) ? $step['image_tokens'] : []);
                    adminMediaTokenField($dripImgId, 'Коды фото', 'image', 'image_tokens[]', $stepImgRaw, 'textarea');
                    echo adminMediaTokensMultilineWarningHtml($base, $stepImgRaw);
                    ?>

                    <?php
                    $dripVidId = 'drip_step_video_' . (int) $i;
                    adminMediaTokenField(
                        $dripVidId,
                        'Код видео',
                        'video',
                        'video_token[]',
                        (string) ($step['video_token'] ?? '')
                    );
                    ?>
                    <?= adminMediaTokenWarningHtml($base, (string) ($step['video_token'] ?? '')) ?>

                    <?php
                    $dripFileId = 'drip_step_file_' . (int) $i;
                    adminMediaTokenField(
                        $dripFileId,
                        'Код документа',
                        'file',
                        'file_token[]',
                        (string) ($step['file_token'] ?? '')
                    );
                    ?>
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
                <?php adminMediaTokenField('drip_new_images', 'Коды фото', 'image', 'new_image_tokens', '', 'textarea'); ?>

                <?php adminMediaTokenField('drip_new_video', 'Код видео', 'video', 'new_video_token', ''); ?>

                <?php adminMediaTokenField('drip_new_file', 'Код документа', 'file', 'new_file_token', ''); ?>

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