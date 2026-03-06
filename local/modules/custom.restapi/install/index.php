<?php

use Bitrix\Main\ModuleManager;
use Bitrix\Main\EventManager;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class custom_restapi extends CModule
{
    public $MODULE_ID = 'custom.restapi';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;

    public function __construct()
    {
        $arModuleVersion = [];
        include __DIR__ . '/version.php';

        $this->MODULE_VERSION      = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        $this->MODULE_NAME         = Loc::getMessage('CUSTOM_RESTAPI_MODULE_NAME') ?: 'Custom REST API';
        $this->MODULE_DESCRIPTION  = Loc::getMessage('CUSTOM_RESTAPI_MODULE_DESC') ?: 'Custom REST API methods for Bitrix24';
    }

    public function doInstall(): void
    {
        ModuleManager::registerModule($this->MODULE_ID);
        $this->installEvents();
    }

    public function doUninstall(): void
    {
        $this->uninstallEvents();
        ModuleManager::unRegisterModule($this->MODULE_ID);
    }

    public function installEvents(): void
    {
        $eventManager = EventManager::getInstance();

        $eventManager->registerEventHandlerCompatible(
            'rest',
            'OnRestServiceBuildDescription',
            $this->MODULE_ID,
            'Custom\\RestApi\\RestHandlers',
            'onRestServiceBuildDescription'
        );
    }

    public function uninstallEvents(): void
    {
        $eventManager = EventManager::getInstance();

        $eventManager->unRegisterEventHandler(
            'rest',
            'OnRestServiceBuildDescription',
            $this->MODULE_ID,
            'Custom\\RestApi\\RestHandlers',
            'onRestServiceBuildDescription'
        );
    }
}
