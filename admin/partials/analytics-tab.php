<?php
/** @var array{total: int, with_contact: int, started_only: int, drip_steps_sent: int} $userStats */
/** @var array{rows: list<array{label: string, total: int, with_contact: int}>, tagged: int, unique_sources: int} $attributionStats */
/** @var list<array<string, mixed>> $users */
/** @var list<array<string, mixed>> $allDealers */
/** @var int $dealerFilter */
?>
<h1 class="page-title">Источники трафика</h1>
<p class="lead">Откуда клиенты переходят в бота: метки из ссылок MAX (deeplink). Полный список клиентов — в разделе <a href="?tab=users">Список клиентов</a>.</p>

<?php
$filterTab = 'analytics';
require __DIR__ . '/dealers-filter-form.php';
?>

<div class="stats">
    <div class="stat"><strong><?= (int) $userStats['total'] ?></strong><span>клиентов</span></div>
    <div class="stat"><strong><?= (int) $attributionStats['tagged'] ?></strong><span>с меткой</span></div>
    <div class="stat"><strong><?= (int) $attributionStats['unique_sources'] ?></strong><span>разных меток</span></div>
    <div class="stat"><strong><?= (int) $userStats['with_contact'] ?></strong><span>оставили контакт</span></div>
</div>

<div class="section-label">Сводка по меткам</div>
<?php if ($attributionStats['rows'] === []): ?>
    <p class="empty-state">Пока нет клиентов. Метки появятся после переходов по ссылкам с параметром.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Метка</th>
                    <th>Клиентов</th>
                    <th>Контактов</th>
                    <th>Доля контакта</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($attributionStats['rows'] as $row):
                $total = (int) $row['total'];
                $contacts = (int) $row['with_contact'];
                $pct = $total > 0 ? round(100 * $contacts / $total) : 0;
                ?>
                <tr>
                    <td><?= adminH((string) $row['label']) ?></td>
                    <td><?= $total ?></td>
                    <td><?= $contacts ?></td>
                    <td><?= $pct ?>%</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php
$taggedUsers = array_values(array_filter(
    $users,
    static fn (array $u): bool => trim((string) ($u['_source'] ?? '')) !== ''
));
?>
<div class="section-label">Детально по клиентам</div>
<?php if ($taggedUsers === []): ?>
    <p class="empty-state">Пока нет данных о рекламных метках.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Клиент</th><th>Метка</th></tr></thead>
            <tbody>
            <?php foreach ($taggedUsers as $u): ?>
                <tr>
                    <td><?= adminFormatClientCell($u) ?></td>
                    <td><?= adminH((string) ($u['_source'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>