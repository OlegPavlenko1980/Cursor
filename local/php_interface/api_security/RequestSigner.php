<?php

namespace App\ApiSecurity;

/**
 * HMAC-SHA256 request signature verification.
 *
 * Mobile app signs every request with a shared secret so the server can
 * verify that the request was not tampered with and originated from the
 * legitimate application.
 *
 * Signature = HMAC-SHA256(secret, METHOD + PATH + SORTED_PARAMS + TIMESTAMP + NONCE)
 *
 * Required headers from mobile app:
 *   X-Api-Timestamp — unix timestamp (±5 min tolerance)
 *   X-Api-Nonce     — unique random string per request
 *   X-Api-Signature — HMAC hex digest
 */
class RequestSigner
{
    private string $secret;
    private int $timestampTolerance;
    private string $nonceStorageDir;

    public function __construct(string $secret, int $timestampToleranceSec = 300)
    {
        $this->secret = $secret;
        $this->timestampTolerance = $timestampToleranceSec;
        $this->nonceStorageDir = $_SERVER['DOCUMENT_ROOT'] . '/upload/api_nonces';

        if (!is_dir($this->nonceStorageDir)) {
            mkdir($this->nonceStorageDir, 0700, true);
        }
    }

    /**
     * Verify incoming request signature.
     *
     * @return array{valid: bool, error: string}
     */
    public function verify(): array
    {
        $timestamp = $_SERVER['HTTP_X_API_TIMESTAMP'] ?? '';
        $nonce     = $_SERVER['HTTP_X_API_NONCE'] ?? '';
        $signature = $_SERVER['HTTP_X_API_SIGNATURE'] ?? '';

        if (!$timestamp || !$nonce || !$signature) {
            return ['valid' => false, 'error' => 'Missing signature headers'];
        }

        if (abs(time() - (int)$timestamp) > $this->timestampTolerance) {
            return ['valid' => false, 'error' => 'Request timestamp expired'];
        }

        if ($this->isNonceUsed($nonce)) {
            return ['valid' => false, 'error' => 'Nonce already used (replay attack)'];
        }

        $expected = $this->buildSignature(
            $_SERVER['REQUEST_METHOD'],
            parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
            $this->collectParams(),
            $timestamp,
            $nonce
        );

        if (!hash_equals($expected, $signature)) {
            return ['valid' => false, 'error' => 'Invalid signature'];
        }

        $this->storeNonce($nonce);

        return ['valid' => true, 'error' => ''];
    }

    /**
     * Build a signature string (same algorithm must be used on the mobile side).
     */
    public function buildSignature(
        string $method,
        string $path,
        array $params,
        string $timestamp,
        string $nonce
    ): string {
        ksort($params);
        $payload = strtoupper($method)
            . "\n" . $path
            . "\n" . http_build_query($params)
            . "\n" . $timestamp
            . "\n" . $nonce;

        return hash_hmac('sha256', $payload, $this->secret);
    }

    private function collectParams(): array
    {
        $params = $_GET;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body = file_get_contents('php://input');
            $json = json_decode($body, true);
            $params = array_merge($params, is_array($json) ? $json : $_POST);
        }
        unset($params['signature']);
        return $params;
    }

    // ------------------------------------------------------------------
    // Nonce storage (prevents replay attacks)
    // ------------------------------------------------------------------

    private function isNonceUsed(string $nonce): bool
    {
        return file_exists($this->noncePath($nonce));
    }

    private function storeNonce(string $nonce): void
    {
        file_put_contents($this->noncePath($nonce), time());
        $this->cleanOldNonces();
    }

    private function noncePath(string $nonce): string
    {
        return $this->nonceStorageDir . '/' . md5($nonce);
    }

    private function cleanOldNonces(): void
    {
        if (random_int(1, 50) !== 1) {
            return; // probabilistic cleanup: ~2% of requests
        }

        $cutoff = time() - $this->timestampTolerance * 2;
        foreach (glob($this->nonceStorageDir . '/*') as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
