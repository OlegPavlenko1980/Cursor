# Кастомизация Битрикс REST API

Полный пример создания собственных REST-методов для **1С-Битрикс / Битрикс24**.

## Содержание

- [Два подхода](#два-подхода)
- [Подход 1: Быстрый (через init.php)](#подход-1-быстрый-через-initphp)
- [Подход 2: Модуль (production)](#подход-2-модуль-production)
- [Установка модуля](#установка-модуля)
- [Доступные REST-методы](#доступные-rest-методы)
- [Аутентификация](#аутентификация)
- [Примеры вызовов](#примеры-вызовов)
- [Кастомные события](#кастомные-события)
- [Middleware: права и rate-limit](#middleware-права-и-rate-limit)
- [Настройки модуля](#настройки-модуля)
- [Структура проекта](#структура-проекта)

---

## Два подхода

| | init.php | Модуль |
|---|---|---|
| Сложность | Минимальная | Средняя |
| Подходит для | Прототипы, 1–2 метода | Production, команда |
| Установка/удаление | Ручное | Через админку |
| События | Нет | Да |
| Права доступа | Базовые | Полные (ACL, rate-limit) |

---

## Подход 1: Быстрый (через init.php)

Файл `local/php_interface/init.php` — самый простой способ добавить REST-метод:

```php
use Bitrix\Main\EventManager;

EventManager::getInstance()->addEventHandler(
    'rest',
    'OnRestServiceBuildDescription',
    function () {
        return [
            'mycompany' => [
                'mycompany.hello' => [
                    'callback' => function (array $query, int $nav, \CRestServer $server) {
                        $name = htmlspecialchars($query['name'] ?? 'World');
                        return ['result' => "Hello, $name!"];
                    },
                    'options' => [],
                ],
            ],
        ];
    }
);
```

Вызов: `GET /rest/1/WEBHOOK_TOKEN/mycompany.hello?name=Oleg`

---

## Подход 2: Модуль (production)

Полноценный модуль `custom.restapi` с CRUD, событиями, middleware.

### Установка модуля

1. Скопируйте `local/modules/custom.restapi/` в директорию `/local/modules/` вашего Битрикс-сайта.

2. Перейдите в админку: **Настройки → Модули** → найдите «Custom REST API» → **Установить**.

3. Или установите программно:

```php
\Bitrix\Main\ModuleManager::registerModule('custom.restapi');
```

---

## Доступные REST-методы

### CRUD для сущности

| Метод | Описание | Параметры |
|---|---|---|
| `custom.entity.list` | Список с фильтрацией и пагинацией | `filter`, `order`, `select`, `limit`, `offset` |
| `custom.entity.get` | Получение по ID | `id` |
| `custom.entity.add` | Создание | `fields` (NAME, CODE, DESCRIPTION, ACTIVE, SORT, XML_ID) |
| `custom.entity.update` | Обновление | `id`, `fields` |
| `custom.entity.delete` | Удаление | `id` |
| `custom.entity.count` | Количество записей | `filter` |

### Админ-методы

| Метод | Описание | Доступ |
|---|---|---|
| `custom.admin.stats` | Статистика | Только администраторы |

---

## Аутентификация

Битрикс REST поддерживает три способа аутентификации:

### 1. Входящий вебхук (самый простой)

Создайте в разделе **Разработчикам → Другое → Входящий вебхук**:

```
https://ваш-домен.ru/rest/USER_ID/WEBHOOK_TOKEN/custom.entity.list
```

### 2. OAuth 2.0 (для приложений)

```
https://ваш-домен.ru/rest/custom.entity.list?auth=ACCESS_TOKEN
```

### 3. Локальные/тиражные приложения

Используйте `BX24.callMethod()` из JS SDK — токен подставляется автоматически.

---

## Примеры вызовов

### cURL

```bash
# Список сущностей
curl -s "https://DOMAIN/rest/1/TOKEN/custom.entity.list?filter[ACTIVE]=Y&limit=10"

# Создание
curl -s -X POST "https://DOMAIN/rest/1/TOKEN/custom.entity.add" \
  -H "Content-Type: application/json" \
  -d '{"fields": {"NAME": "Test", "CODE": "test", "ACTIVE": "Y"}}'
```

### PHP

```php
$client = new BitrixRestClient('https://DOMAIN/rest/1/TOKEN');

$list = $client->call('custom.entity.list', [
    'filter' => ['ACTIVE' => 'Y'],
    'order'  => ['ID' => 'DESC'],
    'limit'  => 10,
]);
```

### JavaScript

```javascript
const client = new BitrixRestClient('https://DOMAIN/rest/1/TOKEN');

const { result } = await client.call('custom.entity.list', {
    filter: { ACTIVE: 'Y' },
    order: { ID: 'DESC' },
    limit: 10,
});
```

### BX24 JS SDK (внутри приложения Битрикс24)

```javascript
BX24.callMethod('custom.entity.list', {
    filter: { ACTIVE: 'Y' },
    limit: 10,
}, function(result) {
    if (result.error()) {
        console.error(result.error());
    } else {
        console.log(result.data());
        if (result.more()) result.next();
    }
});
```

Полные примеры — в папке `examples/`.

---

## Кастомные события

Модуль генерирует события после каждой операции:

| Событие | Когда срабатывает | Параметры |
|---|---|---|
| `OnAfterEntityAdd` | После создания | `ID`, `FIELDS` |
| `OnAfterEntityUpdate` | После обновления | `ID`, `FIELDS` |
| `OnAfterEntityDelete` | После удаления | `ID` |

### Подписка на событие

```php
use Bitrix\Main\EventManager;

EventManager::getInstance()->addEventHandler(
    'custom.restapi',
    'OnAfterEntityAdd',
    function (\Bitrix\Main\Event $event) {
        $params = $event->getParameters();
        // $params['ID'] — ID новой записи
        // $params['FIELDS'] — переданные поля

        // Например, отправить уведомление
        \Bitrix\Im\Notify::add([
            'TO_USER_ID' => 1,
            'MESSAGE'    => "Создана сущность #{$params['ID']}",
        ]);
    }
);
```

---

## Middleware: права и rate-limit

### Проверка прав

Класс `Middleware` автоматически проверяет:

- **Авторизация** — пользователь должен быть залогинен (или передать валидный токен).
- **Уровень доступа** — `read` разрешён всем авторизованным, `write` — только группам из настройки.
- **Rate-limit** — ограничение количества запросов в минуту.

### IP-вайтлист

Класс `EventHandlers` содержит пример фильтрации по IP через событие `OnRestCheckAuth`:

```php
$eventManager->addEventHandler(
    'rest',
    'OnRestCheckAuth',
    ['Custom\\RestApi\\EventHandlers', 'onRestCheckAuth']
);
```

---

## Настройки модуля

Управляются через `\Bitrix\Main\Config\Option`:

| Параметр | Описание | По умолчанию |
|---|---|---|
| `rate_limit` | Макс. запросов в минуту на пользователя | `60` |
| `write_groups` | ID групп с правом записи (через запятую) | `""` (только админы) |
| `ip_whitelist` | Разрешённые IP (через запятую, пусто = все) | `""` |

```php
// Установить программно
\Bitrix\Main\Config\Option::set('custom.restapi', 'rate_limit', '100');
\Bitrix\Main\Config\Option::set('custom.restapi', 'write_groups', '1,5,7');
\Bitrix\Main\Config\Option::set('custom.restapi', 'ip_whitelist', '192.168.1.1,10.0.0.1');
```

---

## Структура проекта

```
local/
├── modules/
│   └── custom.restapi/
│       ├── include.php              # Автозагрузка классов
│       ├── install/
│       │   ├── index.php            # Установщик модуля
│       │   └── version.php          # Версия модуля
│       └── lib/
│           ├── RestHandlers.php     # REST-методы (CRUD + admin)
│           ├── EventHandlers.php    # События + IP-фильтрация
│           └── Middleware.php       # Права доступа + rate-limit
├── php_interface/
│   └── init.php                     # Лёгкий вариант (без модуля)
examples/
├── curl_examples.sh                 # Примеры вызовов через cURL
├── php_client.php                   # PHP-клиент
└── js_client.js                     # JavaScript-клиент
```

---

## Ключевые моменты

1. **Событие `OnRestServiceBuildDescription`** — единственная точка входа для регистрации REST-методов.
2. **Scope** (`'custom'`, `'mycompany'`) — логическая группировка методов; используется в OAuth-приложениях для запроса разрешений.
3. **`'options' => ['admin' => true]`** — ограничивает метод только для администраторов портала.
4. **Названия методов** должны следовать конвенции: `namespace.entity.action` (например, `custom.entity.list`).
5. **Пагинация** — используйте `limit` + `offset` (или `next` из ответа) для больших списков.
6. **Batch-запросы** — `batch` позволяет вызвать до 50 методов за один HTTP-запрос.
