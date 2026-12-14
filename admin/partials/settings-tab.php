<?php
/** @var array{id: int, login: string, role: string, dealer_id: int|null}|null $adminUser */
$adminUser = $adminUser ?? adminCurrentUser();
$settingsLogin = (string) ($_POST['login'] ?? ($adminUser['login'] ?? ''));
?>
<h1 class="page-title">Настройки</h1>
<p class="lead">Логин и пароль вашей учётной записи. Для сохранения нужен текущий пароль.</p>

<div class="section-label">Учётная запись</div>
<form method="post" class="card form-stack" id="settingsAccountForm">
    <input type="hidden" name="tab" value="settings">
    <input type="hidden" name="action" value="save_account">
    <label class="field-label" for="settings_login">Логин</label>
    <input type="text" id="settings_login" name="login" required maxlength="64" autocomplete="username"
           value="<?= adminH($settingsLogin) ?>"
           data-msg-required="Укажите логин">
    <label class="field-label" for="settings_current_password">Текущий пароль</label>
    <input type="password" id="settings_current_password" name="current_password" required
           autocomplete="current-password" data-msg-required="Введите текущий пароль">
    <p class="field-hint">Подтверждает, что меняете именно вы.</p>
    <p class="field-hint" style="margin-top:1.25rem"><strong>Новый пароль</strong> — оставьте пустым, если меняете только логин.</p>
    <div class="field-with-action">
        <label class="field-label" for="settings_new_password">Новый пароль</label>
        <div class="field-with-action__row">
            <input type="text" id="settings_new_password" name="new_password"
                   class="js-settings-new-password" autocomplete="new-password"
                   maxlength="64" spellcheck="false"
                   placeholder="Сгенерируйте или введите">
            <button type="button" class="btn btn--ghost btn--sm js-settings-gen-password">
                Сгенерировать
            </button>
        </div>
    </div>
    <label class="field-label" for="settings_new_password_confirm">Повтор нового пароля</label>
    <input type="text" id="settings_new_password_confirm" name="new_password_confirm"
           class="js-settings-new-password-confirm" autocomplete="new-password"
           maxlength="64" spellcheck="false"
           placeholder="Повторите пароль">
    <button type="submit" class="btn">Сохранить</button>
</form>
