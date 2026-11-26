<?php
/** @var array{ok: bool, label: string, title: string}|null $botHeaderStatus */
?>
<header class="main-top">
    <button type="button" class="menu-toggle" id="menuToggle" aria-expanded="false" aria-controls="adminSidebar">
        <span class="menu-toggle-icon" aria-hidden="true"></span>
        <span class="menu-toggle-label">Меню</span>
    </button>
    <p class="main-top-title">Панель управления ботом MAX</p>
    <?php if (!empty($botHeaderStatus)): ?>
        <?php
        $botOn = !empty($botHeaderStatus['ok']);
        $botStatusClass = $botOn ? 'bot-status--on' : 'bot-status--off';
        ?>
        <a class="bot-status <?= $botStatusClass ?>" href="?tab=webhook"
           title="<?= adminH((string) ($botHeaderStatus['title'] ?? '')) ?>">
            <span class="bot-status__dot" aria-hidden="true"></span>
            <span class="bot-status__label"><?= adminH((string) ($botHeaderStatus['label'] ?? '')) ?></span>
        </a>
    <?php endif; ?>
</header>