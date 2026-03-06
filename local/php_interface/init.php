<?php

/**
 * Alternative (lightweight) approach: register custom REST methods
 * directly in init.php without creating a full module.
 *
 * Suitable for small projects or quick prototyping.
 * For production, prefer the module-based approach (local/modules/custom.restapi).
 */

use Bitrix\Main\EventManager;

$eventManager = EventManager::getInstance();

// --- Approach 1: Register REST methods inline ---
$eventManager->addEventHandler(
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

                'mycompany.time' => [
                    'callback' => function (array $query, int $nav, \CRestServer $server) {
                        return [
                            'result' => [
                                'server_time' => date('c'),
                                'timezone'    => date_default_timezone_get(),
                            ],
                        ];
                    },
                    'options' => [],
                ],
            ],
        ];
    }
);

// --- Approach 2: Connect the full module if installed ---
// Uncomment below after installing the module in admin panel:
// \Bitrix\Main\Loader::includeModule('custom.restapi');
