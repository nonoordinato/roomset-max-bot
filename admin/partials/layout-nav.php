<?php
/** @var string $tab */
/** @var int $funnelMediaBrokenCount */
/** @var int $dripMediaBrokenCount */
/** @var bool $dbSchemaReady */
/** @var bool $dealerFormMode */
/** @var int $dealerTextsId */
$showDealers = !empty($dbSchemaReady) && adminCanAccessTab('dealers');
$dealerFormMode = $dealerFormMode ?? false;
$dealerTextsId = (int) ($dealerTextsId ?? 0);
$dealerNavListActive = $tab === 'dealers' && !$dealerFormMode && $dealerTextsId <= 0;
?>
<nav class="side-nav" aria-label="Разделы панели">
    <div class="side-nav-group">
        <span class="side-nav-label">Контент ROOM SET</span>
        <?= adminNavTab($tab, 'funnel', 'Воронка', $funnelMediaBrokenCount) ?>
        <?= adminNavTab($tab, 'drip', 'Рассылки', $dripMediaBrokenCount) ?>
    </div>
    <div class="side-nav-group">
        <span class="side-nav-label">Клиенты</span>
        <?= adminNavTab($tab, 'users', 'Список клиентов') ?>
    </div>
    <div class="side-nav-group">
        <span class="side-nav-label">Аналитика</span>
        <?= adminNavTab($tab, 'analytics', 'Источники') ?>
    </div>
    <?php if ($showDealers): ?>
    <div class="side-nav-group">
        <span class="side-nav-label">Дилеры</span>
        <?= adminNavLink('?tab=dealers', 'Список дилеров', $dealerNavListActive) ?>
    </div>
    <?php endif; ?>
    <div class="side-nav-group">
        <span class="side-nav-label">Система</span>
        <?= adminNavTab($tab, 'webhook', 'Подключение бота') ?>
        <?= adminNavTab($tab, 'log', 'Журнал') ?>
        <?php if (adminCanAccessTab('data')): ?>
            <?= adminNavTab($tab, 'data', 'Служебное') ?>
        <?php endif; ?>
    </div>
    <div class="side-nav-group">
        <span class="side-nav-label">Аккаунт</span>
        <?= adminNavTab($tab, 'settings', 'Настройки') ?>
    </div>
</nav>