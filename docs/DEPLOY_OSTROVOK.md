# Деплой на `ostrovok.room-set.ru`

Отдельная копия бота с **мульти-дилером** и MySQL `roomse28_ostrov`.

## Каталог на FTP

| FTP-логин | Куда попадает | Для чего |
|-----------|----------------|----------|
| **`roomse28_deploy`** | корень сайта → **`public_html/`** `ostrovok.room-set.ru` | **деплой островка** |
| `roomse28_dev` | тот же дом (если пароль актуален) | запасной доступ |
| `roomse28_agent` | `bot.room-set.ru/public_html/` (старый бот) | прод, **не** заливать сюда подпапку `ostrovok…` |

Файлы бота — в **`public_html/`** (`webhook.php`, `admin/`, `src/`, `sql/`, `config.php`, …).
БД: `roomse28_ostrov` @ `localhost` (в `config.php` на сервере).

## Настройка в панели Beget (обязательно)

1. **Сайты** → `ostrovok.room-set.ru` → корень сайта должен указывать на каталог с `webhook.php`  
   (часто это `ostrovok.room-set.ru/public_html` или путь из панели — привяжите к папке на FTP).
2. **PHP 8.2+** (код использует `str_contains` / `declare(strict_types=1)`).
3. **SSL** Let's Encrypt для поддомена.
4. **MySQL** → при необходимости обновление до **8.4**; подключение с сайта только `localhost`, БД `roomse28_ostrov`.
5. Права на запись: `data/logs`, `data/users` — **755/775**.

Пока корень поддомена не совпадает с папкой деплоя, любой URL отдаёт **HTTP 500** (в т.ч. статика).

## После того как `health.php` отвечает `ok`

| Шаг | URL / действие |
|-----|----------------|
| Схема БД | `install-schema.php?key=…` или `scripts/db_install.php?key=…` (`INSTALL_SECRET` из `config.php`) |
| Проверка | `https://ostrovok.room-set.ru/admin/` → вход, служебное, дилеры |
| Вебхук MAX | админка → Подключение или `subscribe.php?key=…&url=https://ostrovok.room-set.ru/webhook.php` |
| Cron drip | `https://ostrovok.room-set.ru/cron.php?key=CRON_SECRET` (планировщик Beget) |

Секреты и пароль БД хранятся только в серверном `config.php`, не в git.

## Повторный деплой с ПК (PowerShell)

Заливка в `ostrovok.room-set.ru/` через FTP `roomse28.beget.tech`, исключая `docs/`, `.git/`, `config.example.php`; `config.php` готовить локально и загружать отдельно.