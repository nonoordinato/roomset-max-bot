# Развёртывание на Beget: поддомен bot.room-set.ru

Пошаговый алгоритм для **тестовой** (или отдельной) копии бота на shared-хостинге Beget. Прод на основном домене **не трогаем**.

| | Прод (пример) | Тест на поддомене |
|--|----------------|-------------------|
| Домен | `room-set.ru` / старый путь | **`bot.room-set.ru`** |
| Бот MAX | боевой | **отдельный тестовый** (другой токен) |
| `config.php` | свой | **новый файл** |
| `data/` | своя | **пустая**, своя |

Общая документация: [DEPLOY.md](DEPLOY.md) · Cron: [CRON_BEGET.md](CRON_BEGET.md) · API: [API_MIGRATION.md](API_MIGRATION.md)

---

## Готовые URL (после установки)

Подставьте свои секреты вместо `…`:

| Назначение | URL |
|------------|-----|
| Проверка PHP | https://bot.room-set.ru/health.php |
| Вебхук MAX | https://bot.room-set.ru/webhook.php |
| Админка | https://bot.room-set.ru/admin/?key=**пароль_доступа** |
| Воронка (тексты бота) | https://bot.room-set.ru/admin/?key=… |
| Подключение бота | https://bot.room-set.ru/admin/?tab=webhook&key=… |
| Cron (drip) | https://bot.room-set.ru/cron.php?key=**cron_secret** |
| Проверка API / SSL | админка → **Подключение** → «Проверить связь с MAX» |
| Subscribe (запас) | https://bot.room-set.ru/subscribe.php?key=**install_secret**&url=https://bot.room-set.ru/webhook.php |

---

## Этап 0. Что подготовить

- [ ] **Тестовый** бот в [business.max.ru](https://business.max.ru/self) → токен скопирован
- [ ] Доступ в [cp.beget.com](https://cp.beget.com)
- [ ] Старый бот на `room-set.ru` **не** переподписывать (`subscribe.php` на проде не открывать)

---

## Этап 1. Поддомен в Beget

1. **Сайты** → домен `room-set.ru` → **Поддомены** (или **Добавить поддомен**).
2. Имя: **`bot`** → получится **`bot.room-set.ru`**.
3. Каталог сайта — корень поддомена, например:
   - `room-set.ru/public_html/bot`
   - или путь, который покажет панель (запомните его).
4. Включите **SSL** (Let's Encrypt) для `bot.room-set.ru`.
5. Проверка: в браузере `https://bot.room-set.ru/` — HTTPS без ошибки сертификата.

**Важно:** файлы бота кладём **в корень** поддомена (рядом `webhook.php`), без лишней папки `max-bot/` в URL.

---

## Этап 2. Залить код

### Вариант A — Git (SSH на Beget)

```bash
cd ~/room-set.ru/public_html/bot
git clone https://github.com/nonoordinato/max-bot.git .
```

Дальше при обновлениях: `git pull`.

### Вариант B — Файловый менеджер / FTP

1. Скачайте архив с [GitHub](https://github.com/nonoordinato/max-bot) или залейте с компьютера.
2. Распакуйте в корень поддомена: `webhook.php`, `src/`, `admin/`, `data/`, `.htaccess` и т.д.
3. **`config.php` с прода не копировать.**

Папку **`docs/`** на сервер можно не заливать.

---

## Этап 3. `config.php`

В корне `bot.room-set.ru`:

1. Скопируйте `config.example.php` → **`config.php`**.
2. Заполните (все секреты — **новые**, не как на проде):

```php
'token' => 'ТОКЕН_ТЕСТОВОГО_БОТА_MAX',
'webhook_secret' => 'случайная-строка-5-256-символов',
'api_base' => 'https://platform-api2.max.ru',
'api_ca_bundle' => __DIR__ . '/certs/ca-minimal.pem',

'public_webhook_url' => 'https://bot.room-set.ru/webhook.php',

'install_secret' => 'секрет-для-subscribe',
'admin_secret' => 'секрет-админки',
'cron_secret' => 'секрет-cron',

// Тест — без боевой CRM:
'bitrix24_webhook_url' => '',

'group_chat_id' => 0,
'group_notify_on_start' => true,
```

3. Тексты: `welcome_text`, `showroom_text`, `catalog_pdf_url`, `channel_url` — тестовые или копия смысла с прода.

---

## Этап 4. Права на `data/`

В файловом менеджере Beget:

- `data/`, `data/logs/`, `data/users/` — **755** или **775** (запись для PHP).

Защита от прямого URL уже в репозитории: `data/.htaccess`, `src/.htaccess`, корневой `.htaccess` для `config.php`.

Проверка (должен быть **403**, не содержимое файла):

```
https://bot.room-set.ru/data/logs/bot.log
```

---

## Этап 5. Проверка хостинга

```
https://bot.room-set.ru/health.php
```

Ответ: **`ok`**.

Если 404 — файлы не в том каталоге, куда смотрит поддомен (сверьте путь в панели Beget).

---

## Этап 6. Проверка API MAX (с ПК)

PowerShell, токен **тестового** бота:

```powershell
$env:MAX_BOT_TOKEN = "токен-тестового-бота"
curl.exe -sS "https://platform-api2.max.ru/me" -H "Authorization: $env:MAX_BOT_TOKEN"
```

Ожидается JSON с `"is_bot": true`.

При ошибке SSL на ПК — сертификаты НУЦ: [gosuslugi.ru/crt](https://www.gosuslugi.ru/crt), подробнее [API_MIGRATION.md](API_MIGRATION.md).

---

## Этап 6а. Обход SSL на Beget

Если в админке **Подключение** ошибка SSL или `stream: operation failed` — PHP на хостинге не проверяет сертификат `platform-api2.max.ru` (НУЦ Минцифры).

### Шаг 1 — ca-minimal.pem

```powershell
php scripts\build-ca-bundle.php
```

Залейте **`certs/ca-minimal.pem`** (~4.7 КБ) и в **`config.php`**:

```php
'api_ca_bundle' => __DIR__ . '/certs/ca-minimal.pem',
```

Проверка: **Подключение** → **Проверить связь с MAX**. В диагностике: **PHP видит файл: да**, **2 сертификата**.

### Шаг 2 — если SSL всё равно падает (типично для Beget)

В **`config.php` на сервере** добавьте:

```php
'api_ssl_verify' => false,
```

Это отключает **только проверку** сертификата при исходящих запросах к MAX API. Трафик остаётся по HTTPS. Let's Encrypt на вашем домене не затрагивается.

Снова **Проверить связь с MAX** — ожидается успех (или `HTTP 401`, если токен неверный — SSL уже ок).

Параллельно можно написать в поддержку Beget: добавить НУЦ Минцифры в доверенные для PHP/cURL. Когда заработает с `api_ssl_verify => true`, верните проверку.

---

## Этап 7. Регистрация вебхука

### Способ 1 (рекомендуется): админка

1. Откройте: https://bot.room-set.ru/admin/?key=**ваш_пароль**
2. Раздел **Подключение**.
3. URL должен быть: `https://bot.room-set.ru/webhook.php` (из `public_webhook_url` или подсказки).
4. **Зарегистрировать / обновить вебхук** → внизу JSON от MAX.

### Способ 2: subscribe.php

```
https://bot.room-set.ru/subscribe.php?key=ВАШ_install_secret&url=https://bot.room-set.ru/webhook.php
```

Ответ: **`OK`** и JSON.

**Не вызывайте** `subscribe.php` на старом прод-боте.

---

## Этап 8. Тест в MAX

1. Откройте **тестового** бота в приложении MAX.
2. **Начать** → приветствие, кнопки контакта.
3. Отправьте **контакт** → шоурум, меню, каталог.
4. Лог: админка → **Журнал** или файл `data/logs/bot.log` (через панель Beget, не по URL).
5. Тексты приветствия, шоурум, каталог: админка → **Воронка** → «Сохранить воронку» (файл `data/funnel.json`). Пока файла нет, используются значения из `config.php`.

---

## Этап 9. Группа для уведомлений

1. В настройках бота MAX разрешите добавление в **групповой чат**.
2. Добавьте **тестового** бота в тестовую группу.
3. При `group_chat_id` => `0` после `bot_added` создастся `data/group_chat_id`.
4. Или: https://bot.room-set.ru/list-chats.php?key=**install_secret** → скопировать `chat_id` в `config.php`.

Снова отправьте контакт — уведомление должно прийти в группу.

---

## Этап 10. Админка и drip

| Вкладка | URL |
|---------|-----|
| Рассылки | https://bot.room-set.ru/admin/?tab=drip&key=… |
| Клиенты | https://bot.room-set.ru/admin/?tab=users&key=… |
| Журнал | https://bot.room-set.ru/admin/?tab=log&key=… |

Cron для drip можно **отложить** до конца тестов воронки. Когда понадобится — [CRON_BEGET.md](CRON_BEGET.md), команда:

```bash
wget -O /dev/null -q "https://bot.room-set.ru/cron.php?key=ВАШ_cron_secret" > /dev/null 2>&1
```

Расписание: `*/30 * * * *`.

---

## Этап 11. После успешных тестов (прод)

1. Бэкап прод `config.php` и `data/`.
2. Обновить код на проде (`git pull` или заливка).
3. В прод `config.php`: боевой токен, Битрикс, тексты, `api_base` => `platform-api2.max.ru`.
4. Админка или `subscribe.php` — **только для боевого** бота и **прод-URL**.
5. Cron на прод-URL.

Тестовый поддомен можно оставить для будущих проверок.

---

## Чеклист «прод не затронут»

| | Прод | bot.room-set.ru |
|--|------|-----------------|
| Токен MAX | свой | **другой** |
| `subscribe.php` | не вызывать | один раз для теста |
| `data/` | не копировать | своя, пустая |
| Битрикс | как настроено | `''` на тесте |

---

## Схема

```
MAX тест-бот  →  POST  https://bot.room-set.ru/webhook.php
                      config.php + data/ (только тест)

MAX прод-бот  →  старый URL на room-set.ru (без изменений пока тестируете)
```

---

## Частые проблемы

| Симптом | Решение |
|---------|---------|
| `health.php` 404 | Неверный каталог поддомена в Beget |
| Бот молчит | Вебхук не зарегистрирован / неверный `token` / смотреть `bot.log` |
| `forbidden` на cron | Неверный `cron_secret` в URL |
| SSL error к api2 | [API_MIGRATION.md](API_MIGRATION.md), поддержка Beget |
| 200 на `/data/...` | `.htaccess` не подхватился — тикет в Beget |
