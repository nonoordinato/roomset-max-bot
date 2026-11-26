<?php
/** @var bool $testModeEnabled */
/** @var string $message */
/** @var string $error */
?>
<?php if (!empty($testModeEnabled)): ?>
    <div class="alert alert--warn test-mode-banner">
        <strong class="alert-title">Режим тестирования включён</strong>
        <p class="alert-body">При «Начать» и при контакте клиент сразу получает шоурум, меню и всю цепочку рассылки — без учёта выключенных шагов и задержек по дням. Cron рассылку не отправляет. Выключите в разделе «Служебное» перед продакшеном.</p>
    </div>
<?php endif; ?>

<?php if (!empty($message)): ?><div class="alert alert--ok"><?= adminH((string) $message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><?= adminRenderError((string) $error) ?><?php endif; ?>