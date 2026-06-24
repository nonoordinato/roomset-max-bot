# MAX-бот (PHP) на shared-хостинге рядом с WordPress

Код вызывает [MAX Bot API](https://dev.max.ru/docs-api): вебхук, приветствие, воронка **контакт → шоурум → меню**, лиды в **Битрикс24**, drip по cron, админка шагов рассылки.

## Требования

- PHP 7.4+ с расширением **curl** и **json**
- **HTTPS** с валидным сертификатом (самоподписанные для вебхука MAX не подходят — [требования](https://dev.max.ru/docs-api/methods/POST/subscriptions))
- Токен бота в [business.max.ru](https://business.max.ru/self) → Чат-боты → Интеграция
- Базовый URL API: **`https://platform-api2.max.ru`** (в `config.php` → `api_base`). До **19 июля** нужно уйти с `platform-api.max.ru`; сертификаты НУЦ Минцифры — [API_MIGRATION.md](API_MIGRATION.md).

## Установка

1. Загрузите папку `max-bot` на хостинг (например `public_html/max-bot/` или рядом с WordPress, **не** перезаписывайте `wp-config.php`).

2. Скопируйте `config.example.php` → `config.php`, укажите `token`, `webhook_secret` (только латиница, цифры, `_`, `-`, длина 5–256).

3. Убедитесь, что каталог `data/logs/` доступен для записи PHP (права ~750/770).

4. Зарегистрируйте вебхук в MAX — **удобнее** вкладка **Вебхук** в `admin/` (после входа по `admin_secret`). Либо в браузере (секрет `install_secret` из `config.php`):

   `https://ваш-домен.ru/max-bot/subscribe.php?key=ВАSH_INSTALL_SECRET`

   Если ответ просит `&url=...` (часто за CDN/прокси PHP не видит HTTPS), откройте явно:

   `https://ваш-домен.ru/max-bot/subscribe.php?key=...&url=https://ваш-домен.ru/max-bot/webhook.php`

   В `config.php` можно заранее указать `public_webhook_url` с тем же `https://.../webhook.php`.

5. Удалите или защитите `subscribe.php` (HTTP-auth / запрет в `.htaccess`), чтобы посторонние не перерегистрировали вебхук.

6. Проверка доступности: `https://ваш-домен.ru/max-bot/health.php` → `ok`

## Загрузка фото и видео (curl, Windows PowerShell)

Нужен **тот же** токен бота, что в `config.php` → `token` (заголовок `Authorization: …`).  
Док: [POST /uploads](https://dev.max.ru/docs-api/methods/POST/uploads), форматы: **image** — JPG, PNG, …; **video** — MP4, MOV, WEBM, …

Подставьте свой путь к файлу и токен. Удобно сохранить ответы в файлы, чтобы увидеть JSON целиком:

```powershell
# один раз на сессию (не светите токен в скриншотах)
$env:MAX_BOT_TOKEN = "ВАSH_TOKEN_ИЗ_business_max_ru"
```

### Фото (`welcome_image_token`)

1. Запросить ссылку загрузки:

```powershell
curl.exe -s -S -X POST "https://platform-api2.max.ru/uploads?type=image" `
  -H "Authorization: $env:MAX_BOT_TOKEN" -o image-step1.json
Get-Content image-step1.json
```

2. Залить файл на **`url` из JSON** (поле `url` в ответе). Токен для сообщения чаще всего приходит **в ответе на эту** POST-загрузку (см. [док](https://dev.max.ru/docs-api/methods/POST/uploads) — для `image` / `file` `token` возвращается после заливки).

```powershell
# подставьте URL из image-step1.json
curl.exe -s -S -X POST "URL_ИЗ_ПОЛЯ_url" `
  -H "Content-Type: multipart/form-data" `
  -F "data=@C:\путь\к\фото.jpg" -o image-step2.txt
Get-Content image-step2.txt
```

3. Скопируйте **`token`** в `config.php` → `welcome_image_token` (пусто = без картинки в приветствии).

### Видео (`welcome_video_token`)

1. Запросить ссылку и (часто) предварительный `token` в **одном** JSON:

```powershell
curl.exe -s -S -X POST "https://platform-api2.max.ru/uploads?type=video" `
  -H "Authorization: $env:MAX_BOT_TOKEN" -o video-step1.json
Get-Content video-step1.json
```

2. Залить файл на поле **`url`** из ответа:

```powershell
# подставьте URL из video-step1.json
curl.exe -s -S -X POST "URL_ИЗ_ПОЛЯ_url" `
  -H "Content-Type: multipart/form-data" `
  -F "data=@C:\путь\к\ролику.mp4" -o video-step2.txt
Get-Content video-step2.txt
```

У CDN ответ иногда **XML** с `<retval>1</retval>` — это **успех** заливки. Итоговый **`token`** для вложения в сообщение берите из **JSON шага 1** (поле `token`) **после** успешной заливки; если в доке/ответе указано иначе — ориентируйтесь на [официальное описание](https://dev.max.ru/docs-api/methods/POST/uploads) для `video` / `audio`.

3. Пропишите в `config.php` → `welcome_video_token`.

### После заливки

- **Порядок** в приветствии: сначала **картинка** (`welcome_image_token`), если задана, затем **видео** (`welcome_video_token`), ниже кнопки.
- Ошибка **`attachment.not.ready`** — подождите обработки на стороне MAX и откройте бота снова.
- **Не** публикуйте `Authorization` и сырые `curl` с токеном в чатах и issue.

### Видео сразу играет при открытии — можно ли «на паузе»?

В [Bot API](https://dev.max.ru/docs-api) у вложения `video` в запросе сообщения указывается только **`token`**, отдельного поля вроде «не автозапускать» в доке **нет**. Запуск/пауза и превью решает **клиент MAX** (как в большинстве мессенджеров), **не** ваш `webhook.php`.

Практические варианты, если важен «только постер, без авто-воспроизведения»:

- убрать `welcome_video_token` и оставить **только** `welcome_image_token` (статичная картинка + текст + кнопки контакта);
- вынести ролик на **сайт / VK Видео / YouTube** и добавить в приветствие **кнопку `type: link`** с URL (потребуется **доп. правка кода** клавиатуры — сейчас в приветствии только `request_contact`).

Со стороны только конфига **переключить автозапуск нельзя** — только обойти сценарий (картинка / ссылка).

## Профиль бота: экран до чата в MAX и поле «Описание»

Скрин с текстом вроде «Хотите узнать, что умеет бот?» / «Нажмите „Начать“…» — это **приложение MAX** до первого сообщения в диалоге. Он **не** задаётся из `webhook.php` и **не** совпадает с текстом приветствия (`welcome_text` в `config.php`), который пользователь видит **уже после** нажатия «Начать».

В [настройках карточки бота](https://dev.max.ru/docs/chatbots/bots-create#%D0%9D%D0%B0%D1%81%D1%82%D1%80%D0%BE%D0%B9%D0%BA%D0%B8%20%D0%B1%D0%BE%D1%82%D0%B0) в ЛК есть отдельное короткое поле **«Описание»** (до **200** символов). По доке оно — краткое описание задач бота, но **в публичной документации явно не расписано**, на каком именно экране MAX оно показывается. Если у вас **не меняется** заставка до диалога после правок в ЛК — нельзя автоматически считать её «тем же полем»: часть интерфейса может быть **фиксированным шаблоном клиента**.

Отдельно в **OpenAPI-схеме** Bot API есть метод **`PATCH /me`**: в теле можно передать, в частности, **`description`** (до **16 000** символов) — API-описание бота. Это **не то же самое**, что короткое поле карточки в ЛК. Навигация на [dev.max.ru/docs-api](https://dev.max.ru/docs-api) по этому методу может быть неполной; детали: [схема в репозитории клиента](https://github.com/max-messenger/max-bot-api-client-go/blob/main/schemes/schema.yaml) (`paths` → `/me` → `patch` → `BotPatch`).

Пример (PowerShell): обновить **только** `description` и проверить, отразилось ли это на нужном экране в приложении:

```powershell
$token = "ВАSH_BOT_TOKEN"
$body = '{"description":"Ваш текст про бота и контакты после Начать."}'
curl.exe -s -S -X PATCH "https://platform-api2.max.ru/me" `
  -H "Authorization: $token" -H "Content-Type: application/json; charset=utf-8" `
  -d $body
curl.exe -s -S "https://platform-api2.max.ru/me" -H "Authorization: $token"
```

В **`MaxClient`**: `patchJson('/me', [], ['description' => '…'])`.

Если ни ЛК, ни **`PATCH /me`** не меняют заставку — **в открытых документах MAX нет отдельной настройки** именно для дословного текста этого экрана; маркетинговый текст надёжно **дублировать в первом сообщении** после старта (`welcome_text`).

## Уведомления в группу MAX

1. В [настройках бота](https://dev.max.ru/docs/chatbots/bots-coding/prepare) разрешите добавление **в групповой чат** (и добавьте бота в нужную группу).
2. **Переподпишите вебхук** (откройте `subscribe.php?key=...` ещё раз после обновления) — в список событий добавлен **`bot_added`**, иначе уведомления о подключении к группе не придут.
3. **Вариант A:** в `config.php` укажите `group_chat_id` — числовой id чата (если знаете).  
4. **Вариант B:** оставьте `group_chat_id` => `0` — при первом событии «бот добавлен в группу» в файл **`data/group_chat_id`** запишется id этой группы, в группу уйдёт тестовое сообщение.  
5. Когда клиент **отправит контакт** в личку боту, в **эту группу** уйдёт сообщение со [ссылкой на профиль в MAX](https://dev.max.ru/docs-api) (`max://user/…` в разметке) и телефоном.  
6. Опция **`group_notify_on_start`** — дублировать в группу краткое уведомление при каждом запуске бота (`/start`).

### Строка «Источник» в уведомлении о контакте

- **Удаление и повторное добавление бота в группу** на появление **Источника** **не влияет** — эта строка не из группы. Метка берётся из **ссылки/запуска бота в личке** (событие `bot_started`) и пишется в `data/user_start_source/`, затем подставляется, когда пользователь **отправил контакт**.
- Если клиент **не** переходил по ссылке с параметром (реклама, UTM) или в вебхуке **нет** непустой метки в поле `payload` / `start_payload` (в разных версиях API имя поля может отличаться) — **Источник** в группе не появится; это нормально.
- Смотрите `data/logs/bot.log`: для каждого события пишется полный JSON. Найдите строку с `bot_started` и посмотрите, какие поля реально приходят. При ошибке записи в `data/user_start_source` в логе будет строка с префиксом **`[bot] saveUserStartSource:`** (права на каталог `data/`).

### Как узнать `group_chat_id`

1. **Через API (надёжно):** метод [GET /chats](https://dev.max.ru/docs-api/methods/GET/chats) возвращает группы, где есть бот. В ответе у каждого чата есть **`chat_id`**.  
   На хостинге можно открыть (тот же секрет, что у `subscribe.php`):  
   `https://ваш-домен/max-bot/list-chats.php?key=ВАSH_INSTALL_SECRET`  
   Найдите нужную группу и скопируйте **`chat_id`** в `config.php` → `group_chat_id`.

2. **Через этого бота:** при `group_chat_id` = `0` после события **`bot_added`** значение пишется в **`data/group_chat_id`** (одна строка — число).

3. **Из лога** `data/logs/bot.log`: в JSON обновления `bot_added` или сообщений из группы может быть **`chat_id`**.

### В группу ничего не приходит

- На **скрине** из лички с ботом видно **только** переписку **с ботом**. Уведомления для менеджеров смотрите **в отдельном групповом чате** — не в этой беседе.
- **Перезапишите вебхук** через `subscribe.php?key=...` после обновления кода, чтобы в подписке был тип **`bot_added`**. Без него `data/group_chat_id` **не** создаётся.
- **Удалите бота из группы и снова добавьте** (или вручную положите верный `chat_id` в `data/group_chat_id` одной строкой), иначе событие `bot_added` могло **один раз** уйти в момент, когда вебхук ещё не умел его обрабатывать.
- Если в `config.php` задан **`group_chat_id` вручную** — авто-запись в файл **отключается**; проверьте, что число **верное**.
- Смотрите лог: в нём теперь пишутся строки с префиксом `[group]` (сохранён id, ошибка API, «нет group для контакта»).
- Клиент передаёт контакт **в личке** — это нормально: бот **пересылает** данные **в выбранную группу** на сервере, отдельно дублировать контакт в личку не нужно.

## Важно: Битрикс24

Если **тот же** токен бота уже подключён к открытой линии Битрикс24, параллельно нельзя повесить свой вебхук на того же бота. Нужен **отдельный бот** в MAX для этого сценария либо отказ от нативного канала в пользу своего кода.

При первом контакте клиента бот вызывает **`crm.lead.add`** через входящий вебхук портала:

1. В Битрикс24: Приложения → Вебхуки → входящий, права **CRM**.
2. URL вида `https://ваш-портал.bitrix24.ru/rest/1/xxxxx/` вставьте в `config.php` → **`bitrix24_webhook_url`**.
3. Опционально: `bitrix_lead_title`, `bitrix_source_id`, `bitrix_source_description`.
4. Уведомление в **группу MAX** сохраняется как раньше — параллельно с лидом.

## Воронка и меню

1. **Старт** (`bot_started`): приветствие + две кнопки **`start_contact_buttons`** (обе `request_contact`; MAX не различает, какую нажали).
2. **Первый контакт**: благодарность → текст шоурума (`showroom_text`, токены `showroom_image_tokens`, `showroom_video_token`) → строка про скидку (`discount_percent`, `discount_days`) → меню:
   - **Получить каталог** — callback `catalog` (`catalog_mode`: ссылка `catalog_pdf_url` или файл `catalog_file_token`);
   - **Официальный канал** — кнопка `link` на `channel_url` (автоподписки нет).
3. Повторная отправка контакта: только благодарность и уведомление в группу (без повторного шоурума и лида в Битрикс).

## Drip-рассылка (cron)

1. После первого контакта в `data/users/{user_id}.json` пишется **`contact_at`**.
2. Шаги в **`data/drip_campaign.json`** (дни от контакта, текст, токены медиа).
3. На хостинге настройте cron или планировщик (каждые 15–60 мин):

   `https://ваш-домен/max-bot/cron.php?key=ВАSH_CRON_SECRET`

   Секрет — **`cron_secret`** в `config.php`. Пошагово для **Beget**: [CRON_BEGET.md](CRON_BEGET.md).
4. Точность — по интервалу cron; между сообщениями пауза **`drip_send_delay_ms`** (лимиты MAX).

## Админка

`https://ваш-домен/max-bot/admin/` — пароль **`admin_secret`** или `?key=...` (как у `subscribe.php`).

Вкладки:

- **Вебхук** — регистрация подписки в MAX (кнопка, без `subscribe.php`).
- **Пользователи** — таблица из `data/users/` (старт, контакт, отправленные drip-шаги, источник).
- **Лог** — хвост `data/logs/bot.log` (ошибки `[drip]`, события `[group]` / `[bot]`).
- **Файлы data/** — `group_chat_id`, источники `user_start_source`, сырой `drip_campaign.json`.

После настройки ограничьте доступ к `admin/` (HTTP-auth, IP, удаление с продакшена).

## Безопасность

- Не публикуйте `config.php` и токен
- `webhook_secret` должен совпадать с тем, что передан в `POST /subscriptions`
- Логи в `data/logs/bot.log` могут содержать персональные данные — ограничьте доступ
- Каталоги `data/` и `src/` закрыты от прямого URL через `.htaccess` (403); `config.php` — тоже

## Файлы

| Файл | Назначение |
|------|------------|
| `webhook.php` | Точка входа MAX (POST) |
| `subscribe.php` | Регистрация вебхука (временно) |
| `cron.php` | Drip по расписанию |
| `admin/index.php` | Редактор drip + загрузка медиа |
| `health.php` | Проверка, что хост отдаёт PHP |
| `src/MaxClient.php` | HTTP-клиент API |
| `src/BotHandler.php` | Сценарии бота |
| `src/BitrixClient.php` | CRM lead.add |
| `src/UserStore.php` | Профили пользователей (JSON) |
| `src/DripCampaign.php` | Отправка шагов drip |
| `data/drip_campaign.json` | Шаги рассылки |
| `data/users/` | contact_at, drip_sent |
| `docs/CRON_BEGET.md` | Cron на Beget (drip) |

