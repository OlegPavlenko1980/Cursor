<?php

namespace Custom\RestApi;

use Bitrix\Main\Loader;
use Bitrix\Rest\RestException;

/**
 * Registers custom REST API methods with Bitrix REST service.
 *
 * Each public static method listed in onRestServiceBuildDescription() becomes
 * available as a REST endpoint, e.g. custom.entity.list, custom.entity.get, etc.
 *
 * Scope 'custom' is arbitrary — change it to match your application domain.
 */
class RestHandlers
{
    /**
     * Event handler: registers all custom REST methods.
     *
     * Hooked via OnRestServiceBuildDescription event.
     * Keys in the returned array become REST method names.
     *
     * @return array<string, array>
     */
    public static function onRestServiceBuildDescription(): array
    {
        return [
            'custom' => [
                // ---- CRUD for a generic "entity" ----
                'custom.entity.list' => [
                    'callback' => [__CLASS__, 'entityList'],
                    'options'  => [],
                ],
                'custom.entity.get' => [
                    'callback' => [__CLASS__, 'entityGet'],
                    'options'  => [],
                ],
                'custom.entity.add' => [
                    'callback' => [__CLASS__, 'entityAdd'],
                    'options'  => [],
                ],
                'custom.entity.update' => [
                    'callback' => [__CLASS__, 'entityUpdate'],
                    'options'  => [],
                ],
                'custom.entity.delete' => [
                    'callback' => [__CLASS__, 'entityDelete'],
                    'options'  => [],
                ],

                // ---- Batch / utility ----
                'custom.entity.count' => [
                    'callback' => [__CLASS__, 'entityCount'],
                    'options'  => [],
                ],

                // ---- Example with access-control ----
                'custom.admin.stats' => [
                    'callback' => [__CLASS__, 'adminStats'],
                    'options'  => ['admin' => true],  // only portal admins
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------
    //  LIST — paginated list with filtering and sorting
    // ------------------------------------------------------------------
    public static function entityList(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('read');

        $filter  = $query['filter'] ?? [];
        $order   = $query['order']  ?? ['ID' => 'DESC'];
        $select  = $query['select'] ?? ['*'];
        $limit   = min((int)($query['limit'] ?? 50), 200);
        $offset  = max((int)($query['offset'] ?? 0), 0);

        /*
         * Replace with your ORM / D7 table class, for example:
         *   $result = YourEntityTable::getList([...]);
         *
         * Below is a demonstration with a raw SQL query via Bitrix D7.
         */
        $connection = \Bitrix\Main\Application::getConnection();

        $where = self::buildWhereClause($filter);
        $orderSql = self::buildOrderClause($order);

        $sql = sprintf(
            'SELECT %s FROM my_custom_entity %s %s LIMIT %d OFFSET %d',
            $select === ['*'] ? '*' : implode(', ', array_map([$connection, 'getSqlHelper'], $select)),
            $where ? "WHERE $where" : '',
            $orderSql ? "ORDER BY $orderSql" : '',
            $limit,
            $offset
        );

        $rs = $connection->query($sql);
        $items = [];
        while ($row = $rs->fetch()) {
            $items[] = $row;
        }

        return [
            'result' => $items,
            'total'  => self::getTotalCount($filter),
            'next'   => count($items) === $limit ? $offset + $limit : null,
        ];
    }

    // ------------------------------------------------------------------
    //  GET — single entity by ID
    // ------------------------------------------------------------------
    public static function entityGet(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('read');

        $id = (int)($query['id'] ?? 0);
        if ($id <= 0) {
            throw new RestException('Parameter "id" is required and must be > 0', 'INVALID_PARAM', 400);
        }

        $connection = \Bitrix\Main\Application::getConnection();
        $rs = $connection->query("SELECT * FROM my_custom_entity WHERE ID = $id");
        $row = $rs->fetch();

        if (!$row) {
            throw new RestException("Entity #$id not found", 'NOT_FOUND', 404);
        }

        return ['result' => $row];
    }

    // ------------------------------------------------------------------
    //  ADD — create a new entity
    // ------------------------------------------------------------------
    public static function entityAdd(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('write');

        $fields = $query['fields'] ?? [];
        if (empty($fields)) {
            throw new RestException('Parameter "fields" is required', 'INVALID_PARAM', 400);
        }

        self::validateFields($fields);

        /*
         * Using D7 ORM:
         *   $result = YourEntityTable::add($fields);
         *   if (!$result->isSuccess()) { throw ... }
         *   return ['result' => $result->getId()];
         */

        $connection = \Bitrix\Main\Application::getConnection();
        $columns = implode(', ', array_keys($fields));
        $values  = implode(', ', array_map(function ($v) use ($connection) {
            return "'" . $connection->getSqlHelper()->forSql($v) . "'";
        }, array_values($fields)));

        $connection->queryExecute("INSERT INTO my_custom_entity ($columns) VALUES ($values)");
        $newId = $connection->getIdentity();

        EventHandlers::fireAfterAdd($newId, $fields);

        return ['result' => $newId];
    }

    // ------------------------------------------------------------------
    //  UPDATE — modify an existing entity
    // ------------------------------------------------------------------
    public static function entityUpdate(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('write');

        $id     = (int)($query['id'] ?? 0);
        $fields = $query['fields'] ?? [];

        if ($id <= 0) {
            throw new RestException('Parameter "id" is required', 'INVALID_PARAM', 400);
        }
        if (empty($fields)) {
            throw new RestException('Parameter "fields" is required', 'INVALID_PARAM', 400);
        }

        self::validateFields($fields);

        $connection = \Bitrix\Main\Application::getConnection();
        $helper = $connection->getSqlHelper();

        $setParts = [];
        foreach ($fields as $column => $value) {
            $setParts[] = "$column = '" . $helper->forSql($value) . "'";
        }
        $setClause = implode(', ', $setParts);

        $connection->queryExecute("UPDATE my_custom_entity SET $setClause WHERE ID = $id");

        EventHandlers::fireAfterUpdate($id, $fields);

        return ['result' => true];
    }

    // ------------------------------------------------------------------
    //  DELETE
    // ------------------------------------------------------------------
    public static function entityDelete(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('write');

        $id = (int)($query['id'] ?? 0);
        if ($id <= 0) {
            throw new RestException('Parameter "id" is required', 'INVALID_PARAM', 400);
        }

        $connection = \Bitrix\Main\Application::getConnection();
        $connection->queryExecute("DELETE FROM my_custom_entity WHERE ID = $id");

        EventHandlers::fireAfterDelete($id);

        return ['result' => true];
    }

    // ------------------------------------------------------------------
    //  COUNT
    // ------------------------------------------------------------------
    public static function entityCount(array $query, int $nav, \CRestServer $server): array
    {
        Middleware::checkPermission('read');

        $filter = $query['filter'] ?? [];

        return ['result' => self::getTotalCount($filter)];
    }

    // ------------------------------------------------------------------
    //  Admin-only method example
    // ------------------------------------------------------------------
    public static function adminStats(array $query, int $nav, \CRestServer $server): array
    {
        $connection = \Bitrix\Main\Application::getConnection();
        $rs = $connection->query('SELECT COUNT(*) as cnt FROM my_custom_entity');
        $row = $rs->fetch();

        return [
            'result' => [
                'total_entities' => (int)$row['cnt'],
                'server_time'   => date('c'),
            ],
        ];
    }

    // ==================================================================
    //  Private helpers
    // ==================================================================

    private static function validateFields(array $fields): void
    {
        $allowed = ['NAME', 'CODE', 'DESCRIPTION', 'ACTIVE', 'SORT', 'XML_ID'];

        $unknown = array_diff(array_keys($fields), $allowed);
        if (!empty($unknown)) {
            throw new RestException(
                'Unknown fields: ' . implode(', ', $unknown),
                'INVALID_FIELD',
                400
            );
        }
    }

    private static function buildWhereClause(array $filter): string
    {
        if (empty($filter)) {
            return '';
        }

        $connection = \Bitrix\Main\Application::getConnection();
        $helper = $connection->getSqlHelper();
        $parts = [];

        foreach ($filter as $key => $value) {
            $operator = '=';
            if (preg_match('/^([><!%]=?)(.+)$/', $key, $m)) {
                $operator = $m[1];
                $key = $m[2];
            }
            $parts[] = "$key $operator '" . $helper->forSql($value) . "'";
        }

        return implode(' AND ', $parts);
    }

    private static function buildOrderClause(array $order): string
    {
        $parts = [];
        foreach ($order as $field => $direction) {
            $dir = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
            $parts[] = "$field $dir";
        }
        return implode(', ', $parts);
    }

    private static function getTotalCount(array $filter): int
    {
        $connection = \Bitrix\Main\Application::getConnection();
        $where = self::buildWhereClause($filter);
        $sql = 'SELECT COUNT(*) as cnt FROM my_custom_entity' . ($where ? " WHERE $where" : '');
        $rs = $connection->query($sql);
        $row = $rs->fetch();
        return (int)$row['cnt'];
    }
}
