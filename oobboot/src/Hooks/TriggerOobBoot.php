<?php
namespace FOG\Plugins\Oobboot\Hooks;

use FOG\Base\Hook;
use FOG\Plugins\Oobboot\Items\OobHost;

class TriggerOobBoot extends Hook
{
    public $name = 'TriggerOobBoot';
    public $description = 'Sets one-time PXE boot and power-cycles host via Redfish or IPMI on task creation.';
    public $active = true;

    public function __construct()
    {
        parent::__construct();
        self::$HookManager->register(
            'HOST_NEW_SETTINGS',
            [$this, 'onTaskCreate']
        );
    }

    public function onTaskCreate(array $arguments): void
    {
        // Only fire during task creation (Host::createImagePackage),
        // not during PXE check-in (TaskingElement) where TaskType is absent.
        if (!isset($arguments['TaskType'])) {
            return;
        }

        $host = $arguments['Host'] ?? null;
        if (!$host || !$host->isValid()) {
            return;
        }

        $hostID = (int) $host->get('id');

        self::$DB->query("SELECT * FROM `oobHosts` WHERE `oobHostID` = {$hostID} LIMIT 1");
        $rows = self::$DB->fetch(null, 'fetch_all')->get();

        if (!is_array($rows) || empty($rows[0])) {
            return;
        }

        $row = $rows[0];
        if ((string) ($row['oobEnabled'] ?? '0') !== '1') {
            return;
        }

        $oob = self::getClass(OobHost::class);
        $oob->set('hostID', $hostID)
            ->set('method', $row['oobMethod'] ?? 'redfish')
            ->set('ip', $row['oobIP'] ?? '')
            ->set('username', $row['oobUser'] ?? '')
            ->set('password', $row['oobPass'] ?? '')
            ->set('enabled', $row['oobEnabled'] ?? '0');

        $method = strtolower((string) $oob->get('method'));
        if ($method === 'redfish') {
            $this->triggerRedfish($oob);
        } else {
            $this->triggerIpmi($oob);
        }
    }

    private function triggerRedfish(OobHost $oob): void
    {
        $ip   = $oob->get('ip');
        $user = $oob->get('username');
        $pass = $oob->get('password');

        // 1. Dynamically discover the System URI (works for Dell iDRAC, HPE iLO, Supermicro)
        $systemsUrl = "https://{$ip}/redfish/v1/Systems";
        $systemsResp = $this->redfishRequest($systemsUrl, 'GET', $user, $pass);

        if (!$systemsResp || empty($systemsResp['Members'][0]['@odata.id'])) {
            error_log("[OOBBoot] Failed to discover Redfish System URI on {$ip}");
            return;
        }

        $systemUri = "https://{$ip}" . $systemsResp['Members'][0]['@odata.id'];

        // 2. Check current power state so we send 'On' if powered off, or 'ForceRestart' if running
        $systemInfo = $this->redfishRequest($systemUri, 'GET', $user, $pass);
        $powerState = $systemInfo['PowerState'] ?? 'On';

        // 3. Set one-time PXE boot
        $bootPayload = json_encode([
            'Boot' => [
                'BootSourceOverrideEnabled' => 'Once',
                'BootSourceOverrideTarget'  => 'Pxe',
            ],
        ]);
        $this->redfishRequest($systemUri, 'PATCH', $user, $pass, $bootPayload);

        // 4. Power on or force restart
        $resetType = ($powerState === 'Off') ? 'On' : 'ForceRestart';
        $resetPayload = json_encode(['ResetType' => $resetType]);
        $this->redfishRequest(
            "{$systemUri}/Actions/ComputerSystem.Reset",
            'POST',
            $user,
            $pass,
            $resetPayload
        );
    }

    private function redfishRequest(
        string $url,
        string $method,
        string $user,
        string $pass,
        ?string $body = null
    ): ?array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_USERPWD        => "{$user}:{$pass}",
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false, // Disable only on isolated management VLANs
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT        => 10,
        ];

        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $opts);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 300) {
            error_log("[OOBBoot] Redfish {$method} {$url} returned HTTP {$code}");
            return null;
        }

        return json_decode($raw, true);
    }

    private function triggerIpmi(OobHost $oob): void
    {
        $rawIp = (string) $oob->get('ip');
        $ip    = escapeshellarg($rawIp);
        $user  = escapeshellarg((string) $oob->get('username'));
        $pass  = escapeshellarg((string) $oob->get('password'));

        // Pass password via IPMI_PASSWORD (-E) so it is not exposed in process listings
        $base = "IPMI_PASSWORD={$pass} ipmitool -I lanplus -H {$ip} -U {$user} -E";

        // 1. Set one-time UEFI PXE boot (fall back to plain pxe if rejected)
        $bootOut = trim((string) shell_exec("{$base} chassis bootdev pxe options=efiboot 2>&1"));
        if (stripos($bootOut, 'Error') !== false || stripos($bootOut, 'Unable') !== false) {
            $bootOut = trim((string) shell_exec("{$base} chassis bootdev pxe 2>&1"));
            if (stripos($bootOut, 'Error') !== false || stripos($bootOut, 'Unable') !== false) {
                error_log("[OOBBoot] IPMI bootdev pxe failed on {$rawIp}: {$bootOut}");
                return;
            }
        }

        // 2. Check current power state: power on if off, otherwise cycle
        $statusOut = trim((string) shell_exec("{$base} chassis power status 2>&1"));
        $powerCmd = (stripos($statusOut, 'is off') !== false) ? 'on' : 'cycle';

        $powerOut = trim((string) shell_exec("{$base} chassis power {$powerCmd} 2>&1"));
        if (stripos($powerOut, 'Error') !== false || stripos($powerOut, 'Unable') !== false) {
            error_log("[OOBBoot] IPMI power {$powerCmd} failed on {$rawIp}: {$powerOut}");
        }
    }
}
