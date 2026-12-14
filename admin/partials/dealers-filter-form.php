<?php
/** @var string $filterTab значение tab в query */
/** @var int $dealerFilter */
/** @var list<array<string, mixed>> $allDealers */
if ($allDealers === []) {
    return;
}
$filterTab = (string) ($filterTab ?? 'users');
$fieldId = 'dealer_filter_' . preg_replace('/[^a-z0-9_\-]/', '', $filterTab);
?>
<?php
$filterPerPage = isset($usersPerPage) ? (int) $usersPerPage : 0;
?>
<form class="ui-filter-bar" method="get">
    <input type="hidden" name="tab" value="<?= adminH($filterTab) ?>">
    <?php if ($filterTab === 'users' && $filterPerPage > 0 && $filterPerPage !== 25): ?>
        <input type="hidden" name="per_page" value="<?= (int) $filterPerPage ?>">
    <?php endif; ?>
    <label class="field-label ui-filter-bar__label" for="<?= adminH($fieldId) ?>">Дилер</label>
    <div class="ui-filter-bar__controls">
        <select name="dealer_id" id="<?= adminH($fieldId) ?>" class="ui-select--auto">
            <option value="0" <?= $dealerFilter === 0 ? 'selected' : '' ?>>Все</option>
            <?php foreach ($allDealers as $d): ?>
                <?php
                $did = (int) ($d['id'] ?? 0);
                $optLabel = trim((string) ($d['city_name'] ?? $d['name'] ?? $d['slug']));
                if (DealerService::isNetworkOwnerDealer($d)) {
                    $optLabel = 'Владелец · ' . ($optLabel !== '' ? $optLabel : 'Room Set');
                }
                ?>
                <option value="<?= $did ?>" <?= $dealerFilter === $did ? 'selected' : '' ?>>
                    <?= adminH($optLabel) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn--ghost btn--sm">Фильтр</button>
    </div>
</form>