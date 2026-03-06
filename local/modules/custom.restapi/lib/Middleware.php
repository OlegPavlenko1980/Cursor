<?php

namespace Custom\RestApi;

use Bitrix\Rest\RestException;

/**
 * Centralized permission and rate-limit checks for REST handlers.
 */
class Middleware
{
    private static array $rateLimitCache = [];

    /**
     * Verify that the current user / application has the required permission level.
     *
     * @param string $level  'read' or 'write'
     * @throws RestException
     */
    public static function checkPermission(string $level): void
    {
        global $USER;

        if (!is_object($USER) || !$USER->IsAuthorized()) {
            throw new RestException('Authentication required', 'AUTH_REQUIRED', 401);
        }

        if ($level === 'write' && !self::canWrite($USER->GetID())) {
            throw new RestException('Write access denied', 'ACCESS_DENIED', 403);
        }

        self::checkRateLimit($USER->GetID());
    }

    /**
     * Simple role-based write check.
     * Replace with your own ACL logic (user groups, roles, module settings, etc.).
     */
    private static function canWrite(int $userId): bool
    {
        $adminGroupId = 1;
        $userGroups = \CUser::GetUserGroup($userId);

        $allowedGroups = self::getWriteGroups();
        $allowedGroups[] = $adminGroupId;

        return !empty(array_intersect($userGroups, $allowedGroups));
    }

    /**
     * Basic in-memory rate limiter (per-request process; for production
     * use Redis/memcached or Bitrix cache).
     */
    private static function checkRateLimit(int $userId): void
    {
        $maxPerMinute = (int)\Bitrix\Main\Config\Option::get(
            'custom.restapi',
            'rate_limit',
            '60'
        );

        if ($maxPerMinute <= 0) {
            return;
        }

        $cacheKey = "rest_rate_{$userId}";
        $cache = \Bitrix\Main\Data\Cache::createInstance();

        if ($cache->initCache($maxPerMinute, $cacheKey, '/custom_restapi/rate')) {
            $vars = $cache->getVars();
            $count = (int)($vars['count'] ?? 0);

            if ($count >= $maxPerMinute) {
                throw new RestException(
                    "Rate limit exceeded ($maxPerMinute requests/min)",
                    'RATE_LIMIT',
                    429
                );
            }
        }
    }

    private static function getWriteGroups(): array
    {
        $option = \Bitrix\Main\Config\Option::get('custom.restapi', 'write_groups', '');
        if (empty($option)) {
            return [];
        }
        return array_map('intval', explode(',', $option));
    }
}
