# Changelog

## [Unreleased]

### Fixed
- «Источник» (deeplink / start): чтение метки не только из `payload`, но и из `start_payload`, `start_param`, `ref` и др., если MAX отдаёт их иначе; при сбое записи `data/user_start_source` — запись в лог с префиксом `[bot]`.
- Учтены отрицательные `chat_id` у групп MAX: разбор `bot_added`, `data/group_chat_id` и `group_chat_id` в `config` (раньше отбрасывались из‑за проверок `> 0` и `ctype_digit`).

### Added
- Уведомления в групповой чат MAX: контакт клиента, опционально запуск бота; авто-запись `chat_id` в `data/group_chat_id` при `bot_added`.
- Событие `bot_added` в подписке вебхука (`subscribe.php`).

### Changed
- `docs/DEPLOY.md`: пошаговые команды `curl.exe` (PowerShell) для загрузки **фото** и **видео** через [POST /uploads](https://dev.max.ru/docs-api/methods/POST/uploads), куда писать `welcome_image_token` / `welcome_video_token`.
- Приветствие: массив `contact_buttons` — несколько кнопок с одним действием (поделиться контактом), по кнопке в ряду; пример как у «витрины» (каталог, мастер-класс, цены, вопрос).
- Приветствие: текст «Декоративная штукатурка»; опция `welcome_image_token` (вложение `image` до видео).
- Ответ после отправки контакта: уточнение «по телефону или в чате».
- Payload /start (deeplink) в личке больше не показывается; хранится в `data/user_start_source/{user_id}.txt` и при **контакте** уходит в группу строкой `**Источник:** …` (и при `group_notify_on_start` вместо «Переход»).
- Уведомление в группу о контакте: вместо текста с именем и `user_id` — ссылка на профиль `[Имя](max://user/…)` по доке MAX, телефон в отдельной строке.
- Логи при настройке группы: префикс `[group]`, подсказка если контакт не ушёл в группу (нет `chat_id`), чтение `chat_id` из вложенного `chat` в `bot_added`.
