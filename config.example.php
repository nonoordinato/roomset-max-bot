<?php
/**
 * Скопируйте в config.php и заполните.
 * config.php не коммитьте (в .gitignore).
 */

return [
    'token' => 'PASTE_TOKEN_FROM_business_max_ru',
    // Секрет для вебхука: POST /subscriptions, заголовок X-Max-Bot-Api-Secret (только [a-zA-Z0-9_-], длина 5–256)
    'webhook_secret' => 'change-me-secure-random',
    'api_base' => 'https://platform-api.max.ru',
    'welcome_text' => "**Декоративная штукатурка**\n\n"
        . "Зацепил «Жидкий замш» на витрине? Это покрытие живёт в 3 раза дольше обоев: без швов, без отслоений, с лёгким уходом.\n\n"
        . "😉 Секрет: на островке ты видел всего 3 покрытия, а у нас их 47!\n\n"
        . "Нажми на кнопку «Хочу знать» — и мы пришлём все подробности о нашей декоративной штукатурке.",
    'catalog_text' => "Краткий каталог покрытий (замените на свой текст и ссылки):\n\n• Вариант A\n• Вариант B\n\nСайт: https://example.com",
    // Опционально: картинка в приветствии — токен после POST /uploads?type=image (пусто = без картинки)
    'welcome_image_token' => '',
    // Опционально: токен видео после POST /uploads?type=video (пусто — без видео)
    'welcome_video_token' => '',
    'format' => 'markdown',
    'install_secret' => 'random-string-for-subscribe-only',
    // Опционально: полный URL webhook.php для subscribe.php, если не хотите передавать ?url=
    'public_webhook_url' => '',
    'logfile' => __DIR__ . '/data/logs/bot.log',

    // ID группового чата: сообщения о клиентах (контакт, опционально старт) уходят сюда.
    // 0 = взять из файла data/group_chat_id (создаётся при bot_added, если бот добавлен в группу).
    // У групп в MAX chat_id обычно отрицательный (как -73839784959256) — это нормально.
    'group_chat_id' => 0,
    // true: при каждом /start (bot_started) краткое уведомление в группу
    'group_notify_on_start' => false,
];
