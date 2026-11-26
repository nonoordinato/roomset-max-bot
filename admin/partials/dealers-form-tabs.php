<?php
/** @var int $editDealerId */
/** @var array<string, mixed>|null $editDealer */
/** @var string $dealerPanel */
if ($editDealer === null) {
    return;
}
$baseUrl = '?tab=dealers&edit_dealer=' . (int) $editDealerId;
?>
<nav class="dealer-panel-tabs" aria-label="Разделы карточки дилера">
    <a class="dealer-panel-tabs__link<?= $dealerPanel === 'main' ? ' dealer-panel-tabs__link--active' : '' ?>"
       href="<?= adminH($baseUrl . '&dealer_panel=main') ?>">Основное</a>
    <a class="dealer-panel-tabs__link<?= $dealerPanel === 'tags' ? ' dealer-panel-tabs__link--active' : '' ?>"
       href="<?= adminH($baseUrl . '&dealer_panel=tags') ?>">Метки</a>
</nav>