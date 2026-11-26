<?php
/** @var string|null $maxChatsTargetInputId id поля, куда вставлять chat_id (пусто — только копирование) */
$maxChatsTargetInputId = $maxChatsTargetInputId ?? null;
$pickerId = 'maxChatsPicker_' . substr(md5((string) ($maxChatsTargetInputId ?? 'copy')), 0, 8);
?>
<div class="max-chats-picker js-max-chats-picker" id="<?= adminH($pickerId) ?>"
     data-target-input="<?= adminH((string) ($maxChatsTargetInputId ?? '')) ?>">
    <div class="max-chats-picker__toolbar">
        <button type="button" class="btn btn--ghost btn--sm js-max-chats-load">Обновить список чатов</button>
        <span class="max-chats-picker__count js-max-chats-count" hidden></span>
    </div>
    <p class="field-hint max-chats-picker__hint">
        Группы, где бот уже добавлен. Новая группа появится после добавления бота в MAX и нажатия «Обновить».
        <?php if ($maxChatsTargetInputId !== null && $maxChatsTargetInputId !== ''): ?>
            Кнопка «Вставить» — подставить <code>chat_id</code> в поле выше.
        <?php else: ?>
            Кнопка «Копировать» — перенести ID в карточку дилера.
        <?php endif; ?>
    </p>
    <p class="field-hint js-max-chats-status" hidden></p>
    <div class="ui-list-panel max-chats-picker__panel" hidden>
        <ul class="ui-list ui-list--3col max-chats-picker__list" aria-label="Чаты бота в MAX"></ul>
    </div>
</div>