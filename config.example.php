<?php

return [
    'token' => 'f9LHodD0cOIdqjI5FBgbH0J6yglXZGqyiMHnSezH7LWdPlLgTQEJyN6zN5Dn3EhxgGTNSAm5pYdjrIGxECMl',
    // Секрет для вебхука: POST /subscriptions, заголовок X-Max-Bot-Api-Secret (только [a-zA-Z0-9_-], длина 5–256)
    'webhook_secret' => 'H7LWdPlLgTQEJyN6zN5Dn3EhxgGTNSAm5pYdjrIGxECMl',
    'api_base' => 'https://platform-api2.max.ru',
    // Для MAX API (platform-api2.max.ru) достаточно корней НУЦ Минцифры — ca-minimal.pem (~3 КБ).
    // ca-bundle.pem — полный Mozilla + НУЦ, если нужны другие HTTPS-запросы.
    'api_ca_bundle' => __DIR__ . '/certs/ca-minimal.pem',
    // На части shared-хостинга (Beget) проверка SSL к platform-api2.max.ru не работает даже с ca-minimal.pem.
    // false = не проверять сертификат MAX API (соединение всё равно по HTTPS). Только для исходящих запросов к api_base.
    'api_ssl_verify' => false,
    // Тексты воронки (приветствие, шоурум, каталог…) — в админке → вкладка «Воронка», файл data/funnel.json.
    // Значения ниже используются, пока funnel.json нет или как образец при первом сохранении.
    'welcome_text' => "**ОДНА МИНУТА видео с подробностями!!!**\n\n",
    // Кнопки на старте (обе request_contact — MAX не различает, какую нажали)
    'start_contact_buttons' => [
        'Узнать цены',
        'Выслать примеры работ',
    ],
    // Устаревший ключ — fallback, если start_contact_buttons пуст
    'contact_buttons' => [],
    'format' => 'markdown',
    // Опционально: картинка / видео в приветствии (токены POST /uploads)
    'welcome_image_token' => '',
    'welcome_video_token' => '',

    // После первого контакта: блок шоурума (текст + вложения по token)
    'showroom_text' => "**Шоурум**\n\nАдрес, часы работы, ссылки на карты — замените этот текст.\n\nЯндекс.Карты: https://yandex.ru/maps/\n2ГИС: https://2gis.ru/",
    'showroom_image_tokens' => [],
    'showroom_video_token' => '',
    'discount_percent' => 3,
    'discount_days' => 7,
    'discount_text' => '**Скидка {percent}%** действует {days} дн. с момента отправки контакта.',
    'post_contact_menu_hint' => 'Выберите действие:',

    // Меню после контакта (без повторной кнопки «Узнать цены»)
    'catalog_button_text' => 'Получить каталог',
    'catalog_mode' => 'link', // link | file
    'catalog_pdf_url' => 'https://example.com/catalog.pdf',
    'catalog_link_text' => 'Каталог PDF:',
    'catalog_file_token' => '',
    'catalog_file_caption' => 'Каталог во вложении:',
    'catalog_text' => "Краткий каталог (fallback, если нет URL/token):\n\n• Вариант A\n• Вариант B",
    'channel_url' => 'https://max.ru/your_channel',
    'channel_button_text' => 'Официальный канал',

    // Битрикс24: входящий вебхук портала (crm.lead.add). Пусто = не создавать лиды.
    // Тот же токен MAX нельзя на открытой линии Битрикс и свой webhook — нужен отдельный бот.
    'bitrix24_webhook_url' => '',
    'bitrix_lead_title' => 'Лид из MAX',
    'bitrix_source_id' => '',
    'bitrix_source_description' => 'MAX',

    'install_secret' => 'RENH6TNM?i1A4?DZ|K*#',
    'admin_secret' => 'ly|o*?PrOa%@cp1Yvr9Q',
    'cron_secret' => '#H1Ln$1~96PTWTbYmAZm',
    'public_webhook_url' => '',
    'logfile' => __DIR__ . '/data/logs/bot.log',
    'drip_send_delay_ms' => 50,

    'group_chat_id' => 0,
    'group_notify_on_start' => false,
];
