<?php
/** @var array<string, mixed>|null $editDealer */
/** @var array{id: int, login: string, role: string, dealer_id: int|null}|null $dealerAdminAccount */
/** @var PDO|null $pdo */
/** @var string $dealerPanel */
$dealerOn = $editDealer === null || !empty($editDealer['is_active']);
$phoneValue = (string) ($editDealer['phone'] ?? '');
if ($phoneValue !== '') {
    $phoneValue = DealerService::normalizePhone($phoneValue);
}
$adminAccountsReady = $pdo !== null && AdminAuth::tableReady($pdo);
$dealerAdminLogin = $dealerAdminAccount !== null ? (string) $dealerAdminAccount['login'] : '';
$dealerAdminAccountId = $dealerAdminAccount !== null ? (int) $dealerAdminAccount['id'] : 0;
?>
<form method="post" class="card form-stack" id="dealerCardForm"
      data-admin-account-id="<?= $dealerAdminAccountId ?>">
    <input type="hidden" name="tab" value="dealers">
    <input type="hidden" name="action" value="save_dealer">
    <input type="hidden" name="dealer_panel" value="<?= adminH($dealerPanel === 'tags' ? 'tags' : 'main') ?>">
    <?php if ($editDealer !== null): ?>
        <input type="hidden" name="dealer_id" value="<?= (int) ($editDealer['id'] ?? 0) ?>">
    <?php endif; ?>

    <?php adminToggleSwitch('is_active', $dealerOn, 'dealer_is_active', 'Включён'); ?>
    <p class="field-hint">Выключенный дилер не показывается в выборе города и не участвует в маршрутизации.</p>

    <label class="field-label" for="name">Название</label>
    <input type="text" id="name" name="name" required maxlength="255"
           value="<?= adminH((string) ($editDealer['name'] ?? '')) ?>"
           data-msg-required="Укажите название">

    <label class="field-label" for="city_name">Город</label>
    <input type="text" id="city_name" name="city_name" required maxlength="128"
           value="<?= adminH((string) ($editDealer['city_name'] ?? '')) ?>"
           data-msg-required="Укажите город">
    <p class="field-hint">Подпись на кнопке выбора города в боте. Служебный код в базе создаётся из <strong>названия</strong><?php if ($editDealer !== null && !empty($editDealer['slug'])): ?> — сейчас <code><?= adminH((string) $editDealer['slug']) ?></code><?php endif; ?>.</p>

    <label class="field-label" for="phone">Телефон</label>
    <input type="tel" id="phone" name="phone" class="js-phone-mask" inputmode="tel" autocomplete="tel"
           placeholder="+7 900 123-45-67" maxlength="16"
           value="<?= adminH($phoneValue) ?>">

    <label class="field-label" for="email">Email</label>
    <input type="email" id="email" name="email" autocomplete="email"
           value="<?= adminH((string) ($editDealer['email'] ?? '')) ?>"
           data-msg-invalid="Укажите корректный email">

    <label class="field-label" for="contact_person">Контактное лицо</label>
    <input type="text" id="contact_person" name="contact_person" maxlength="255"
           value="<?= adminH((string) ($editDealer['contact_person'] ?? '')) ?>">

    <label class="field-label" for="address">Адрес</label>
    <textarea id="address" name="address" rows="2"><?= adminH((string) ($editDealer['address'] ?? '')) ?></textarea>

    <label class="field-label" for="website">Сайт</label>
    <input type="url" id="website" name="website" placeholder="https://"
           value="<?= adminH((string) ($editDealer['website'] ?? '')) ?>"
           data-msg-url="Укажите адрес сайта (https://…)">

    <label class="field-label" for="social_group_url">Группа в соцсетях</label>
    <input type="url" id="social_group_url" name="social_group_url" placeholder="https://"
           value="<?= adminH((string) ($editDealer['social_group_url'] ?? '')) ?>"
           data-msg-url="Укажите ссылку на группу (https://…)">

    <label class="field-label" for="max_profile_url">Профиль MAX</label>
    <input type="url" id="max_profile_url" name="max_profile_url" placeholder="https://"
           value="<?= adminH((string) ($editDealer['max_profile_url'] ?? '')) ?>"
           data-msg-url="Укажите ссылку на профиль MAX (https://…)">

    <label class="field-label" for="max_group_chat_id">ID группы MAX</label>
    <input type="text" id="max_group_chat_id" name="max_group_chat_id" inputmode="numeric"
           pattern="-?[0-9]+"
           value="<?= adminH((string) ($editDealer['max_group_chat_id'] ?? '0')) ?>"
           placeholder="часто отрицательное число"
           data-msg-pattern="Укажите числовой chat_id (для групп может быть со знаком минус)">
    <p class="field-hint">Уведомления о клиентах уходят в эту группу. ID можно взять из списка ниже.</p>
    <?php
    $maxChatsTargetInputId = 'max_group_chat_id';
    require __DIR__ . '/max-chats-picker.php';
    ?>

    <div class="section-label section-label--in-card">CRM</div>

    <label class="field-label" for="bitrix_lead_title">Заголовок лида</label>
    <input type="text" id="bitrix_lead_title" name="bitrix_lead_title" maxlength="255"
           value="<?= adminH((string) ($editDealer['bitrix_lead_title'] ?? '')) ?>"
           placeholder="Лид из MAX">
    <p class="field-hint">Общее для всех CRM: сейчас подставляется в Битрикс24 при создании лида; для amoCRM — то же значение, когда включим интеграцию.</p>

    <label class="field-label" for="bitrix_webhook_url">Битрикс24 (входящий вебхук)</label>
    <div class="js-bitrix-check-root field-with-action__row integration-field-row">
        <input type="url" id="bitrix_webhook_url" name="bitrix_webhook_url" class="js-bitrix-webhook-url"
               value="<?= adminH((string) ($editDealer['bitrix_webhook_url'] ?? '')) ?>"
               placeholder="https://ваш-портал.bitrix24.ru/rest/…/"
               data-msg-url="Укажите URL вебхука (https://…)">
        <button type="button" class="btn btn--ghost btn--sm js-bitrix-webhook-check">Проверить</button>
    </div>
    <div class="integration-status js-bitrix-webhook-status" data-state="idle" aria-live="polite">
        <span class="integration-status__dot" aria-hidden="true"></span>
        <span class="integration-status__text">Укажите URL и нажмите «Проверить»</span>
    </div>

    <label class="field-label" for="dealer_bitrix_source_id">SOURCE_ID (необязательно)</label>
    <input type="text" id="dealer_bitrix_source_id" name="bitrix_source_id" maxlength="64"
           value="<?= adminH((string) ($editDealer['bitrix_source_id'] ?? '')) ?>"
           placeholder="">
    <p class="field-hint">Пусто — из глобальных настроек в «Подключение бота».</p>

    <label class="field-label" for="dealer_bitrix_source_description">SOURCE_DESCRIPTION (необязательно)</label>
    <input type="text" id="dealer_bitrix_source_description" name="bitrix_source_description" maxlength="255"
           value="<?= adminH((string) ($editDealer['bitrix_source_description'] ?? '')) ?>"
           placeholder="">
    <p class="field-hint">Пусто — подставится глобальное значение (например MAX).</p>

    <label class="field-label" for="amo_crm_webhook_url">amoCRM (входящий вебхук)</label>
    <input type="url" id="amo_crm_webhook_url" name="amo_crm_webhook_url"
           value="<?= adminH((string) ($editDealer['amo_crm_webhook_url'] ?? '')) ?>"
           placeholder="https://…"
           data-msg-url="Укажите URL вебхука amoCRM (https://…)">
    <p class="field-hint">Поле сохраняется для будущей интеграции — отправка лидов из бота в amoCRM пока не выполняется.</p>

    <?php if ($adminAccountsReady): ?>
        <div class="dealer-access">
        <div class="section-label section-label--in-card">Доступ в панель</div>
        <p class="field-hint dealer-access__intro">Учётка дилера для входа в админку (роль «дилер»). Логин — латиница и цифры, без пробелов.</p>
        <div class="field-with-action">
            <label class="field-label" for="dealer_admin_login">Логин</label>
            <div class="field-with-action__row">
                <input type="text" id="dealer_admin_login" name="dealer_admin_login" maxlength="64"
                       class="js-dealer-admin-login" autocomplete="off" spellcheck="false" autocapitalize="off"
                       pattern="[a-z0-9]{3,64}"
                       placeholder="например roomsetchel"
                       value="<?= adminH($dealerAdminLogin) ?>"
                       data-msg-pattern="Логин: латиница и цифры, от 3 символов">
                <button type="button" class="btn btn--ghost btn--sm js-dealer-gen-login">
                    Сгенерировать
                </button>
            </div>
        </div>
        <div class="field-with-action">
            <label class="field-label" for="dealer_admin_password">Пароль</label>
            <div class="field-with-action__row">
                <input type="text" id="dealer_admin_password" name="dealer_admin_password"
                       class="js-dealer-admin-password" autocomplete="new-password"
                       maxlength="64" spellcheck="false"
                       placeholder="<?= $dealerAdminAccount !== null
                           ? 'Пусто — не менять текущий'
                           : 'Сгенерируйте или введите' ?>">
                <button type="button" class="btn btn--ghost btn--sm js-dealer-gen-password">
                    Сгенерировать
                </button>
            </div>
        </div>
        </div>
    <?php else: ?>
        <p class="field-hint">Учётные записи дилеров станут доступны после установки схемы БД (таблица admin_accounts).</p>
    <?php endif; ?>

    <div class="btn-row">
        <button type="submit" class="btn"><?= $editDealer === null ? 'Добавить' : 'Сохранить' ?></button>
        <a class="btn btn--ghost" href="?tab=dealers">Отмена</a>
    </div>
</form>