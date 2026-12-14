<?php
/** @var bool $dbConfigured */
/** @var bool $dbSchemaReady */
/** @var list<array<string, mixed>> $allDealers */
/** @var array<int, int> $dealerTagCounts */
$dealerTagCounts = $dealerTagCounts ?? [];
?>
<div class="page-head">
    <div class="page-head__main">
        <h1 class="page-title page-title--in-head">Дилеры</h1>
        <p class="lead lead--in-head">Партнёры, города, интеграции MAX и Битрикс.</p>
    </div>
    <a class="btn btn--icon-leading" href="?tab=dealers&dealer_new=1">
        <span class="btn__icon" aria-hidden="true">+</span>
        <span class="btn__label">Добавить</span>
    </a>
</div>

<?php if (!$dbConfigured): ?>
    <div class="alert alert--warn">Секция <code>database</code> не настроена в config.php — мульти-дилер в БД отключён, бот работает как раньше.</div>
<?php elseif (!$dbSchemaReady): ?>
    <div class="alert alert--warn">База доступна, но таблицы не найдены. Откройте «Служебное» и нажмите «Установить схему БД».</div>
<?php endif; ?>

<?php if ($allDealers === []): ?>
    <p class="empty-state">Дилеров пока нет. Нажмите «Добавить», чтобы создать первого.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr><th>Название</th><th>Город</th><th>Телефон</th><th>Метки</th><th>Статус</th><th class="table-actions-head">Действия</th></tr>
            </thead>
            <tbody>
            <?php foreach ($allDealers as $d): ?>
                <?php
                $did = (int) ($d['id'] ?? 0);
                $tagCount = (int) ($dealerTagCounts[$did] ?? 0);
                $isNetwork = DealerService::isNetworkOwnerDealer($d);
                ?>
                <tr class="<?= $isNetwork ? 'dealers-row dealers-row--network' : 'dealers-row' ?>">
                    <td>
                        <div class="dealer-name-cell">
                            <span class="dealer-name-cell__title"><?= adminH((string) ($d['name'] ?? '')) ?: '—' ?></span>
                            <?php if ($isNetwork): ?>
                                <span class="dealer-badge dealer-badge--network" title="Головная запись владельца Room Set">Владелец</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td><?= adminH((string) ($d['city_name'] ?? '')) ?></td>
                    <td><?= adminH((string) ($d['phone'] ?? '')) ?: '—' ?></td>
                    <td class="table-num-cell">
                        <?php if ($tagCount > 0): ?>
                            <a class="table-num-link" href="?tab=dealers&amp;edit_dealer=<?= $did ?>&amp;dealer_panel=tags"
                               title="Открыть метки"><?= (int) $tagCount ?></a>
                        <?php else: ?>
                            <span class="table-num-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td><?= adminStatusPill(!empty($d['is_active'])) ?></td>
                    <td class="table-actions-cell">
                        <div class="table-actions table-actions--end">
                        <a class="btn btn--sm btn--table btn--icon-only btn--action-edit"
                           href="?tab=dealers&amp;edit_dealer=<?= (int) ($d['id'] ?? 0) ?>"
                           aria-label="Изменить" title="Изменить"><?= adminIconSvg('pencil') ?></a>
                        <?php if ($isNetwork): ?>
                            <a class="btn btn--sm btn--table btn--icon-only btn--action-texts"
                               href="?tab=funnel"
                               aria-label="Воронка сети в Контент ROOM SET" title="Воронка — в «Контент ROOM SET»"><?= adminIconSvg('document-text') ?></a>
                        <?php else: ?>
                        <a class="btn btn--sm btn--table btn--icon-only btn--action-texts"
                           href="?tab=dealers&amp;dealer_texts=<?= (int) ($d['id'] ?? 0) ?>&amp;texts_panel=funnel"
                           aria-label="Воронки и рассылки дилера" title="Воронки"><?= adminIconSvg('document-text') ?></a>
                        <?php endif; ?>
                        <?php if ($isNetwork): ?>
                            <span class="btn btn--sm btn--table btn--icon-only btn--action-delete is-disabled"
                                  aria-disabled="true" title="Дилера сети удалить нельзя"><?= adminIconSvg('trash') ?></span>
                        <?php else: ?>
                        <form method="post" class="inline-form table-actions__form" onsubmit="return confirm('Удалить дилера?');">
                            <input type="hidden" name="tab" value="dealers">
                            <input type="hidden" name="action" value="delete_dealer">
                            <input type="hidden" name="dealer_id" value="<?= (int) ($d['id'] ?? 0) ?>">
                            <button type="submit" class="btn btn--sm btn--table btn--icon-only btn--action-delete"
                                    aria-label="Удалить" title="Удалить"><?= adminIconSvg('trash') ?></button>
                        </form>
                        <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>