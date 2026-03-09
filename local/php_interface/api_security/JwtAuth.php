<?php

namespace App\ApiSecurity;

/**
 * Lightweight JWT (HS256) helper for Bitrix REST API.
 *
 * Issues and validates access + refresh tokens tied to a Bitrix user ID.
 * No external libraries required.
 */
class JwtAuth
{
    private string $secret;
    private int $accessTtl;
    private int $refreshTtl;

    public function __construct(
        string $secret,
        int $accessTtlSec = 900,      // 15 min
        int $refreshTtlSec = 2592000   // 30 days
    ) {
        $this->secret = $secret;
        $this->accessTtl = $accessTtlSec;
        $this->refreshTtl = $refreshTtlSec;
    }

    /**
     * Issue a token pair for a Bitrix user.
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public function issueTokens(int $userId, array $extraClaims = []): array
    {
        $now = time();

        $accessPayload = array_merge($extraClaims, [
            'sub'  => $userId,
            'type' => 'access',
            'iat'  => $now,
            'exp'  => $now + $this->accessTtl,
            'jti'  => bin2hex(random_bytes(16)),
        ]);

        $refreshPayload = [
            'sub'  => $userId,
            'type' => 'refresh',
            'iat'  => $now,
            'exp'  => $now + $this->refreshTtl,
            'jti'  => bin2hex(random_bytes(16)),
        ];

        return [
            'access_token'  => $this->encode($accessPayload),
            'refresh_token' => $this->encode($refreshPayload),
            'expires_in'    => $this->accessTtl,
        ];
    }

    /**
     * Validate a token and return its payload, or null on failure.
     */
    public function validate(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $expected = $this->sign("$headerB64.$payloadB64");
        if (!hash_equals($expected, $signatureB64)) {
            return null;
        }

        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        if (!is_array($payload)) {
            return null;
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    /**
     * Extract Bearer token from the Authorization header.
     */
    public function extractBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Validate the current request's access token and return user ID.
     */
    public function authenticateRequest(): ?int
    {
        $token = $this->extractBearerToken();
        if (!$token) {
            return null;
        }

        $payload = $this->validate($token);
        if (!$payload || ($payload['type'] ?? '') !== 'access') {
            return null;
        }

        return (int)($payload['sub'] ?? 0) ?: null;
    }

    // ------------------------------------------------------------------
    // JWT internals
    // ------------------------------------------------------------------

    private function encode(array $payload): string
    {
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'HS256',
            'typ' => 'JWT',
        ]));

        $body = $this->base64UrlEncode(json_encode($payload));
        $signature = $this->sign("$header.$body");

        return "$header.$body.$signature";
    }

    private function sign(string $data): string
    {
        return $this->base64UrlEncode(
            hash_hmac('sha256', $data, $this->secret, true)
        );
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
