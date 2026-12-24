<?php
namespace FOG\Plugins\Oobboot\Items;
use FOG\Base\FOGController;

class OobHost extends FOGController
{
    protected $databaseTable = 'oobHosts';

    protected $databaseFields = [
        'id'       => 'oobID',
        'hostID'   => 'oobHostID',
        'method'   => 'oobMethod',   // 'redfish' or 'ipmi'
        'ip'       => 'oobIP',
        'username' => 'oobUser',
        'password' => 'oobPass',     // Encrypt at rest before production use
        'enabled'  => 'oobEnabled',
    ];

    protected $databaseFieldsRequired = [
        'hostID',
        'method',
        'ip',
        'username',
        'password',
    ];
}
