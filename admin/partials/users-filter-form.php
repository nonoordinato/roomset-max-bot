<?php
/** @var string $clientScope owner|dealer| */
/** @var int $dealerFilter */
/** @var list<array<string, mixed>> $allDealers */
/** @var string $sourceFilter */
/** @var list<string> $userSourceOptions */
$filterPerPage = isset($usersPerPage) ? (int) $usersPerPage : 0;
$clientScope = (string) ($clientScope ?? '');
$sourceFilter = (string) ($sourceFilter ?? '');
$userSourceOptions = $userSourceOptions ?? [];
$dealerPickerOn = $clientScope !== 'owner';
?>
<form class="ui-filter-bar ui-filter-bar--users js-users-filter-form" method="get">
    <input type="hidden" name="tab" value="users">
    <?php if ($filterPerPage > 0 && $filterPerPage !== 25): ?>
        <input type="hidden" name="per_page" value="<?= (int) $filterPerPage ?>">
    <?php endif; ?>
    <label class="field-label ui-filter-bar__label" for="users_client_scope">Чей клиент</label>
    <div class="ui-filter-bar__controls ui-filter-bar__controls--wrap">
        <select name="client_scope" id="users_client_scope"
                class="ui-select--auto ui-select--client-scope js-users-client-scope">
            <option value="" <?= $clientScope === '' ? 'selected' : '' ?>>Все</option>
            <option value="owner" <?= $clientScope === 'owner' ? 'selected' : '' ?>>Владелец</option>
            <option value="dealer" <?= $clientScope === 'dealer' ? 'selected' : '' ?>>Дилер</option>
        </select>
        <div class="ui-filter-bar__dealer-picker js-users-dealer-picker"<?= $dealerPickerOn ? '' : ' hidden' ?>>
            <?php if ($allDealers === []): ?>
                <span class="field-hint ui-filter-bar__hint">В БД пока нет дилеров.</span>
            <?php else: ?>
                <label class="sr-only" for="users_dealer_id">Дилер</label>
                <select name="dealer_id" id="users_dealer_id" class="ui-select--auto">
                    <option value="0" <?= $dealerFilter === 0 ? 'selected' : '' ?>>Все дилеры</option>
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
            <?php endif; ?>
        </div>
        <label class="sr-only" for="users_source">Источник</label>
        <select name="source" id="users_source" class="ui-select--auto" title="Источник">
            <option value="" <?= $sourceFilter === '' ? 'selected' : '' ?>>Все источники</option>
            <option value="__none__" <?= $sourceFilter === '__none__' ? 'selected' : '' ?>>— без метки</option>
            <?php foreach ($userSourceOptions as $srcOpt): ?>
                <option value="<?= adminH($srcOpt) ?>" <?= $sourceFilter === $srcOpt ? 'selected' : '' ?>>
                    <?= adminH($srcOpt) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn--ghost btn--sm">Фильтр</button>
    </div>
</form>
