<?php
/** @var array<string, mixed>|null $editDealer */
/** @var int $editDealerId */
/** @var bool $dealerNew */
/** @var string $dealerPanel */
/** @var array{id: int, login: string, role: string, dealer_id: int|null}|null $dealerAdminAccount */
/** @var bool $dbSchemaReady */
/** @var PDO|null $pdo */
?>
<?php if ($editDealerId > 0 && $editDealer === null): ?>
    <?php adminPageTitleRowOpen('?tab=dealers', 'К списку дилеров'); ?>
    <h1 class="page-title page-title--in-row">Дилер не найден</h1>
    <?php adminPageTitleRowClose(); ?>
    <?php
    adminBreadcrumbs([
        ['label' => 'Список дилеров', 'href' => '?tab=dealers'],
        ['label' => 'Дилер не найден'],
    ]);
    ?>
    <p class="empty-state">Запись отсутствует или удалена.</p>
<?php else: ?>
    <?php adminPageTitleRowOpen('?tab=dealers', 'К списку дилеров'); ?>
    <h1 class="page-title page-title--in-row"><?= $editDealer !== null
        ? 'Дилер: ' . adminH((string) ($editDealer['name'] ?? $editDealer['city_name'] ?? 'Без названия'))
        : 'Новый дилер' ?></h1>
    <?php adminPageTitleRowClose(); ?>
    <?php
    $dealerCrumbName = $editDealer !== null
        ? trim((string) ($editDealer['name'] ?? ''))
        : '';
    if ($dealerCrumbName === '' && $editDealer !== null) {
        $dealerCrumbName = trim((string) ($editDealer['city_name'] ?? 'Без названия'));
    }
    $formCrumbs = [
        ['label' => 'Список дилеров', 'href' => '?tab=dealers'],
    ];
    if ($editDealer !== null) {
        $formCrumbs[] = [
            'label' => $dealerCrumbName,
            'href' => '?tab=dealers&edit_dealer=' . (int) $editDealerId . '&dealer_panel=main',
        ];
        $formCrumbs[] = [
            'label' => $dealerPanel === 'tags' ? 'Метки' : 'Основное',
        ];
    } else {
        $formCrumbs[] = ['label' => 'Новый дилер'];
    }
    adminBreadcrumbs($formCrumbs);
    ?>
    <?php
    $editIsNetwork = $editDealer !== null && DealerService::isNetworkOwnerDealer($editDealer);
    ?>
    <p class="lead"><?= $editDealer !== null
        ? ($editIsNetwork
            ? 'Головная запись сети Room Set: воронка, группа MAX и Битрикс для ваших клиентов. Удалить нельзя.'
            : 'Карточка партнёра, доступ в панель и метки в ссылках.')
        : 'Заполните основные данные — метки ссылок появятся после сохранения.' ?></p>
    <?php if ($editIsNetwork): ?>
        <div class="alert alert--ok">
            <strong class="alert-title">Владелец · Room Set</strong>
            <p class="alert-body">Воронку и рассылки правите только в <a href="?tab=funnel">Контент ROOM SET</a> — это единый источник правды. Здесь — группа MAX, Битрикс, контакты и метки. Удалить запись нельзя.</p>
        </div>
    <?php endif; ?>

    <?php if ($editDealer !== null): ?>
        <?php require __DIR__ . '/dealers-form-tabs.php'; ?>
    <?php endif; ?>

    <?php if ($editDealer === null || $dealerPanel === 'main'): ?>
        <?php require __DIR__ . '/dealers-card-form.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/dealers-deeplinks-section.php'; ?>
    <?php endif; ?>
<?php endif; ?>