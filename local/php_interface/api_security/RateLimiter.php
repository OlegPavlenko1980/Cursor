<?php

namespace App\ApiSecurity;

/**
 * Token-bucket rate limiter backed by filesystem or Bitrix cache.
 *
 * Each client (identified by key) gets a bucket that refills at a
 * steady rate. Requests consume tokens; when the bucket is empty
 * the request is rejected.
 */
class RateLimiter
{
    private string $storageDir;
    private int $maxTokens;
    private float $refillRate; // tokens per second
    private bool $useBitrixCache;

    /**
     * @param int   $maxTokens     Burst capacity (max requests in a short window)
     * @param float $refillRate    How many tokens are added per second
     * @param bool  $useBitrixCache Use Bitrix managed cache instead of filesystem
     */
    public function __construct(
        int $maxTokens = 60,
        float $refillRate = 1.0,
        bool $useBitrixCache = false
    ) {
        $this->maxTokens = $maxTokens;
        $this->refillRate = $refillRate;
        $this->useBitrixCache = $useBitrixCache;
        $this->storageDir = $_SERVER['DOCUMENT_ROOT'] . '/upload/api_rate_limit';

        if (!$useBitrixCache && !is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0700, true);
        }
    }

    /**
     * Try to consume one token for the given client key.
     *
     * @return array{allowed: bool, remaining: int, retryAfter: float}
     */
    public function attempt(string $key): array
    {
        $bucket = $this->loadBucket($key);
        $now = microtime(true);

        $elapsed = $now - $bucket['lastRefill'];
        $bucket['tokens'] = min(
            $this->maxTokens,
            $bucket['tokens'] + $elapsed * $this->refillRate
        );
        $bucket['lastRefill'] = $now;

        if ($bucket['tokens'] >= 1) {
            $bucket['tokens'] -= 1;
            $this->saveBucket($key, $bucket);

            return [
                'allowed'    => true,
                'remaining'  => (int)floor($bucket['tokens']),
                'retryAfter' => 0,
            ];
        }

        $this->saveBucket($key, $bucket);
        $retryAfter = (1 - $bucket['tokens']) / $this->refillRate;

        return [
            'allowed'    => false,
            'remaining'  => 0,
            'retryAfter' => round($retryAfter, 2),
        ];
    }

    /**
     * Completely block a key for $seconds (e.g. after repeated abuse).
     */
    public function ban(string $key, int $seconds = 3600): void
    {
        $bucket = [
            'tokens'     => -($seconds * $this->refillRate),
            'lastRefill' => microtime(true),
        ];
        $this->saveBucket($key, $bucket);
    }

    // ------------------------------------------------------------------
    // Storage helpers
    // ------------------------------------------------------------------

    private function loadBucket(string $key): array
    {
        $default = ['tokens' => $this->maxTokens, 'lastRefill' => microtime(true)];

        if ($this->useBitrixCache) {
            return $this->loadFromBitrixCache($key) ?? $default;
        }

        $file = $this->bucketPath($key);
        if (!file_exists($file)) {
            return $default;
        }

        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : $default;
    }

    private function saveBucket(string $key, array $bucket): void
    {
        if ($this->useBitrixCache) {
            $this->saveToBitrixCache($key, $bucket);
            return;
        }

        file_put_contents(
            $this->bucketPath($key),
            json_encode($bucket),
            LOCK_EX
        );
    }

    private function bucketPath(string $key): string
    {
        return $this->storageDir . '/' . md5($key) . '.json';
    }

    // ------------------------------------------------------------------
    // Bitrix cache adapter
    // ------------------------------------------------------------------

    private function loadFromBitrixCache(string $key): ?array
    {
        if (!class_exists('\\Bitrix\\Main\\Data\\Cache')) {
            return null;
        }

        $cache = \Bitrix\Main\Data\Cache::createInstance();
        $cacheId = 'rate_limit_' . md5($key);

        if ($cache->initCache(3600, $cacheId, '/api_rate_limit')) {
            return $cache->getVars();
        }

        return null;
    }

    private function saveToBitrixCache(string $key, array $bucket): void
    {
        if (!class_exists('\\Bitrix\\Main\\Data\\Cache')) {
            return;
        }

        $cache = \Bitrix\Main\Data\Cache::createInstance();
        $cacheId = 'rate_limit_' . md5($key);

        $cache->initCache(3600, $cacheId, '/api_rate_limit');
        $cache->clean($cacheId, '/api_rate_limit');

        if ($cache->startDataCache(3600, $cacheId, '/api_rate_limit')) {
            $cache->endDataCache($bucket);
        }
    }
}
