# Защита Битрикс REST API от взлома и множественных запросов

Комплексное решение для защиты кастомного REST API на 1С-Битрикс от несанкционированного доступа, brute-force атак и DDoS со стороны мобильного приложения.

## Архитектура защиты

```
Мобильное приложение
        │
        ▼
┌─────────────────────────────────────────────────┐
│  1. HTTPS (TLS 1.2+)                           │  — шифрование канала
├─────────────────────────────────────────────────┤
│  2. nginx / Apache rate-limit                   │  — ограничение на уровне веб-сервера
├─────────────────────────────────────────────────┤
│  3. .htaccess: блокировка сканеров, заголовки   │  — фильтрация мусорного трафика
├─────────────────────────────────────────────────┤
│  4. SecurityMiddleware.php                       │
│     ├── IP blacklist / whitelist                │
│     ├── RateLimiter (token bucket, 2 уровня)    │
│     ├── RequestSigner (HMAC-SHA256 + nonce)     │
│     ├── JwtAuth (access + refresh токены)       │
│     └── Security headers                        │
├─────────────────────────────────────────────────┤
│  5. InputValidator — валидация входных данных    │
├─────────────────────────────────────────────────┤
│  6. Бизнес-логика (Bitrix API)                  │
└─────────────────────────────────────────────────┘
```

## Структура файлов

```
/
├── api/
│   ├── .htaccess                          — правила Apache
│   └── index.php                          — точка входа API с роутингом
├── local/php_interface/api_security/
│   ├── RateLimiter.php                    — rate-limiter (token bucket)
│   ├── RequestSigner.php                  — HMAC подпись запросов
│   ├── JwtAuth.php                        — JWT аутентификация
│   ├── SecurityMiddleware.php             — центральный middleware
│   └── InputValidator.php                 — валидация входных данных
├── nginx-api-security.conf                — пример конфига nginx
├── mobile-examples/
│   ├── android-kotlin/ApiClient.kt        — пример подписи для Android
│   └── ios-swift/ApiSigner.swift          — пример подписи для iOS
└── README.md
```

---

## 1. Rate Limiting (ограничение частоты запросов)

### Два уровня ограничений

| Уровень | Объект | Лимит по умолчанию | Назначение |
|---------|--------|---------------------|------------|
| **Глобальный** | IP-адрес | 120 запросов, 2/сек пополнение | Защита от DDoS, ботов |
| **Endpoint** | IP + URI | 30 запросов, 0.5/сек пополнение | Защита отдельных методов |

Алгоритм **Token Bucket** — позволяет burst (всплески) активности, но ограничивает среднюю частоту.

### Настройка

```php
$config = [
    'global_rate_limit'    => 120,   // макс. токенов (burst)
    'global_refill_rate'   => 2.0,   // токенов в секунду
    'endpoint_rate_limit'  => 30,
    'endpoint_refill_rate' => 0.5,
];
```

### Ответ при превышении

```
HTTP/1.1 429 Too Many Requests
Retry-After: 3
X-RateLimit-Remaining: 0

{"success": false, "error": {"code": 429, "message": "Too many requests"}}
```

---

## 2. HMAC-SHA256 подпись запросов

Каждый запрос от мобильного приложения подписывается общим секретом, что гарантирует:

- **Целостность** — параметры не изменены посредником (MITM)
- **Аутентичность** — запрос отправлен легитимным приложением
- **Защита от replay** — nonce + timestamp делают каждый запрос уникальным

### Алгоритм

```
Signature = HMAC-SHA256(
    secret,
    METHOD + "\n" + PATH + "\n" + SORTED_PARAMS + "\n" + TIMESTAMP + "\n" + NONCE
)
```

### Заголовки запроса

```
X-Api-Timestamp: 1709984400
X-Api-Nonce: a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4
X-Api-Signature: 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08
```

### Пример (Kotlin / Android)

```kotlin
val timestamp = System.currentTimeMillis() / 1000
val nonce = ApiSigner.generateNonce()
val signature = ApiSigner.sign("GET", "/api/v1/profile", emptyMap(), timestamp, nonce)

val request = Request.Builder()
    .url("https://example.com/api/v1/profile")
    .addHeader("Authorization", "Bearer $accessToken")
    .addHeader("X-Api-Timestamp", timestamp.toString())
    .addHeader("X-Api-Nonce", nonce)
    .addHeader("X-Api-Signature", signature)
    .build()
```

### Пример (Swift / iOS)

```swift
let timestamp = Int(Date().timeIntervalSince1970)
let nonce = ApiSigner.generateNonce()
let signature = ApiSigner.sign(method: "GET", path: "/api/v1/profile",
                                timestamp: timestamp, nonce: nonce)

var request = URLRequest(url: URL(string: "https://example.com/api/v1/profile")!)
request.setValue("Bearer \(accessToken)", forHTTPHeaderField: "Authorization")
request.setValue(String(timestamp), forHTTPHeaderField: "X-Api-Timestamp")
request.setValue(nonce, forHTTPHeaderField: "X-Api-Nonce")
request.setValue(signature, forHTTPHeaderField: "X-Api-Signature")
```

---

## 3. JWT-аутентификация

### Потоки

```
[Login]  POST /api/v1/auth/login  →  { access_token, refresh_token, expires_in }
[Refresh] POST /api/v1/auth/refresh  →  новая пара токенов
[Request] GET /api/v1/profile  +  Authorization: Bearer <access_token>
```

| Токен | TTL | Назначение |
|-------|-----|------------|
| **access_token** | 15 минут | Аутентификация запросов |
| **refresh_token** | 30 дней | Получение нового access_token |

### Мобильное приложение

1. При старте — проверить наличие access_token
2. Если истёк — отправить refresh_token на `/api/v1/auth/refresh`
3. Если refresh_token тоже истёк — показать экран логина
4. Хранить токены в **Keychain** (iOS) / **EncryptedSharedPreferences** (Android)

---

## 4. Защита на уровне веб-сервера

### nginx

Файл `nginx-api-security.conf` содержит:

- `limit_req_zone` — ограничение 10 req/s на IP + 5 req/s на endpoint
- `limit_conn_zone` — макс. 20 одновременных соединений на IP
- Блокировка сканеров по User-Agent
- Security-заголовки (HSTS, CSP, X-Frame-Options)
- Принудительное HTTPS

### Apache (.htaccess)

- Редирект на HTTPS
- Блокировка сканеров (sqlmap, nikto, acunetix и т.д.)
- Запрет прямого доступа к конфигам и логам
- Security-заголовки
- Ограничение размера тела запроса (10 МБ)

---

## 5. Валидация входных данных

```php
$validator = new InputValidator();
$data = $validator->validate([
    'login'    => ['required', 'string', 'max:100'],
    'password' => ['required', 'string', 'min:6', 'max:255'],
    'email'    => ['email'],
    'role'     => ['in:admin,user,manager'],
    'age'      => ['int'],
]);
$validator->denyIfInvalid();
```

Доступные правила: `required`, `string`, `int`, `email`, `min:N`, `max:N`, `in:a,b,c`.

---

## 6. Установка

### Шаг 1: Скопировать файлы

```bash
cp -r local/php_interface/api_security /path/to/bitrix/local/php_interface/
cp -r api /path/to/bitrix/
```

### Шаг 2: Задать секрет

Установите переменную окружения `API_SECRET` (или измените в конфигурации):

```bash
# .env или в конфиге PHP-FPM / Apache
export API_SECRET="ваш_длинный_случайный_секрет_минимум_32_символа"
```

Этот же секрет нужно зашить в мобильное приложение (в Keystore / Keychain).

### Шаг 3: Настроить веб-сервер

**nginx:**
```nginx
include /path/to/nginx-api-security.conf;
```

**Apache:** `.htaccess` уже размещён в `api/`.

### Шаг 4: Создать директории для хранения

```bash
mkdir -p /path/to/bitrix/upload/api_rate_limit
mkdir -p /path/to/bitrix/upload/api_nonces
mkdir -p /path/to/bitrix/upload/api_security_logs
chmod 700 /path/to/bitrix/upload/api_rate_limit
chmod 700 /path/to/bitrix/upload/api_nonces
chmod 700 /path/to/bitrix/upload/api_security_logs
```

### Шаг 5: Настроить мобильное приложение

Используйте примеры из `mobile-examples/` для реализации подписи запросов на стороне клиента.

---

## 7. Дополнительные рекомендации

### Обфускация секрета в мобильном приложении

Секрет HMAC-подписи хранится в приложении. Для усложнения его извлечения:

- **Android**: используйте NDK (C/C++) для хранения секрета, ProGuard/R8 для обфускации
- **iOS**: храните в Keychain, используйте code obfuscation
- Рассмотрите **certificate pinning** для дополнительной защиты канала

### Мониторинг

- Логи пишутся в `/upload/api_security_logs/YYYY-MM-DD.log`
- Отслеживайте события: `rate_limit_global`, `rate_limit_endpoint`, `bad_signature`, `auth_failed`
- Настройте cron для ротации логов и очистки старых nonce-файлов

### Блокировка при подозрительной активности

```php
// Автоматический бан IP на 1 час после 10 неудачных попыток входа
$limiter = new RateLimiter(10, 0.003); // ~1 попытка в 5 минут
$result = $limiter->attempt('login_fail:' . $ip);
if (!$result['allowed']) {
    $limiter->ban('global:' . $ip, 3600);
}
```

### Что ещё можно добавить

- **WAF** (ModSecurity, Cloudflare WAF) перед сервером
- **Captcha** после N неудачных попыток входа
- **API-версионирование** для плавной ротации секретов
- **Аудит-лог** всех действий аутентифицированных пользователей
- **Prometheus/Grafana** метрики для rate-limit и ошибок
