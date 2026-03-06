<?php

namespace Custom\RestApi;

use Bitrix\Main\Event;
use Bitrix\Main\EventResult;

/**
 * Fires custom events after REST operations, allowing other modules
 * to react to entity changes (logging, cache invalidation, webhooks, etc.).
 */
class EventHandlers
{
    public static function fireAfterAdd(int $id, array $fields): void
    {
        $event = new Event('custom.restapi', 'OnAfterEntityAdd', [
            'ID'     => $id,
            'FIELDS' => $fields,
        ]);
        $event->send();
    }

    public static function fireAfterUpdate(int $id, array $fields): void
    {
        $event = new Event('custom.restapi', 'OnAfterEntityUpdate', [
            'ID'     => $id,
            'FIELDS' => $fields,
        ]);
        $event->send();
    }

    public static function fireAfterDelete(int $id): void
    {
        $event = new Event('custom.restapi', 'OnAfterEntityDelete', [
            'ID' => $id,
        ]);
        $event->send();
    }

    // ------------------------------------------------------------------
    //  Example subscriber: log all REST entity changes
    // ------------------------------------------------------------------
    public static function onAfterEntityAdd(Event $event): EventResult
    {
        $params = $event->getParameters();
        self::log('ADD', $params['ID'], $params['FIELDS']);
        return new EventResult(EventResult::SUCCESS);
    }

    public static function onAfterEntityUpdate(Event $event): EventResult
    {
        $params = $event->getParameters();
        self::log('UPDATE', $params['ID'], $params['FIELDS']);
        return new EventResult(EventResult::SUCCESS);
    }

    public static function onAfterEntityDelete(Event $event): EventResult
    {
        $params = $event->getParameters();
        self::log('DELETE', $params['ID']);
        return new EventResult(EventResult::SUCCESS);
    }

    // ------------------------------------------------------------------
    //  Example: modify REST response before it's sent to the client
    //  Hook this to `OnRestCheckAuth` or wrap handler callbacks.
    // ------------------------------------------------------------------
    public static function onRestCheckAuth(array $query, string $scope, \CRestServer $server): ?array
    {
        /*
         * Return null to let default auth proceed,
         * or return ['error' => ..., 'error_description' => ...] to deny.
         *
         * Useful for:
         *   - IP whitelisting
         *   - Rate limiting
         *   - Custom token validation
         */
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $whitelist = self::getIpWhitelist();

        if (!empty($whitelist) && !in_array($ip, $whitelist, true)) {
            return [
                'error'             => 'ACCESS_DENIED',
                'error_description' => "IP $ip is not in the whitelist",
            ];
        }

        return null;
    }

    private static function log(string $action, int $id, array $fields = []): void
    {
        $message = sprintf(
            '[%s] REST %s entity #%d %s',
            date('Y-m-d H:i:s'),
            $action,
            $id,
            $fields ? json_encode($fields, JSON_UNESCAPED_UNICODE) : ''
        );

        \Bitrix\Main\Diag\Debug::writeToFile($message, '', '/local/logs/rest_api.log');
    }

    private static function getIpWhitelist(): array
    {
        $option = \Bitrix\Main\Config\Option::get('custom.restapi', 'ip_whitelist', '');
        if (empty($option)) {
            return [];
        }
        return array_map('trim', explode(',', $option));
    }
}
