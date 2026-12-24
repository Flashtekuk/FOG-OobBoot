<?php
namespace FOG\Plugins\Oobboot\Managers;
use FOG\Base\FOGManagerController;

class OobHostManager extends FOGManagerController
{
    public $tablename = 'oobHosts';

    public function install(): bool
    {
        $this->uninstall();
        $sql = \Schema::createTable(
            $this->tablename,
            true,
            [
                'oobID',
                'oobHostID',
                'oobMethod',
                'oobIP',
                'oobUser',
                'oobPass',
                'oobEnabled',
            ],
            [
                'INTEGER',
                'INTEGER',
                'VARCHAR(16)',
                'VARCHAR(255)',
                'VARCHAR(255)',
                'VARCHAR(255)',
                'ENUM(\'0\',\'1\')',
            ],
            [
                false,
                false,
                false,
                false,
                false,
                false,
                false,
            ],
            [
                false,
                false,
                "'redfish'",
                false,
                false,
                false,
                "'1'",
            ],
            [
                'oobID',
            ],
            'InnoDB',
            'utf8mb4',
            'oobID',
            'oobID'
        );

        return self::$DB->query($sql);
    }

    public function uninstall(): bool
    {
        return self::$DB->query("DROP TABLE IF EXISTS `{$this->tablename}`");
    }
}
