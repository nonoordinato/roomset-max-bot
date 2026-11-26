# Подключение бота в админке

Раздел **«Подключение бота»** (`?tab=webhook`, только **владелец**):

- статус (API + вебхук), проверка `GET /me`;
- **редактирование** параметров подключения с сохранением в `data/bot_connection.json`;
- регистрация вебхука `POST /subscriptions`.

## Слой конфигурации

| Источник | Назначение |
|----------|------------|
| `config.php` | Базовая установка на сервере (в git не коммитится) |
| `data/bot_connection.json` | Переопределения из админки (в git не коммитится) |

Загрузка: `ProjectConfig::load($base)` — объединяет оба источника. Используется в `webhook.php`, `cron.php`, `admin/`, `subscribe.php` и т.д.

## Поля в форме

- `token`, `webhook_secret` — пустое поле = не менять; после смены секрета — **Подключить бота**
- `public_webhook_url` — боевой HTTPS URL для статуса в шапке
- `api_base`, `api_ssl_verify`, `api_ca_bundle`
- `group_chat_id`, `group_notify_on_start` — глобальный fallback
- `bitrix24_webhook_url`, `bitrix_lead_title`, `bitrix_source_id`, `bitrix_source_description` — глобальный Bitrix24 (если у дилера свой вебхук не задан)

## Не в форме (только config.php)

`install_secret`, `cron_secret`, `database`, учётки админки (`admin_login`, пароли).

## Права

Запись в `data/bot_connection.json`. Если папка `data/` недоступна для PHP — форма покажет предупреждение.