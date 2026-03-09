<?php

namespace App\ApiSecurity;

/**
 * Central security middleware that orchestrates all protections.
 *
 * Usage:
 *   require_once 'SecurityMiddleware.php';
 *   $mw = SecurityMiddleware::fromConfig();
 *   $mw->protect();          // halts with 4xx on failure
 *   // ... your API logic ...
 */
class SecurityMiddleware
{
    private RateLimiter $globalLimiter;
    private RateLimiter $endpointLimiter;
    private RequestSigner $signer;
    private JwtAuth $jwt;
    private array $config;

    public function __construct(
        RateLimiter $globalLimiter,
        RateLimiter $endpointLimiter,
        RequestSigner $signer,
        JwtAuth $jwt,
        array $config = []
    ) {
        $this->globalLimiter = $globalLimiter;
        $this->endpointLimiter = $endpointLimiter;
        $this->signer = $signer;
        $this->jwt = $jwt;
        $this->config = array_merge([
            'require_https'    => true,
            'require_signature' => true,
            'require_jwt'      => true,
            'allowed_origins'  => [],
            'ip_whitelist'     => [],
            'ip_blacklist'     => [],
            'log_failures'     => true,
            'public_endpoints' => ['/api/v1/auth/login', '/api/v1/auth/refresh'],
        ], $config);
    }

    /**
     * Factory: build middleware from a config array.
     */
    public static function fromConfig(array $cfg = []): self
    {
        $secret = $cfg['secret'] ?? getenv('API_SECRET') ?: 'CHANGE_ME_IN_PRODUCTION';

        return new self(
            new RateLimiter(
                $cfg['global_rate_limit'] ?? 120,
                $cfg['global_refill_rate'] ?? 2.0
            ),
            new RateLimiter(
                $cfg['endpoint_rate_limit'] ?? 30,
                $cfg['endpoint_refill_rate'] ?? 0.5
            ),
            new RequestSigner($secret),
            new JwtAuth($secret),
            $cfg
        );
    }

    /**
     * Run all security checks. Sends an error response and exits on failure.
     */
    public function protect(): ?int
    {
        $this->setSecurityHeaders();

        if ($this->config['require_https'] && !$this->isHttps()) {
            $this->deny(403, 'HTTPS required');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $this->sendCorsPreflightAndExit();
        }

        $clientIp = $this->getClientIp();

        if ($this->isBlacklistedIp($clientIp)) {
            $this->deny(403, 'Forbidden');
        }

        $globalResult = $this->globalLimiter->attempt($clientIp);
        $this->setRateLimitHeaders($globalResult);

        if (!$globalResult['allowed']) {
            $this->logSecurityEvent('rate_limit_global', $clientIp);
            $this->deny(429, 'Too many requests', $globalResult['retryAfter']);
        }

        $endpoint = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $endpointKey = $clientIp . ':' . $endpoint;
        $epResult = $this->endpointLimiter->attempt($endpointKey);

        if (!$epResult['allowed']) {
            $this->logSecurityEvent('rate_limit_endpoint', $clientIp, ['endpoint' => $endpoint]);
            $this->deny(429, 'Too many requests to this endpoint', $epResult['retryAfter']);
        }

        $isPublicEndpoint = in_array($endpoint, $this->config['public_endpoints'], true);

        if ($this->config['require_signature'] && !$isPublicEndpoint) {
            $sigResult = $this->signer->verify();
            if (!$sigResult['valid']) {
                $this->logSecurityEvent('bad_signature', $clientIp, ['error' => $sigResult['error']]);
                $this->deny(401, $sigResult['error']);
            }
        }

        $userId = null;
        if ($this->config['require_jwt'] && !$isPublicEndpoint) {
            $userId = $this->jwt->authenticateRequest();
            if (!$userId) {
                $this->logSecurityEvent('auth_failed', $clientIp);
                $this->deny(401, 'Authentication required');
            }
        }

        return $userId;
    }

    /**
     * Get the JWT auth helper (for issuing tokens in login endpoints).
     */
    public function getJwt(): JwtAuth
    {
        return $this->jwt;
    }

    public function getRateLimiter(): RateLimiter
    {
        return $this->globalLimiter;
    }

    // ------------------------------------------------------------------
    // Security headers
    // ------------------------------------------------------------------

    private function setSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        if (!empty($this->config['allowed_origins'])) {
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            if (in_array($origin, $this->config['allowed_origins'], true)) {
                header("Access-Control-Allow-Origin: $origin");
                header('Access-Control-Allow-Credentials: true');
            }
        }
    }

    private function setRateLimitHeaders(array $result): void
    {
        header('X-RateLimit-Remaining: ' . $result['remaining']);
        if (!$result['allowed']) {
            header('Retry-After: ' . (int)ceil($result['retryAfter']));
        }
    }

    private function sendCorsPreflightAndExit(): void
    {
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Api-Timestamp, X-Api-Nonce, X-Api-Signature');
        header('Access-Control-Max-Age: 86400');
        http_response_code(204);
        exit;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? 0) == 443
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    private function getClientIp(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) {
                $ip = trim(explode(',', $_SERVER[$h])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    private function isBlacklistedIp(string $ip): bool
    {
        if (!empty($this->config['ip_whitelist']) &&
            !in_array($ip, $this->config['ip_whitelist'], true)) {
            return true;
        }

        return in_array($ip, $this->config['ip_blacklist'], true);
    }

    private function deny(int $code, string $message, float $retryAfter = 0): never
    {
        http_response_code($code);
        echo json_encode([
            'success' => false,
            'error'   => ['code' => $code, 'message' => $message],
        ]);
        exit;
    }

    private function logSecurityEvent(string $event, string $ip, array $extra = []): void
    {
        if (!$this->config['log_failures']) {
            return;
        }

        $logDir = $_SERVER['DOCUMENT_ROOT'] . '/upload/api_security_logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0700, true);
        }

        $entry = json_encode(array_merge([
            'event'     => $event,
            'ip'        => $ip,
            'uri'       => $_SERVER['REQUEST_URI'] ?? '',
            'method'    => $_SERVER['REQUEST_METHOD'] ?? '',
            'ua'        => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'timestamp' => date('c'),
        ], $extra));

        file_put_contents(
            $logDir . '/' . date('Y-m-d') . '.log',
            $entry . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}
