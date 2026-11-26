<?php
/** @var array<string, mixed> $dealerTextsDealer */
/** @var int $dealerTextsId */
/** @var string $dealerTextsPanel */
/** @var array<string, mixed>|null $dealerFunnelForm */
/** @var list<array<string, mixed>> $dealerDripSteps */
/** @var bool $dealerDripHasOverride */
/** @var string $base */
/** @var string $funnelPath */
/** @var array<string, mixed> $config */
/** @var list<array<string, mixed>> $steps */
/** @var bool $dbSchemaReady */
$dealerLabel = trim((string) ($dealerTextsDealer['name'] ?? ''));
if ($dealerLabel === '') {
    $dealerLabel = trim((string) ($dealerTextsDealer['city_name'] ?? ''));
}
if ($dealerLabel === '') {
    $dealerLabel = 'Без названия';
}
?>
<?php adminPageTitleRowOpen('?tab=dealers', 'К списку дилеров'); ?>
<h1 class="page-title page-title--in-row">Воронки: <?= adminH($dealerLabel) ?></h1>
<?php adminPageTitleRowClose(); ?>
<?php
$panelCrumbLabel = $dealerTextsPanel === 'drip' ? 'Рассылки' : 'Воронка';
adminBreadcrumbs([
    ['label' => 'Список дилеров', 'href' => '?tab=dealers'],
    [
        'label' => $dealerLabel,
        'href' => '?tab=dealers&edit_dealer=' . (int) $dealerTextsId,
    ],
    ['label' => $panelCrumbLabel],
]);
?>
<p class="lead">Воронка и автоматические рассылки после контакта для клиентов этого дилера. Пустые поля воронки в боте подтягиваются из глобальной; рассылка без своей цепочки — из глобальной.</p>

<?php require __DIR__ . '/dealers-texts-tabs.php'; ?>

<?php if ($dealerTextsPanel === 'drip'): ?>
    <?php if (!$dbSchemaReady): ?>
        <div class="alert alert--warn">Для рассылок дилера нужна БД и таблица <code>drip_campaigns</code>. Установите схему в «Служебное».</div>
    <?php endif; ?>
    <?php
    $dripDealerMode = true;
    $dripDealerId = $dealerTextsId;
    $steps = $dealerDripSteps;
    require __DIR__ . '/drip-tab.php';
    ?>
<?php else: ?>
    <?php
    $funnel = $dealerFunnelForm ?? [];
    $funnelDealerMode = true;
    $funnelDealerId = $dealerTextsId;
    require __DIR__ . '/funnel-tab.php';
    ?>
<?php endif; ?>