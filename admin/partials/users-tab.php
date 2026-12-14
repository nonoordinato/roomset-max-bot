<?php
/** @var array{total: int, with_contact: int, started_only: int, drip_steps_sent: int} $userStats */
/** @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, pages: int, from: int, to: int} $usersPage */
/** @var string $clientScope */
/** @var int $dealerFilter */
/** @var string $sourceFilter */
/** @var list<string> $userSourceOptions */
/** @var list<array<string, mixed>> $allDealers */
/** @var array<int, list<array<string, mixed>>> $dripStepsByDealer */
$sourceFilter = (string) ($sourceFilter ?? '');
?>
<div class="page-head">
    <div class="page-head__main">
        <h1 class="page-title page-title--in-head">Клиенты</h1>
        <p class="lead lead--in-head">Кто открыл бота, оставил контакт и какие сообщения из цепочки уже получил.</p>
    </div>
</div>

<?php require __DIR__ . '/users-filter-form.php'; ?>

<div class="stats stats--clients">
    <div class="stat"><strong><?= (int) $userStats['total'] ?></strong><span>всего</span></div>
    <div class="stat"><strong><?= (int) $userStats['with_contact'] ?></strong><span>оставили контакт</span></div>
    <div class="stat"><strong><?= (int) $userStats['started_only'] ?></strong><span>только открыли</span></div>
    <div class="stat"><strong><?= (int) $userStats['drip_steps_sent'] ?></strong><span>сообщений рассылки</span></div>
</div>

<?php if ($usersPage['total'] === 0): ?>
    <p class="empty-state">Пока нет клиентов. Как только кто-то нажмёт «Начать» в боте, запись появится здесь.</p>
<?php else: ?>
    <div class="table-wrap table-wrap--clients">
        <table class="data data--clients">
            <thead>
                <tr>
                    <th class="col-client">Клиент</th>
                    <th class="col-datetime">Открыл бота</th>
                    <th class="col-contact">Контакт</th>
                    <th class="col-drip">Рассылка</th>
                    <th class="col-queue">На очереди</th>
                    <th class="col-source">Источник</th>
                    <?php if ($allDealers !== []): ?><th class="col-dealer">Дилер</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($usersPage['items'] as $u): ?>
                <tr>
                    <td class="col-client"><?= adminFormatClientCell($u) ?></td>
                    <td class="col-datetime"><?= adminFormatTableDatetime($u['started_at'] ?? null) ?></td>
                    <td class="col-contact"><?= adminFormatContactCell($u['contact_at'] ?? null) ?></td>
                    <td class="col-drip"><?= adminFormatDripSentCell($u['drip_sent'] ?? null) ?></td>
                    <td class="col-queue"><?= adminFormatDripQueueCell($u, $dripStepsByDealer) ?></td>
                    <td class="col-source"><?= adminFormatSourceCell((string) ($u['_source'] ?? '')) ?></td>
                    <?php if ($allDealers !== []): ?>
                        <td class="col-dealer"><?= adminFormatDealerCell($u) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php adminRenderListPagination($usersPage, $dealerFilter, 'users', $clientScope, $sourceFilter); ?>
<?php endif; ?>