<?php
namespace FOG\Plugins\Oobboot\Hooks;

use FOG\Base\Hook;

class AddOobMenu extends Hook
{
    public $name = 'AddOobMenu';
    public $description = 'Adds OOB Boot to the main navigation menu and registers its permission node';
    public $active = true;

    public function __construct()
    {
        parent::__construct();
        self::$HookManager->register(
            'MAIN_MENU_DATA',
            [$this, 'menuData']
        );
        self::$HookManager->register(
            'PERMISSION_REGISTRY_DATA',
            [$this, 'registerPermissions']
        );
    }

    public function menuData($arguments)
    {
        if (!isset($arguments['hook_main']) || !is_array($arguments['hook_main'])) {
            return;
        }

        $arguments['hook_main']['oobboot'] = [
            _('OOB Boot Management'),
            'fa fa-power-off',
        ];
    }


    public function registerPermissions($arguments)
    {
        if (!isset($arguments['registry']) || !is_array($arguments['registry'])) {
            return;
        }

        $arguments['registry']['oobboot'] = ['view', 'create', 'edit', 'delete'];
    }
}
