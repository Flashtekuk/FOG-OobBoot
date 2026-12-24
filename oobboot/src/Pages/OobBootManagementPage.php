<?php
namespace FOG\Plugins\Oobboot\Pages;

use FOG\Auth\CSRF;
use FOG\Base\FOGPage;

class OobBootManagementPage extends FOGPage
{
    public $node = 'oobboot';

    public function __construct($name = '')
    {
        $this->name = _('OOB Boot Management');
        parent::__construct($this->name);

        $this->menu = [
            'list' => _('List All OOB Hosts'),
            'add'  => _('Create New OOB Host'),
        ];
    }

    public function index(...$args)
    {
        $this->title = _('OOB Boot Management');

        echo '<div class="mb-3">';
        echo '<a href="?node=oobboot&sub=add" class="btn btn-primary">+ ' . _('Create New OOB Host') . '</a>';
        echo '</div>';

        self::$DB->query("SELECT * FROM `oobHosts` ORDER BY `oobID` ASC");
        $rows = self::$DB->fetch(null, 'fetch_all')->get();
        if (!is_array($rows)) {
            $rows = [];
        }

        if (empty($rows)) {
            echo '<div class="alert alert-info">' . _('No OOB host mappings found.') . '</div>';
            return;
        }

        // Load host names in one lookup map
        $hostNames = [];
        self::$DB->query("SELECT `hostID`, `hostName` FROM `hosts`");
        $hostRows = self::$DB->fetch(null, 'fetch_all')->get();
        if (is_array($hostRows)) {
            foreach ($hostRows as $hr) {
                $hostNames[(int) ($hr['hostID'] ?? 0)] = (string) ($hr['hostName'] ?? '');
            }
        }

        $csrf = htmlspecialchars(CSRF::token(), ENT_QUOTES);

        echo '<table class="table table-striped table-bordered">';
        echo '<thead><tr>';
        echo '<th>' . _('FOG Host') . '</th>';
        echo '<th>' . _('Method') . '</th>';
        echo '<th>' . _('BMC IP') . '</th>';
        echo '<th>' . _('Username') . '</th>';
        echo '<th>' . _('Enabled') . '</th>';
        echo '<th>' . _('Actions') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $oobID    = (int) ($row['oobID'] ?? 0);
            $hostID   = (int) ($row['oobHostID'] ?? 0);
            $hostName = $hostNames[$hostID] ?? _('Unknown Host') . " (#{$hostID})";
            $method   = strtoupper((string) ($row['oobMethod'] ?? ''));
            $ip       = (string) ($row['oobIP'] ?? '');
            $user     = (string) ($row['oobUser'] ?? '');
            $enabled  = ((string) ($row['oobEnabled'] ?? '0')) === '1' ? _('Yes') : _('No');

            echo '<tr>';
            echo '<td>' . htmlspecialchars($hostName, ENT_QUOTES) . '</td>';
            echo '<td>' . htmlspecialchars($method, ENT_QUOTES) . '</td>';
            echo '<td>' . htmlspecialchars($ip, ENT_QUOTES) . '</td>';
            echo '<td>' . htmlspecialchars($user, ENT_QUOTES) . '</td>';
            echo '<td>' . htmlspecialchars($enabled, ENT_QUOTES) . '</td>';
            echo '<td class="text-nowrap">';
            echo '<a href="?node=oobboot&sub=edit&id=' . $oobID . '" class="btn btn-sm btn-secondary mr-1 me-1">' . _('Edit') . '</a>';
            echo '<form method="post" action="index.php?node=oobboot&sub=delete&id=' . $oobID . '" class="d-inline">';
            echo '<input type="hidden" name="_csrf" value="' . $csrf . '">';
            echo '<button type="button" class="btn btn-sm btn-danger oob-submit-btn">' . _('Delete') . '</button>';
            echo '</form>';
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<script src="js/fog/oob.js"></script>';
    }

    public function add(...$args)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->addPost();
            return;
        }

        $this->title = _('Add OOB Host Mapping');
        $this->renderForm(null, 'index.php?node=oobboot&sub=add');
    }

    public function addPost()
    {
        $hostID   = (int) filter_input(INPUT_POST, 'hostID');
        $method   = filter_input(INPUT_POST, 'method') === 'ipmi' ? 'ipmi' : 'redfish';
        $ip       = trim((string) filter_input(INPUT_POST, 'ip'));
        $username = trim((string) filter_input(INPUT_POST, 'username'));
        $password = (string) filter_input(INPUT_POST, 'password');
        $enabled  = filter_input(INPUT_POST, 'enabled') ? '1' : '0';

        $ipEsc   = addslashes($ip);
        $userEsc = addslashes($username);
        $passEsc = addslashes($password);

        $sql = "INSERT INTO `oobHosts` (`oobHostID`, `oobMethod`, `oobIP`, `oobUser`, `oobPass`, `oobEnabled`)
                VALUES ({$hostID}, '{$method}', '{$ipEsc}', '{$userEsc}', '{$passEsc}', '{$enabled}')";

        if (self::$DB->query($sql)) {
            $this->setMessage(_('OOB Host saved.'));
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        echo '<div class="alert alert-danger">' . _('Failed to save OOB Host to database. Check the Apache error log.') . '</div>';
        $this->renderForm(null, 'index.php?node=oobboot&sub=add');
    }

    public function edit(...$args)
    {
        $id = (int) filter_input(INPUT_GET, 'id');
        if ($id <= 0) {
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->editPost($id);
            return;
        }

        self::$DB->query("SELECT * FROM `oobHosts` WHERE `oobID` = {$id} LIMIT 1");
        $rows = self::$DB->fetch(null, 'fetch_all')->get();
        if (!is_array($rows) || empty($rows[0])) {
            $this->setMessage(_('OOB Host mapping not found.'));
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        $this->title = _('Edit OOB Host Mapping');
        $this->renderForm($rows[0], "index.php?node=oobboot&sub=edit&id={$id}");
    }

    public function editPost(int $id = 0)
    {
        if ($id <= 0) {
            $id = (int) filter_input(INPUT_GET, 'id');
        }
        if ($id <= 0) {
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        $hostID   = (int) filter_input(INPUT_POST, 'hostID');
        $method   = filter_input(INPUT_POST, 'method') === 'ipmi' ? 'ipmi' : 'redfish';
        $ip       = trim((string) filter_input(INPUT_POST, 'ip'));
        $username = trim((string) filter_input(INPUT_POST, 'username'));
        $password = (string) filter_input(INPUT_POST, 'password');
        $enabled  = filter_input(INPUT_POST, 'enabled') ? '1' : '0';

        $ipEsc   = addslashes($ip);
        $userEsc = addslashes($username);

        $passSql = '';
        if ($password !== '') {
            $passEsc = addslashes($password);
            $passSql = ", `oobPass` = '{$passEsc}'";
        }

        $sql = "UPDATE `oobHosts`
                SET `oobHostID` = {$hostID},
                    `oobMethod` = '{$method}',
                    `oobIP` = '{$ipEsc}',
                    `oobUser` = '{$userEsc}',
                    `oobEnabled` = '{$enabled}'{$passSql}
                WHERE `oobID` = {$id}";

        if (self::$DB->query($sql)) {
            $this->setMessage(_('OOB Host updated.'));
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        echo '<div class="alert alert-danger">' . _('Failed to update OOB Host.') . '</div>';
        $this->renderForm([
            'oobID'      => $id,
            'oobHostID'  => $hostID,
            'oobMethod'  => $method,
            'oobIP'      => $ip,
            'oobUser'    => $username,
            'oobEnabled' => $enabled,
        ], "index.php?node=oobboot&sub=edit&id={$id}");
    }

    public function delete(...$args)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect("?node={$this->node}&sub=list");
            return;
        }

        $id = (int) filter_input(INPUT_GET, 'id');
        if ($id > 0) {
            self::$DB->query("DELETE FROM `oobHosts` WHERE `oobID` = {$id}");
            $this->setMessage(_('OOB Host deleted.'));
        }

        $this->redirect("?node={$this->node}&sub=list");
    }

    private function renderForm(?array $row = null, string $action = 'index.php?node=oobboot&sub=add'): void
    {
        $isEdit       = $row !== null;
        $selectedHost = $isEdit ? (int) ($row['oobHostID'] ?? 0) : 0;
        $method       = $isEdit ? (string) ($row['oobMethod'] ?? 'redfish') : 'redfish';
        $ip           = htmlspecialchars($isEdit ? (string) ($row['oobIP'] ?? '') : '', ENT_QUOTES);
        $user         = htmlspecialchars($isEdit ? (string) ($row['oobUser'] ?? '') : '', ENT_QUOTES);
        $chk          = (!$isEdit || ((string) ($row['oobEnabled'] ?? '0')) === '1') ? 'checked' : '';
        $passHint     = $isEdit ? _('Leave blank to keep existing password') : '';
        $passReq      = $isEdit ? '' : 'required';
        $btnLabel     = $isEdit ? _('Update') : _('Save');

        echo '<form id="oob-add-form" method="post" action="' . htmlspecialchars($action, ENT_QUOTES) . '" novalidate>';
        echo '<input type="hidden" name="_csrf" value="' . htmlspecialchars(CSRF::token(), ENT_QUOTES) . '">';
        echo '<table class="table table-striped">';

        // FOG Host Dropdown
        echo '<tr><td>' . _('FOG Host') . '</td><td><select name="hostID" class="form-control">';
        self::$DB->query("SELECT `hostID`, `hostName` FROM `hosts` ORDER BY `hostName` ASC");
        $hosts = self::$DB->fetch(null, 'fetch_all')->get();
        if (!is_array($hosts)) {
            $hosts = [];
        }
        foreach ($hosts as $hr) {
            $id   = (int) ($hr['hostID'] ?? 0);
            $name = htmlspecialchars((string) ($hr['hostName'] ?? ''), ENT_QUOTES);
            $sel  = ($id === $selectedHost) ? 'selected' : '';
            echo "<option value=\"{$id}\" {$sel}>{$name}</option>";
        }
        echo '</select></td></tr>';

        // Method Dropdown
        echo '<tr><td>' . _('Method') . '</td><td><select name="method" class="form-control">';
        echo '<option value="redfish"' . ($method === 'redfish' ? ' selected' : '') . '>Redfish REST API</option>';
        echo '<option value="ipmi"' . ($method === 'ipmi' ? ' selected' : '') . '>IPMI (ipmitool)</option>';
        echo '</select></td></tr>';

        // BMC IP, User, Password, Enabled
        echo '<tr><td>' . _('BMC IP Address') . "</td><td><input type=\"text\" name=\"ip\" value=\"{$ip}\" class=\"form-control\" required></td></tr>";
        echo '<tr><td>' . _('Username') . "</td><td><input type=\"text\" name=\"username\" value=\"{$user}\" class=\"form-control\" required></td></tr>";
        echo '<tr><td>' . _('Password') . "</td><td><input type=\"password\" name=\"password\" placeholder=\"{$passHint}\" class=\"form-control\" {$passReq}></td></tr>";
        echo '<tr><td>' . _('Enabled') . "</td><td><input type=\"checkbox\" name=\"enabled\" value=\"1\" {$chk}></td></tr>";

        echo '<tr><td colspan="2">';
        echo '<button id="oob-save-btn" type="button" class="btn btn-primary mr-2 me-2 oob-submit-btn">' . $btnLabel . '</button>';
        echo '<a href="?node=oobboot&sub=list" class="btn btn-secondary">' . _('Cancel') . '</a>';
        echo '</td></tr>';
        echo '</table></form>';
        echo '<script src="js/fog/oob.js"></script>';
    }
}
