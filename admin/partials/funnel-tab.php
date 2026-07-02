<?php

/** @var array<string, mixed> $funnel */
/** @var string $base */

require_once dirname(__DIR__, 2) . '/src/FunnelContent.php';

$btnLines = implode("\n", is_array($funnel['start_contact_buttons'] ?? null) ? $funnel['start_contact_buttons'] : []);

$followUpImgLines = implode("\n", is_array($funnel['showroom_image_tokens'] ?? null) ? $funnel['showroom_image_tokens'] : []);

$step2On = adminFunnelStepEnabled($funnel, 'showroom_enabled');

$step3On = adminFunnelStepEnabled($funnel, 'menu_enabled');

$menuButtons = is_array($funnel['menu_buttons'] ?? null) ? $funnel['menu_buttons'] : [];

while (count($menuButtons) < FunnelContent::MAX_MENU_BUTTONS) {
    $menuButtons[] = FunnelContent::emptyMenuButton(count($menuButtons));
}

$funnelMediaBanner = adminMediaHealthBannerHtml($base, $funnelMediaTokens);

?>

        <h1 class="page-title">Воронка</h1>

        <p class="lead">Задайте начальные параметры воронки.</p>

        <?= $funnelMediaBanner ?>

        <div class="section-label">Загрузка файлов в MAX</div>

        <p class="field-hint">Файлы можно использовать в сообщениях MAX как вложение.</p>

        <div class="card">

            <ol class="workflow">

                <li>Выберите тип и файл → <strong>Отправить в MAX</strong>.</li>

                <li>Скопируйте код и вставьте в поле «Код фото», «Код видео» или «Код документа» в блоках ниже.</li>

            </ol>

            <form class="js-upload-form" data-result-id="funnelUploadResult" data-copy-id="funnelCopyTokenBtn" enctype="multipart/form-data">

                <label class="field-label" for="funnelUploadType">Тип файла</label>

                <select name="type" id="funnelUploadType" class="js-upload-type">

                    <option value="image">Фото</option>

                    <option value="video">Видео</option>

                    <option value="file">Документ</option>

                </select>

                <label class="field-label" for="funnelUploadFile">Файл</label>

                <input type="file" name="file" id="funnelUploadFile" class="js-upload-file" required>

                <button type="submit" class="btn">Отправить в MAX</button>

            </form>

            <div class="upload-actions">

                <span class="field-label" style="margin:0">Результат загрузки</span>

                <button type="button" class="btn btn--ghost js-copy-token" id="funnelCopyTokenBtn" hidden>Скопировать код</button>

            </div>

            <pre id="funnelUploadResult" class="upload-result js-upload-result"></pre>

        </div>



        <form method="post">

            <input type="hidden" name="tab" value="funnel">

            <input type="hidden" name="action" value="save_funnel">



            <details class="step-card" open>

                <summary><?php adminStepSummaryHead('Старт бота', null, 'приветствие и кнопки контакта'); ?></summary>

                <div class="step-body">

                    <label class="field-label" for="welcome_text">Текст приветствия</label>

                    <textarea name="welcome_text" id="welcome_text" rows="4"><?= adminH((string) ($funnel['welcome_text'] ?? '')) ?></textarea>



                    <label class="field-label" for="start_contact_buttons">Подписи кнопок «Оставить контакт»</label>

                    <textarea name="start_contact_buttons" id="start_contact_buttons" rows="3" placeholder="По одной кнопке на строку"><?= adminH($btnLines) ?></textarea>

                    <p class="field-hint">Обе кнопки запрашивают контакт — MAX не различает, какую нажали.</p>



                    <div class="attachments-block">

                        <p class="attachments-intro">Вложения необязательны. Код скопируйте и вставьте из блока «Загрузка файлов в MAX» выше.</p>

                        <label class="field-label" for="welcome_image_token">Код фото</label>

                        <input type="text" name="welcome_image_token" id="welcome_image_token" value="<?= adminH((string) ($funnel['welcome_image_token'] ?? '')) ?>">
                        <?= adminMediaTokenWarningHtml($base, (string) ($funnel['welcome_image_token'] ?? '')) ?>



                        <label class="field-label" for="welcome_video_token">Код видео</label>

                        <input type="text" name="welcome_video_token" id="welcome_video_token" value="<?= adminH((string) ($funnel['welcome_video_token'] ?? '')) ?>">
                        <?= adminMediaTokenWarningHtml($base, (string) ($funnel['welcome_video_token'] ?? '')) ?>

                    </div>

                </div>

            </details>



            <details class="step-card" open>

                <summary><?php adminStepSummaryHead('Шаг 2', $step2On, 'сообщение после первого контакта'); ?></summary>

                <div class="step-body<?= $step2On ? '' : ' step-body--disabled' ?>">

                    <?php adminStepSwitch('showroom_enabled', $step2On, 'showroom_enabled', 'Шаг включён'); ?>



                    <label class="field-label" for="showroom_text">Основной текст</label>

                    <textarea name="showroom_text" id="showroom_text" rows="6" placeholder="Любой текст: адрес, условия, описание услуги…"><?= adminH((string) ($funnel['showroom_text'] ?? '')) ?></textarea>



                    <label class="field-label" for="showroom_image_tokens">Коды фото</label>

                    <p class="field-hint">По одному коду на строку.</p>

                    <textarea name="showroom_image_tokens" id="showroom_image_tokens" rows="2" placeholder="По одному коду на строку"><?= adminH($followUpImgLines) ?></textarea>
                    <?= adminMediaTokensMultilineWarningHtml($base, $followUpImgLines) ?>



                    <label class="field-label" for="showroom_video_token">Код видео</label>

                    <input type="text" name="showroom_video_token" id="showroom_video_token" value="<?= adminH((string) ($funnel['showroom_video_token'] ?? '')) ?>">
                    <?= adminMediaTokenWarningHtml($base, (string) ($funnel['showroom_video_token'] ?? '')) ?>



                    <label class="field-label" for="discount_text">Дополнительный абзац (необязательно)</label>

                    <p class="field-hint">Добавляется после основного текста отдельным блоком. Может быть любым: скидка, призыв, контакты. Подстановки <code>{percent}</code> и <code>{days}</code> — из полей ниже; если не нужны, просто не используйте их в тексте. Пустое поле — дополнительный абзац не отправляется.</p>

                    <textarea name="discount_text" id="discount_text" rows="3" placeholder="Например: **Скидка {percent}%** действует {days} дн.&#10;Или любой другой текст без подстановок."><?= adminH((string) ($funnel['discount_text'] ?? '')) ?></textarea>



                    <label class="field-label" for="discount_percent">Число для {percent}</label>

                    <input type="number" name="discount_percent" id="discount_percent" min="0" max="100" value="<?= (int) ($funnel['discount_percent'] ?? 0) ?>">



                    <label class="field-label" for="discount_days">Число для {days}</label>

                    <input type="number" name="discount_days" id="discount_days" min="0" value="<?= (int) ($funnel['discount_days'] ?? 0) ?>">

                </div>

            </details>



            <details class="step-card">

                <summary><?php adminStepSummaryHead('Шаг 3', $step3On, 'кнопки действий'); ?></summary>

                <div class="step-body<?= $step3On ? '' : ' step-body--disabled' ?>">

                    <?php adminStepSwitch('menu_enabled', $step3On, 'menu_enabled', 'Шаг включён'); ?>



                    <label class="field-label" for="post_contact_menu_hint">Текст над кнопками</label>

                    <input type="text" name="post_contact_menu_hint" id="post_contact_menu_hint" value="<?= adminH((string) ($funnel['post_contact_menu_hint'] ?? '')) ?>" placeholder="Выберите действие:">

                    <p class="field-hint">До <?= (int) FunnelContent::MAX_MENU_BUTTONS ?> кнопок. Пустая подпись — кнопка не показывается.</p>



                    <?php foreach ($menuButtons as $i => $mb):

                        $kind = (string) ($mb['kind'] ?? 'link');

                        $replyMode = (string) ($mb['reply_mode'] ?? 'text');

                        ?>

                        <div class="menu-btn-block js-menu-btn-block" data-index="<?= (int) $i ?>">

                            <p class="attachments-intro"><strong>Кнопка <?= (int) $i + 1 ?></strong></p>

                            <label class="field-label" for="menu_btn_label_<?= (int) $i ?>">Подпись на кнопке</label>

                            <input type="text" name="menu_btn_label[]" id="menu_btn_label_<?= (int) $i ?>" value="<?= adminH((string) ($mb['label'] ?? '')) ?>" placeholder="Например: Наш сайт">



                            <label class="field-label" for="menu_btn_kind_<?= (int) $i ?>">Действие</label>

                            <select name="menu_btn_kind[]" id="menu_btn_kind_<?= (int) $i ?>" class="js-menu-btn-kind">

                                <option value="link" <?= $kind === 'link' ? 'selected' : '' ?>>Открыть ссылку</option>

                                <option value="reply" <?= $kind === 'reply' ? 'selected' : '' ?>>Отправить ответ в чат</option>

                            </select>



                            <div class="js-menu-btn-link"<?= $kind !== 'link' ? ' hidden' : '' ?>>

                                <label class="field-label" for="menu_btn_url_<?= (int) $i ?>">Ссылка</label>

                                <input type="url" name="menu_btn_url[]" id="menu_btn_url_<?= (int) $i ?>" value="<?= adminH((string) ($mb['url'] ?? '')) ?>" placeholder="https://сайт.ru, VK, облако, канал MAX…">

                            </div>



                            <div class="js-menu-btn-reply"<?= $kind !== 'reply' ? ' hidden' : '' ?>>

                                <label class="field-label" for="menu_btn_reply_mode_<?= (int) $i ?>">Что отправить по нажатию</label>

                                <select name="menu_btn_reply_mode[]" id="menu_btn_reply_mode_<?= (int) $i ?>" class="js-menu-btn-reply-mode">

                                    <option value="text" <?= $replyMode === 'text' ? 'selected' : '' ?>>Только текст</option>

                                    <option value="url" <?= $replyMode === 'url' ? 'selected' : '' ?>>Текст и ссылка</option>

                                    <option value="file" <?= $replyMode === 'file' ? 'selected' : '' ?>>Файл из MAX</option>

                                </select>



                                <div class="js-menu-reply-text"<?= $replyMode !== 'text' ? ' hidden' : '' ?>>

                                    <label class="field-label" for="menu_btn_reply_text_<?= (int) $i ?>">Текст ответа</label>

                                    <textarea name="menu_btn_reply_text[]" id="menu_btn_reply_text_<?= (int) $i ?>" rows="3"><?= adminH((string) ($mb['reply_text'] ?? '')) ?></textarea>

                                </div>



                                <div class="js-menu-reply-url"<?= $replyMode !== 'url' ? ' hidden' : '' ?>>

                                    <label class="field-label" for="menu_btn_reply_url_caption_<?= (int) $i ?>">Текст перед ссылкой</label>

                                    <input type="text" name="menu_btn_reply_url_caption[]" id="menu_btn_reply_url_caption_<?= (int) $i ?>" value="<?= adminH((string) ($mb['reply_url_caption'] ?? '')) ?>">

                                    <label class="field-label" for="menu_btn_reply_url_<?= (int) $i ?>">Ссылка</label>

                                    <input type="url" name="menu_btn_reply_url[]" id="menu_btn_reply_url_<?= (int) $i ?>" value="<?= adminH((string) ($mb['reply_url'] ?? '')) ?>">

                                </div>



                                <div class="js-menu-reply-file"<?= $replyMode !== 'file' ? ' hidden' : '' ?>>

                                    <label class="field-label" for="menu_btn_reply_file_token_<?= (int) $i ?>">Код файла</label>

                                    <input type="text" name="menu_btn_reply_file_token[]" id="menu_btn_reply_file_token_<?= (int) $i ?>" value="<?= adminH((string) ($mb['reply_file_token'] ?? '')) ?>">
                                    <?= adminMediaTokenWarningHtml($base, (string) ($mb['reply_file_token'] ?? '')) ?>

                                    <label class="field-label" for="menu_btn_reply_file_caption_<?= (int) $i ?>">Подпись к файлу</label>

                                    <input type="text" name="menu_btn_reply_file_caption[]" id="menu_btn_reply_file_caption_<?= (int) $i ?>" value="<?= adminH((string) ($mb['reply_file_caption'] ?? '')) ?>">

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </details>



            <input type="hidden" name="format" value="<?= adminH((string) ($funnel['format'] ?? 'markdown')) ?>">



            <button type="submit" class="btn">Сохранить воронку</button>

        </form>

