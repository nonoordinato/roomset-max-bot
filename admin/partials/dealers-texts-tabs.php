<?php
/** @var int $dealerTextsId */
/** @var string $dealerTextsPanel */
$baseUrl = '?tab=dealers&dealer_texts=' . (int) $dealerTextsId;
?>
<nav class="dealer-panel-tabs" aria-label="Воронки и рассылки дилера">
    <a class="dealer-panel-tabs__link<?= $dealerTextsPanel === 'funnel' ? ' dealer-panel-tabs__link--active' : '' ?>"
       href="<?= adminH($baseUrl . '&texts_panel=funnel') ?>">Воронка</a>
    <a class="dealer-panel-tabs__link<?= $dealerTextsPanel === 'drip' ? ' dealer-panel-tabs__link--active' : '' ?>"
       href="<?= adminH($baseUrl . '&texts_panel=drip') ?>">Рассылки</a>
</nav>