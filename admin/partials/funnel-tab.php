<?php

/** @var array<string, mixed> $funnel */

$btnLines = implode("\n", is_array($funnel['start_contact_buttons'] ?? null) ? $funnel['start_contact_buttons'] : []);

$showroomImgLines = implode("\n", is_array($funnel['showroom_image_tokens'] ?? null) ? $funnel['showroom_image_tokens'] : []);

$catalogMode = (string) ($funnel['catalog_mode'] ?? 'link');

$showroomOn = adminFunnelStepEnabled($funnel, 'showroom_enabled');

$menuOn = adminFunnelStepEnabled($funnel, 'menu_enabled');

?>

        <h1 class="page-title">Воронка</h1>

        <p class="lead">Задайте начальные параметры воронки.</p>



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

                        <label class="field-label" for="welcome_image_token">Код фото приветствия</label>

                        <input type="text" name="welcome_image_token" id="welcome_image_token" value="<?= adminH((string) ($funnel['welcome_image_token'] ?? '')) ?>">



                        <label class="field-label" for="welcome_video_token">Код видео приветствия</label>

                        <input type="text" name="welcome_video_token" id="welcome_video_token" value="<?= adminH((string) ($funnel['welcome_video_token'] ?? '')) ?>">

                    </div>

                </div>

            </details>



            <details class="step-card" open>

                <summary><?php adminStepSummaryHead('Шаг 2', $showroomOn, 'после первого контакта'); ?></summary>

                <div class="step-body<?= $showroomOn ? '' : ' step-body--disabled' ?>">

                    <?php adminStepSwitch('showroom_enabled', $showroomOn, 'showroom_enabled', 'Шаг включён'); ?>



                    <label class="field-label" for="showroom_text">Текст шоурума</label>

                    <textarea name="showroom_text" id="showroom_text" rows="6"><?= adminH((string) ($funnel['showroom_text'] ?? '')) ?></textarea>



                    <label class="field-label" for="showroom_image_tokens">Коды фото шоурума</label>

                    <p class="field-hint">По одному коду на строку — короткий token после «Отправить в MAX» (как для фото в приветствии).</p>

                    <textarea name="showroom_image_tokens" id="showroom_image_tokens" rows="2" placeholder="По одному коду на строку"><?= adminH($showroomImgLines) ?></textarea>



                    <label class="field-label" for="showroom_video_token">Код видео шоурума</label>

                    <input type="text" name="showroom_video_token" id="showroom_video_token" value="<?= adminH((string) ($funnel['showroom_video_token'] ?? '')) ?>">



                    <label class="field-label" for="discount_percent">Скидка, %</label>

                    <input type="number" name="discount_percent" id="discount_percent" min="0" max="100" value="<?= (int) ($funnel['discount_percent'] ?? 0) ?>">



                    <label class="field-label" for="discount_days">Скидка действует, дней</label>

                    <input type="number" name="discount_days" id="discount_days" min="0" value="<?= (int) ($funnel['discount_days'] ?? 0) ?>">



                    <label class="field-label" for="discount_text">Текст про скидку</label>

                    <p class="field-hint">Добавляется к тексту шоурума. Подставки: <code>{percent}</code> — процент, <code>{days}</code> — срок в днях. Если процент или дни = 0, блок не отправляется. Пустое поле — стандартная формулировка.</p>

                    <textarea name="discount_text" id="discount_text" rows="3" placeholder="**Скидка {percent}%** действует {days} дн. с момента отправки контакта."><?= adminH((string) ($funnel['discount_text'] ?? '')) ?></textarea>

                </div>

            </details>



            <details class="step-card">

                <summary><?php adminStepSummaryHead('Шаг 3', $menuOn, 'каталог и канал'); ?></summary>

                <div class="step-body<?= $menuOn ? '' : ' step-body--disabled' ?>">

                    <?php adminStepSwitch('menu_enabled', $menuOn, 'menu_enabled', 'Шаг включён'); ?>



                    <label class="field-label" for="post_contact_menu_hint">Подсказка над кнопками</label>

                    <input type="text" name="post_contact_menu_hint" id="post_contact_menu_hint" value="<?= adminH((string) ($funnel['post_contact_menu_hint'] ?? '')) ?>">



                    <label class="field-label" for="catalog_button_text">Текст кнопки каталога</label>

                    <input type="text" name="catalog_button_text" id="catalog_button_text" value="<?= adminH((string) ($funnel['catalog_button_text'] ?? '')) ?>">



                    <label class="field-label" for="catalog_mode">Как отдать каталог</label>

                    <select name="catalog_mode" id="catalog_mode" class="js-catalog-mode">

                        <option value="link" <?= $catalogMode === 'link' ? 'selected' : '' ?>>Ссылка на PDF</option>

                        <option value="file" <?= $catalogMode === 'file' ? 'selected' : '' ?>>Файл во вложении MAX</option>

                    </select>



                    <div class="js-catalog-fields js-catalog-fields--link" data-catalog-mode="link"<?= $catalogMode === 'file' ? ' hidden' : '' ?>>

                        <label class="field-label" for="catalog_pdf_url">Ссылка на PDF</label>

                        <input type="url" name="catalog_pdf_url" id="catalog_pdf_url" value="<?= adminH((string) ($funnel['catalog_pdf_url'] ?? '')) ?>">



                        <label class="field-label" for="catalog_link_text">Текст перед ссылкой</label>

                        <input type="text" name="catalog_link_text" id="catalog_link_text" value="<?= adminH((string) ($funnel['catalog_link_text'] ?? '')) ?>">



                        <label class="field-label" for="catalog_text">Текст каталога, если ссылка не задана</label>

                        <p class="field-hint">Запасной вариант: уходит в чат, когда клиент нажимает «Получить каталог», а ссылка на PDF пустая (и в режиме «Файл во вложении» не задан код файла). Можно перечислить позиции текстом или дать инструкцию «напишите нам — пришлём каталог». Если поле пустое, бот отправит «Каталог пока пуст.»</p>

                        <textarea name="catalog_text" id="catalog_text" rows="4"><?= adminH((string) ($funnel['catalog_text'] ?? '')) ?></textarea>

                    </div>



                    <div class="js-catalog-fields js-catalog-fields--file" data-catalog-mode="file"<?= $catalogMode !== 'file' ? ' hidden' : '' ?>>

                        <label class="field-label" for="catalog_file_token">Код файла каталога</label>

                        <input type="text" name="catalog_file_token" id="catalog_file_token" value="<?= adminH((string) ($funnel['catalog_file_token'] ?? '')) ?>">

                        <p class="field-hint">Загрузите PDF через «Отправить в MAX» (тип «Документ») и вставьте код сюда.</p>



                        <label class="field-label" for="catalog_file_caption">Подпись к файлу</label>

                        <input type="text" name="catalog_file_caption" id="catalog_file_caption" value="<?= adminH((string) ($funnel['catalog_file_caption'] ?? '')) ?>">

                    </div>



                    <label class="field-label" for="channel_url">Ссылка на канал MAX</label>

                    <input type="url" name="channel_url" id="channel_url" value="<?= adminH((string) ($funnel['channel_url'] ?? '')) ?>">



                    <label class="field-label" for="channel_button_text">Текст кнопки канала</label>

                    <input type="text" name="channel_button_text" id="channel_button_text" value="<?= adminH((string) ($funnel['channel_button_text'] ?? '')) ?>">

                    <p class="field-hint">Если ссылка на канал пустая, кнопка канала не показывается.</p>

                </div>

            </details>



            <input type="hidden" name="format" value="<?= adminH((string) ($funnel['format'] ?? 'markdown')) ?>">



            <button type="submit" class="btn">Сохранить воронку</button>

        </form>

