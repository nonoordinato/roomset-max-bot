<?php
/** @var array{id: int, login: string, role: string, dealer_id: int|null}|null $adminUser */
/** @var bool $testModeEnabled */
$adminUser = $adminUser ?? adminCurrentUser();
?>
<header class="top">
    <div class="top-main">
        <div class="brand">Room Set</div>
        <div class="brand-sub">Панель управления ботом</div>
    </div>
    <div class="top-user">
        <?php if ($adminUser !== null): ?>
            <span class="top-user-name"><?= adminH($adminUser['login']) ?></span>
            <span class="top-user-role"><?= $adminUser['role'] === 'owner' ? 'Владелец' : 'Дилер' ?></span>
            <a class="btn btn--ghost btn--sm" href="?action=logout">Выйти</a>
        <?php endif; ?>
    </div>
</header>

<?php if (!empty($testModeEnabled)): ?>
    <div class="alert alert--warn test-mode-banner">
        <strong class="alert-title">Режим тестирования включён</strong>
        <p class="alert-body">При «Начать» и при контакте клиент сразу получает шоурум, меню и всю цепочку рассылки — без учёта выключенных шагов и задержек по дням. Cron рассылку не отправляет. Выключите в разделе «Служебное» перед продакшеном.</p>
    </div>
<?php endif; ?>

<?php if (!empty($message)): ?><div class="alert alert--ok"><?= adminH((string) $message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><?= adminRenderError((string) $error) ?><?php endif; ?>