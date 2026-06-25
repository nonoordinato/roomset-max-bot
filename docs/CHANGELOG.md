# Changelog

## [Unreleased]

### Added
- Режим тестирования: флаг `data/test_mode`, переключатель в админке («Служебное»); при включении — шоурум, меню и вся цепочка рассылки сразу при «Начать» и при контакте; cron пропускает drip.
- `TestMode`, `DripCampaign::sendAllStepsToUser()`.
- Админка: вкладка **Воронка** — приветствие, шоурум, скидка, каталог, канал в `data/funnel.json` (fallback на config.php).
- `FunnelContent`, `data/funnel.example.json`.

### Changed

### Changed
- Админка «Клиенты»: под user_id — имя и телефон при контакте.
- Админка «Рассылки»: схема загрузка → код → вложение, сворачиваемые шаги, «сообщение» вместо «письмо».
- Админка: `scrollbar-gutter: stable`; выровнена кнопка «Обновить» в журнале.
- Админка: ошибки и предупреждения выделены красным, понятное пояснение (`adminExplainError`).
- Журнал: пояснение, что показывается хвост файла без постраничного листания.

### Added
- `scripts/build-ca-bundle.php` (+ `.ps1`-обёртка) — сборка `certs/ca-bundle.pem` для обхода SSL на Beget.
- `api-check.php` — проверка связи с MAX API после `api_ca_bundle`.
- `api_ca_bundle` в config — обход cURL SSL на shared-хостинге.
- Админка: вкладка **Вебхук** — регистрация подписки MAX (`WebhookSetup`, кнопка вместо только `subscribe.php`).
- Админка: вкладки **Пользователи**, **Лог**, **Файлы data/** — просмотр `data/users/`, лога, файлов в `data/`.
- Интеграция **Битрикс24**: `BitrixClient`, создание лида при первом контакте (`bitrix24_webhook_url` в config).
- Воронка после контакта: шоурум (`showroom_*`), скидка (`discount_percent` / `discount_days`), меню «Получить каталог» + «Официальный канал».
- Drip-цепочка: `data/drip_campaign.json`, профили `data/users/{id}.json`, `cron.php`, классы `UserStore`, `DripCampaign`.
- Админка `admin/`: редактирование шагов drip, загрузка медиа в MAX (`upload.php` → token).
- `MaxClient`: `listChats`, `createUpload`, `uploadLocalFile` для загрузки файлов.
- `start_contact_buttons` в config (две кнопки request_contact на старте).

### Security
- Прямой доступ по URL к `data/` и `src/` запрещён (`.htaccess`); `config.php` закрыт в корневом `.htaccess`.

### Fixed
- Шоурум и рассылка: фото, видео и файл уходят одним сообщением с текстом, а не отдельными сообщениями.
- «Источник» (deeplink / start): чтение метки не только из `payload`, но и из `start_payload`, `start_param`, `ref` и др., если MAX отдаёт их иначе; при сбое записи `data/user_start_source` — запись в лог с префиксом `[bot]`.
- Учтены отрицательные `chat_id` у групп MAX: разбор `bot_added`, `data/group_chat_id` и `group_chat_id` в `config` (раньше отбрасывались из‑за проверок `> 0` и `ctype_digit`).

### Added
- `MaxClient::patchJson` и поддержка тела запроса для `PATCH`/`PUT` в HTTP-слое.
- Уведомления в групповой чат MAX: контакт клиента, опционально запуск бота; авто-запись `chat_id` в `data/group_chat_id` при `bot_added`.
- Событие `bot_added` в подписке вебхука (`subscribe.php`).

### Changed
- Админка: чёрно-белый минималистичный интерфейс, тексты для маркетолога, журнал с подсветкой.
- `docs/DEPLOY_BEGET_BOT_ROOM_SET.md`: пошаговое развёртывание на Beget, поддомен `bot.room-set.ru`.
- Админка: вкладка **Вебхук** (`WebhookSetup`), регистрация подписки кнопкой.
- `docs/DEPLOY.md`: пояснение, что **автозапуск** встроенного видео в MAX задаёт **клиент**, а не бот; обходы — картинка / ссылка.
- `docs/DEPLOY.md`: пошаговые команды `curl.exe` (PowerShell) для загрузки **фото** и **видео** через [POST /uploads](https://dev.max.ru/docs-api/methods/POST/uploads), куда писать `welcome_image_token` / `welcome_video_token`.
- Приветствие: массив `contact_buttons` — несколько кнопок с одним действием (поделиться контактом), по кнопке в ряду; пример как у «витрины» (каталог, мастер-класс, цены, вопрос).
- Приветствие: текст «Декоративная штукатурка»; опция `welcome_image_token` (вложение `image` до видео).
- Ответ после отправки контакта: уточнение «по телефону или в чате».
- Payload /start (deeplink) в личке больше не показывается; хранится в `data/user_start_source/{user_id}.txt` и при **контакте** уходит в группу строкой `**Источник:** …` (и при `group_notify_on_start` вместо «Переход»).
- Уведомление в группу о контакте: вместо текста с именем и `user_id` — ссылка на профиль `[Имя](max://user/…)` по доке MAX, телефон в отдельной строке.
- Логи при настройке группы: префикс `[group]`, подсказка если контакт не ушёл в группу (нет `chat_id`), чтение `chat_id` из вложенного `chat` в `bot_added`.
