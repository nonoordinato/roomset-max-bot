<?php
/** @var array<string, mixed> $editDealer */
/** @var list<array<string, mixed>> $dealerDeeplinkCodes */
/** @var array{header: array, diag: array}|null $botOperational */
$deeplinkMin = DealerService::DEEPLINK_CODE_MIN_LEN;
$deeplinkMax = DealerService::DEEPLINK_CODE_MAX_LEN;
$did = (int) ($editDealer['id'] ?? 0);
if ($did <= 0) {
    return;
}
$botUsername = adminBotUsernameFromOperational($botOperational ?? null);
?>
<div class="dealer-deeplinks">
    <div class="section-label dealer-deeplinks__title">Метки в ссылках на бота</div>
    <p class="field-hint dealer-deeplinks__intro">
        Одна метка — одна рекламная ссылка: в MAX это
        <code>https://max.ru/<?= $botUsername !== '' ? adminH($botUsername) : 'ник_бота' ?>?start=метка</code>.
        Клиент сразу привязывается к этому дилеру; в аналитике виден источник перехода.
        Формат метки: латинские буквы <strong>a–z</strong> (хотя бы одна), цифры, точка, дефис или подчёркивание — <strong>без пробелов и кириллицы</strong>.
        Длина: от <?= (int) $deeplinkMin ?> до <?= (int) $deeplinkMax ?> символов. Добавляйте <strong>по одной метке</strong>
        (например <code>cross</code> или <code>chelyabinsk</code>).
    </p>
    <?php if ($botUsername === ''): ?>
        <p class="field-hint dealer-deeplinks__warn">Не удалось получить ник бота из MAX — проверьте раздел «Подключение бота». Ссылки ниже появятся после успешной связи с API.</p>
    <?php endif; ?>

    <form method="post" class="dealer-code-add-row card">
        <input type="hidden" name="tab" value="dealers">
        <input type="hidden" name="action" value="save_deeplink">
        <input type="hidden" name="deeplink_dealer_id" value="<?= $did ?>">
        <label class="field-label field-label--sr" for="deeplink_code_new">Новая метка</label>
        <input type="text" id="deeplink_code_new" name="code" required
               minlength="<?= (int) $deeplinkMin ?>" maxlength="<?= (int) $deeplinkMax ?>"
               class="dealer-code-add-row__input js-deeplink-tag"
               pattern="(?=.*[A-Za-z])[A-Za-z0-9._\-]{<?= (int) $deeplinkMin ?>,<?= (int) $deeplinkMax ?>}"
               placeholder="новая метка, например cross"
               autocomplete="off" spellcheck="false" autocapitalize="off"
               data-msg-required="Укажите метку"
               data-msg-pattern="Метка: латиница a–z (хотя бы одна буква), цифры, точка, дефис или подчёркивание; от <?= (int) $deeplinkMin ?> до <?= (int) $deeplinkMax ?> символов"
               data-msg-tooLong="Не больше <?= (int) $deeplinkMax ?> символов">
        <button type="submit" class="btn btn--icon-leading dealer-code-add-row__btn" aria-label="Добавить метку">
            <span class="btn__icon" aria-hidden="true">+</span>
            <span class="btn__label">Добавить</span>
        </button>
    </form>

    <?php if ($dealerDeeplinkCodes !== []): ?>
        <div class="ui-list-panel">
            <ul class="ui-list ui-list--deeplink" aria-label="Список меток">
                <li class="ui-list__head" aria-hidden="true">
                    <span>Метка</span><span>Ссылка</span><span>Действие</span>
                </li>
                <?php foreach ($dealerDeeplinkCodes as $row): ?>
                    <?php
                    $code = (string) ($row['code'] ?? '');
                    $link = adminMaxBotDeeplinkUrl($botUsername, $code);
                    ?>
                    <li class="ui-list__row">
                        <code class="ui-code"><?= adminH($code) ?></code>
                        <div class="dealer-code-link">
                            <?php if ($link !== ''): ?>
                                <a class="dealer-code-link__url" href="<?= adminH($link) ?>" target="_blank" rel="noopener noreferrer"><?= adminH($link) ?></a>
                                <button type="button"
                                        class="btn btn--sm btn--table btn--icon-only btn--ghost js-copy-text"
                                        data-copy="<?= adminH($link) ?>"
                                        aria-label="Скопировать ссылку"
                                        title="Скопировать ссылку"><?= adminIconSvg('copy') ?></button>
                            <?php else: ?>
                                <span class="table-muted">?start=<?= adminH($code) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="ui-list__action">
                            <form method="post" class="inline-form dealer-code-list__delete"
                                  onsubmit="return confirm('Удалить метку «<?= adminH($code) ?>»?');">
                                <input type="hidden" name="tab" value="dealers">
                                <input type="hidden" name="action" value="delete_deeplink">
                                <input type="hidden" name="deeplink_dealer_id" value="<?= $did ?>">
                                <input type="hidden" name="code" value="<?= adminH($code) ?>">
                                <button type="submit" class="btn btn--sm btn--table btn--icon-only btn--action-delete"
                                        aria-label="Удалить метку" title="Удалить"><?= adminIconSvg('trash') ?></button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php else: ?>
        <p class="field-hint dealer-code-list__empty">Пока нет меток — введите метку выше и нажмите «Добавить».</p>
    <?php endif; ?>
</div>
