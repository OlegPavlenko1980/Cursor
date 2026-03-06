<?php

use Bitrix\Main\Loader;

Loader::registerAutoLoadClasses(
    'custom.restapi',
    [
        'Custom\\RestApi\\RestHandlers'   => 'lib/RestHandlers.php',
        'Custom\\RestApi\\EventHandlers'  => 'lib/EventHandlers.php',
        'Custom\\RestApi\\Middleware'      => 'lib/Middleware.php',
    ]
);
