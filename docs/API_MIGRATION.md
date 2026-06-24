# Миграция на platform-api2.max.ru

MAX уведомляет разработчиков: **до 19 июля** нужно перейти с `platform-api.max.ru` на **`platform-api2.max.ru`** и добавить **сертификаты Минцифры (НУЦ)** в доверенные.

Это касается **исходящих** запросов бота к API (отправка сообщений, uploads, подписка на вебхук). Входящий вебхук на ваш `webhook.php` — отдельная тема (HTTPS сайта с обычным CA, Let's Encrypt и т.д.).

## Что сделать в проекте

### 1. Обновить `api_base` в `config.php`

На **каждой** копии бота (прод, тест):

```php
'api_base' => 'https://platform-api2.max.ru',
```

Раньше было `https://platform-api.max.ru`. Остальные поля (`token`, секреты) **не меняются**.

В репозитории значение по умолчанию уже в `config.example.php`; на сервере правится **ваш** `config.php` (он в `.gitignore`).

### 2. Проверить связь с API

PowerShell (подставьте токен **тестового** бота):

```powershell
$env:MAX_BOT_TOKEN = "ваш-токен"
curl.exe -sS "https://platform-api2.max.ru/me" -H "Authorization: $env:MAX_BOT_TOKEN"
```

Ожидается JSON с `user_id`, `name`, `is_bot` и т.д.

Если ошибка SSL (`certificate verify failed`, `unable to get local issuer certificate`) — см. раздел про сертификаты ниже.

### 3. Переподписать вебхук (по желанию)

После смены `api_base` **обязательно** не требуется, если бот уже работает: вебхук — это URL **вашего** сайта, MAX шлёт события на него.

Но если что-то перестало работать или вы настраиваете заново — снова откройте `subscribe.php?key=...` (уже с новым `api_base` в config).

### 4. Залить обновлённый код (опционально)

В git fallback в PHP-файлах тоже указывает на `platform-api2.max.ru`. После `git pull` достаточно обновить `config.php` на сервере.

---

## Сертификаты Минцифры

API на `platform-api2.max.ru`, скорее всего, использует цепочку **российского УЦ (НУЦ Минцифры)**. PHP/cURL на сервере должен **доверять** корневым сертификатам.

### Официальный источник

Скачивание и инструкции по ОС:

**https://www.gosuslugi.ru/crt**

Минимум — корневой и выпускающий:

- `russian_trusted_root_ca.cer`
- `russian_trusted_sub_ca.cer`

### Windows (разработка, curl локально)

1. Скачайте сертификаты с [gosuslugi.ru/crt](https://www.gosuslugi.ru/crt).
2. Установите в «Доверенные корневые центры сертификации» (двойной клик по `.cer` → Установить).
3. Повторите проверку `curl` к `platform-api2.max.ru/me`.

### Beget / shared-хостинг (прод)

На виртуальном хостинге вы **не** ставите CA в систему сами.

1. Сначала смените `api_base` и проверьте бота в MAX.
2. Если в `data/logs/bot.log` появляются ошибки cURL про SSL при отправке сообщений — напишите в **поддержку Beget**: просьба добавить сертификаты НУЦ Минцифры (Russian Trusted Root CA) в доверенные для PHP/cURL на сервере, согласно требованиям MAX API.
3. Временно для диагностики можно вызвать с хостинга (если есть SSH или «Выполнить PHP»):

```php
<?php
$ch = curl_init('https://platform-api2.max.ru/me');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: ВАШ_ТОКЕН']);
echo curl_exec($ch) ?: curl_error($ch);
```

### Linux (VPS, свой сервер)

```bash
# пример: сертификаты в /usr/local/share/ca-certificates/
sudo cp russian_trusted_root_ca.crt /usr/local/share/ca-certificates/
sudo cp russian_trusted_sub_ca.crt /usr/local/share/ca-certificates/
sudo update-ca-certificates
```

---

## Два бота (прод + тест)

Смените `api_base` **в обоих** `config.php`:

- `max-bot/config.php`
- `max-bot-test/config.php` (если тестовая копия)

Токены и URL вебхуков у каждого свои — как и раньше.

---

## Сроки

| Что | Когда |
|-----|--------|
| Переход на `platform-api2.max.ru` | **до 19 июля** (по письму MAX) |
| Старый `platform-api.max.ru` | после дедлайна может перестать работать |

Рекомендуется перейти **заранее** на тестовом боте, затем обновить прод.

---

## См. также

- [DEPLOY.md](DEPLOY.md) — установка и curl для uploads
- [dev.max.ru/docs-api](https://dev.max.ru/docs-api) — актуальная документация API
