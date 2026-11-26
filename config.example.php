<?php

return [
    'token' => 'f9LHodD0cOIdqjI5FBgbH0J6yglXZGqyiMHnSezH7LWdPlLgTQEJyN6zN5Dn3EhxgGTNSAm5pYdjrIGxECMl',
    // Секрет для вебхука: POST /subscriptions, заголовок X-Max-Bot-Api-Secret (только [a-zA-Z0-9_-], длина 5–256)
    'webhook_secret' => 'H7LWdPlLgTQEJyN6zN5Dn3EhxgGTNSAm5pYdjrIGxECMl',
    'api_base' => 'https://platform-api2.max.ru',
    // Для MAX API (platform-api2.max.ru) достаточно корней НУЦ Минцифры — ca-minimal.pem (~3 КБ).
    'api_ca_bundle' => __DIR__ . '/certs/ca-minimal.pem',
    // На Beget часто нужно false — см. docs/API_MIGRATION.md
    'api_ssl_verify' => false,

    // Тексты воронки — data/funnel.json; рассылки — MySQL drip_campaigns (при БД), иначе data/drip_campaign.json

    // Битрикс24: входящий вебхук (crm.lead.add). Пусто = не создавать лиды.
    'bitrix24_webhook_url' => 'https://rumset.bitrix24.ru/rest/5622/58yu30wiypt9hezi/',
    'bitrix_lead_title' => 'Лид из MAX',
    'bitrix_source_id' => '',
    'bitrix_source_description' => 'MAX',

    'install_secret' => 'RENH6TNM?i1A4?DZ|K*#',
    // Первый владелец создаётся при «Импорт из storage». После входа — смена пароля в Служебном.
    'admin_login' => 'admin',
    'admin_password' => '',
    // Устаревшее: если admin_password пуст, при импорте берётся admin_secret
    'admin_secret' => 'ly|o*?PrOa%@cp1Yvr9Q',
    'cron_secret' => 'a7f3c9e2b1d84f6e0a5c8b2d9e1f4a7c8b2d9e1f4',
    // Переопределение из админки: data/bot_connection.json (см. docs/ADMIN_BOT_CONNECTION.md)
    'public_webhook_url' => '',
    'logfile' => __DIR__ . '/data/logs/bot.log',
    // Макс. размер bot.log в байтах; при превышении старые строки обрезаются (0 = без лимита).
    'log_max_bytes' => 5_242_880,

    'drip_send_delay_ms' => 50,
    'drip_action_default_reply' => 'Спасибо! Менеджер свяжется с вами в ближайшее время.',

    'group_chat_id' => 0,
    'group_notify_on_start' => false,

    // Мульти-дилер (MySQL на Beget). Пока секция закомментирована — бот работает как раньше (JSON).
    // 'multi_dealer' => true,
    // 'city_picker_text' => 'В каком городе вы находитесь?',
    // 'database' => [
    //     'enabled' => true,
    //     'host' => 'localhost',
    //     'port' => 3306,
    //     'dbname' => 'user_roomset_bot',
    //     'username' => 'user_roomset_bot',
    //     'password' => 'СМЕНИТЕ_ПАРОЛЬ',
    //     'charset' => 'utf8mb4',
    //     'storage_primary' => true,
    //     'json_mirror' => true,
    // ],
];
