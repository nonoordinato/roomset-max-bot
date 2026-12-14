<?php
/** @var string $loginError */
?>
<header class="top top--auth">
    <div>
        <div class="brand">Room Set</div>
        <div class="brand-sub">Панель управления ботом MAX</div>
    </div>
</header>

<div class="login-box card card--login">
    <h1 class="page-title">Вход</h1>
    <p class="lead lead--tight">Логин и пароль выдаёт администратор сети.</p>
    <?php if ($loginError !== ''): ?>
        <div class="alert alert--err login-error" role="alert">
            <strong class="alert-title">Не удалось войти</strong>
            <p class="alert-body"><?= adminH($loginError) ?></p>
        </div>
    <?php endif; ?>
    <form method="post" class="form-stack js-validate-form" novalidate>
        <input type="hidden" name="action" value="login">
        <div class="field">
            <label class="field-label" for="login">Логин</label>
            <input type="text" id="login" name="login" required autocomplete="username" autocapitalize="off" spellcheck="false"
                   placeholder="Ваш логин"
                   data-msg-required="Укажите логин">
            <p class="field-error" id="login-error" hidden></p>
        </div>
        <div class="field">
            <label class="field-label" for="password">Пароль</label>
            <input type="password" id="password" name="password" required autocomplete="current-password"
                   placeholder="Ваш пароль"
                   data-msg-required="Укажите пароль">
            <p class="field-error" id="password-error" hidden></p>
        </div>
        <button type="submit" class="btn btn--block">Войти</button>
    </form>
</div>