<?php
/**
 * Bitrix REST API entry point with full security stack.
 *
 * URL structure: /api/v1/{resource}[/{id}][/{action}]
 * Auth: Bearer JWT token (except login/refresh endpoints)
 * Signature: HMAC-SHA256 via X-Api-Signature header
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

$autoloadPath = $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/api_security';
require_once $autoloadPath . '/RateLimiter.php';
require_once $autoloadPath . '/RequestSigner.php';
require_once $autoloadPath . '/JwtAuth.php';
require_once $autoloadPath . '/SecurityMiddleware.php';
require_once $autoloadPath . '/InputValidator.php';

use App\ApiSecurity\SecurityMiddleware;
use App\ApiSecurity\InputValidator;

// ---- Configuration (move to .settings.php or env in production) ----
$config = [
    'secret'              => getenv('API_SECRET') ?: 'PUT_A_REAL_SECRET_HERE',
    'require_https'       => true,
    'require_signature'   => true,
    'require_jwt'         => true,
    'global_rate_limit'   => 120,
    'global_refill_rate'  => 2.0,
    'endpoint_rate_limit' => 30,
    'endpoint_refill_rate'=> 0.5,
    'log_failures'        => true,
    'allowed_origins'     => [],
    'public_endpoints'    => ['/api/v1/auth/login', '/api/v1/auth/refresh'],
];

$middleware = SecurityMiddleware::fromConfig($config);
$userId = $middleware->protect();

// ---- Routing ---------------------------------------------------
$route = trim($_GET['route'] ?? '', '/');
$method = $_SERVER['REQUEST_METHOD'];
$parts = explode('/', $route);
$version = $parts[0] ?? '';
$resource = $parts[1] ?? '';
$id = $parts[2] ?? null;
$action = $parts[3] ?? null;
$validator = new InputValidator();

try {
    if ($version !== 'v1') {
        apiError(404, 'Unknown API version');
    }

    switch ($resource) {
        // ============================================================
        // AUTH — public endpoints
        // ============================================================
        case 'auth':
            if ($action === 'login' && $method === 'POST') {
                $data = $validator->validate([
                    'login'    => ['required', 'string', 'max:100'],
                    'password' => ['required', 'string', 'min:6', 'max:255'],
                ]);
                $validator->denyIfInvalid();

                $bitrixUser = \CUser::GetByLogin($data['login'])->Fetch();
                if (!$bitrixUser) {
                    apiError(401, 'Invalid credentials');
                }

                $userAuth = new \CUser();
                $authResult = $userAuth->Login($data['login'], $data['password']);

                if ($authResult !== true) {
                    $middleware->getRateLimiter()->attempt('login_fail:' . $data['login']);
                    apiError(401, 'Invalid credentials');
                }

                $tokens = $middleware->getJwt()->issueTokens((int)$bitrixUser['ID'], [
                    'login' => $bitrixUser['LOGIN'],
                ]);
                apiSuccess($tokens);
            }

            if ($action === 'refresh' && $method === 'POST') {
                $data = $validator->validate([
                    'refresh_token' => ['required', 'string'],
                ]);
                $validator->denyIfInvalid();

                $payload = $middleware->getJwt()->validate($data['refresh_token']);
                if (!$payload || ($payload['type'] ?? '') !== 'refresh') {
                    apiError(401, 'Invalid refresh token');
                }

                $tokens = $middleware->getJwt()->issueTokens((int)$payload['sub']);
                apiSuccess($tokens);
            }

            apiError(404, 'Auth endpoint not found');
            break;

        // ============================================================
        // EXAMPLE: protected resource
        // ============================================================
        case 'profile':
            if ($method === 'GET') {
                $rsUser = \CUser::GetByID($userId);
                $user = $rsUser->Fetch();
                if (!$user) {
                    apiError(404, 'User not found');
                }
                apiSuccess([
                    'id'    => (int)$user['ID'],
                    'login' => $user['LOGIN'],
                    'name'  => trim($user['NAME'] . ' ' . $user['LAST_NAME']),
                    'email' => $user['EMAIL'],
                ]);
            }
            apiError(405, 'Method not allowed');
            break;

        default:
            apiError(404, 'Resource not found');
    }
} catch (\Throwable $e) {
    if ($config['log_failures']) {
        $logDir = $_SERVER['DOCUMENT_ROOT'] . '/upload/api_security_logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0700, true);
        }
        file_put_contents(
            $logDir . '/errors-' . date('Y-m-d') . '.log',
            date('c') . ' ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine() . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
    apiError(500, 'Internal server error');
}

// ---- Response helpers ------------------------------------------
function apiSuccess(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function apiError(int $code, string $message): never
{
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'error'   => ['code' => $code, 'message' => $message],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
