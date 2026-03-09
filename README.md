# Telegram Poll Bot (PHP)

Telegram-бот на PHP, который отправляет сообщения с кнопками «ОК» и «Отмена» в группу. Результаты голосования сохраняются в SQLite-базу, а сообщение обновляется со статистикой.

## Возможности

- Отправка сообщений (заголовок + текст) в Telegram-группу через HTTP API
- Inline-кнопки «ОК» и «Отмена»
- Сохранение в БД: ID пользователя, никнейм, выбор (ок/отмена), дата
- После голосования сообщение обновляется — появляется статистика со списком голосов
- Каждый пользователь может проголосовать только один раз

## Требования

- PHP 8.1+ с расширениями: `curl`, `sqlite3`, `pdo_sqlite`, `json`, `mbstring`
- HTTPS-домен для webhook (или ngrok для разработки)

## Структура проекта

```
├── config.php              # Конфигурация (токен, ID группы, путь к БД)
├── src/
│   ├── TelegramApi.php     # Класс для работы с Telegram Bot API
│   ├── Database.php        # Работа с SQLite (миграции, CRUD)
│   └── BotHandler.php      # Бизнес-логика бота
├── public/
│   ├── webhook.php         # Webhook-обработчик (принимает обновления от Telegram)
│   └── send.php            # HTTP API для отправки сообщений в группу
├── setup_webhook.php       # Скрипт регистрации webhook
├── send_test.php           # CLI-скрипт для тестовой отправки
├── database/               # SQLite-база (создаётся автоматически)
└── logs/                   # Логи входящих webhook-запросов
```

## Установка и настройка

### 1. Создайте бота

1. Напишите [@BotFather](https://t.me/BotFather) в Telegram
2. Отправьте `/newbot` и следуйте инструкциям
3. Скопируйте токен бота

### 2. Добавьте бота в группу

1. Добавьте бота в нужную группу
2. Сделайте бота администратором (нужны права на отправку и редактирование сообщений)
3. Узнайте `chat_id` группы (отправьте сообщение в группу и проверьте через `https://api.telegram.org/bot<TOKEN>/getUpdates`)

### 3. Настройте конфигурацию

Отредактируйте `config.php` или задайте переменные окружения:

```bash
export TELEGRAM_BOT_TOKEN="123456:ABC-DEF..."
export TELEGRAM_GROUP_ID="-1001234567890"
export TELEGRAM_WEBHOOK_URL="https://your-domain.com/public/webhook.php"
```

### 4. Настройте веб-сервер

Направьте document root на папку `public/`. Пример для nginx:

```nginx
server {
    listen 443 ssl;
    server_name your-domain.com;
    root /path/to/project/public;
    index index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

### 5. Зарегистрируйте webhook

```bash
php setup_webhook.php
```

## Использование

### Отправка сообщения через HTTP API

```bash
curl -X POST https://your-domain.com/public/send.php \
  -H "Content-Type: application/json" \
  -d '{"title": "Подтверждение заказа", "text": "Заказ #1234 на сумму 5000 руб. Подтвердите выполнение."}'
```

Ответ:
```json
{"ok": true, "message_id": 42, "chat_id": "-1001234567890"}
```

### Отправка через CLI

```bash
php send_test.php "Заголовок" "Текст сообщения"
```

### Локальная разработка с ngrok

```bash
ngrok http 8080
# Скопируйте HTTPS URL и задайте его как TELEGRAM_WEBHOOK_URL

php -S localhost:8080 -t public/
php setup_webhook.php
```

## Как это работает

1. **Отправка** — вызов `POST /public/send.php` создаёт сообщение в группе с кнопками
2. **Голосование** — пользователь нажимает «ОК» или «Отмена»
3. **Обработка** — Telegram шлёт callback на webhook, бот сохраняет голос в SQLite
4. **Обновление** — сообщение в группе редактируется: добавляется статистика и список проголосовавших, кнопки остаются для остальных участников
5. **Защита** — повторное голосование блокируется, пользователь получает уведомление

## Схема базы данных

**polls** — отправленные сообщения-опросы:
| Поле | Тип | Описание |
|------|-----|----------|
| id | INTEGER PK | Автоинкремент |
| message_id | INTEGER | ID сообщения в Telegram |
| chat_id | INTEGER | ID чата/группы |
| title | TEXT | Заголовок |
| body | TEXT | Текст |
| created_at | TEXT | Дата создания |

**votes** — голоса пользователей:
| Поле | Тип | Описание |
|------|-----|----------|
| id | INTEGER PK | Автоинкремент |
| poll_id | INTEGER FK | Ссылка на polls.id |
| user_id | INTEGER | Telegram user ID |
| username | TEXT | @username |
| first_name | TEXT | Имя |
| last_name | TEXT | Фамилия |
| action | TEXT | 'ok' или 'cancel' |
| voted_at | TEXT | Дата голосования |
