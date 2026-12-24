# FOG OobBoot

An automated Out-of-Band (OOB) PXE boot and power-cycle plugin for **FOG Project 1.8+**.

When a deployment or capture task is created in FOG, this plugin automatically sets a one-time PXE boot override and powers on or restarts the target host via **Redfish** or **IPMI**—removing the need to manually reboot servers or enter BIOS/UEFI boot menus.

## Features

- **Redfish & IPMI Support:** Works across Dell iDRAC, HPE iLO, Supermicro, and standard IPMI v2.0 / RMCP+ BMCs.
- **Dynamic Power-State Handling:** Checks current power state before acting—sends `On` / `power on` if powered off, or `ForceRestart` / `power cycle` if already running.
- **UEFI PXE with Legacy Fallback (IPMI):** Attempts `chassis bootdev pxe options=efiboot` first and falls back to standard `chassis bootdev pxe` if a BMC rejects the flag.
- **Auto-Negotiated IPMI Cipher Suites:** Omits the hardcoded `-C` flag so `ipmitool` negotiates the highest mutually supported cipher suite in mixed-hardware environments.
- **Safer Credential Passing:** Passes IPMI passwords via the `IPMI_PASSWORD` environment variable (`-E`) rather than `-P` on the command line.
- **Task-Creation Guard:** Hooks into `HOST_NEW_SETTINGS` and checks for `TaskType` so actions only trigger when a task is queued—never during PXE check-ins.
- **Native FOG 1.8 RBAC Integration:** Registers the `oobboot` permission node (`view`, `create`, `edit`, `delete`) in FOG's role permission matrix.
- **Quiet Production Logging:** Only writes `[OOBBoot]` entries to the Apache/PHP error log on actual failures.

## Requirements

- **FOG Project:** 1.8+
- **PHP Extensions:** `curl`, `json`
- **System Packages:** `ipmitool` (required only for IPMI-managed hosts)

```bash
# Debian / Ubuntu
apt install ipmitool

# RHEL / Rocky / AlmaLinux
dnf install ipmitool
```

## Installation

1. **Clone into FOG's web plugins directory:**
   Place the plugin directly inside `/var/www/fog/lib/plugins/oobboot` (do **not** duplicate it in `/opt/fog/plugins/`, as FOG's autoloader will scan both paths and emit duplicate class warnings).

   ```bash
   cd /var/www/fog/lib/plugins
   git clone https://github.com/Flashtekuk/FOG-OobBoot.git oobboot
   chown -R www-data:www-data /var/www/fog/lib/plugins/oobboot
   ```

   *(Replace `www-data:www-data` with `apache:apache` on RHEL-based systems.)*

2. **Reload PHP-FPM:**
   Clear OPcache so FOG's autoloader picks up the plugin classes cleanly:

   ```bash
   systemctl reload php*-fpm
   ```

3. **Enable the Plugin in FOG:**
   - Log in to the FOG web interface as an administrator.
   - Navigate to **Plugins** and activate **OobBoot**.
   - Open **OOB Boot Management** from the main navigation menu to map your hosts to their BMC credentials.

## Permissions (RBAC)

The plugin registers the `oobboot` permission node via `PERMISSION_REGISTRY_DATA` with the following actions:

- `oobboot.view`
- `oobboot.create`
- `oobboot.edit`
- `oobboot.delete`

If you use non-admin technician roles, edit the role in FOG and tick the required `oobboot` permissions in the permission matrix.

## How It Works

1. `TriggerOobBoot` listens on the `HOST_NEW_SETTINGS` hook.
2. When `$arguments['TaskType']` is present (indicating task creation in `Host::createImagePackage` rather than PXE check-in in `TaskingElement`), it looks up the host in the `oobHosts` table.
3. If an enabled mapping exists:
   - **Redfish:** Discovers the System URI via `/redfish/v1/Systems`, reads `PowerState`, sends a `PATCH` for one-time `Pxe` boot, and posts `On` or `ForceRestart` to `ComputerSystem.Reset`.
   - **IPMI:** Uses `IPMI_PASSWORD` with `ipmitool -I lanplus ... -E` to set one-time PXE boot (`options=efiboot` with fallback), checks `chassis power status`, and runs `power on` or `power cycle`.

## Troubleshooting

Check the Apache/PHP error log for `[OOBBoot]` entries:

```bash
tail -f /var/log/apache2/error.log | grep -i "OOBBoot"
```

- **No matching cipher suite (IPMI):**
  Test connectivity manually from the FOG server:
  ```bash
  IPMI_PASSWORD='PASS' ipmitool -I lanplus -H <BMC_IP> -U <USER> -E chassis power status
  ```
  Older BMCs may require adding a specific `-C` value (e.g., `-C 3`) in `src/Hooks/TriggerOobBoot.php`.

- **Class not found after moving or updating:**
  Reload PHP-FPM (`systemctl reload php*-fpm`) to clear stale OPcache paths.

- **Duplicate class warnings in logs:**
  Ensure only one copy of the plugin exists under `/var/www/fog/lib/plugins/oobboot` and remove any duplicate directory or symlink in `/opt/fog/plugins/`.

- **Permission denied (`oobboot.create required`):**
  Verify that your role has `oobboot.view`, `oobboot.create`, `oobboot.edit`, and `oobboot.delete` enabled in FOG's role permission matrix.

## Security Notes

- **Database Credentials:** BMC credentials are stored in the `oobHosts` database table. Ensure your FOG server and BMCs reside on an isolated management VLAN and restrict database access appropriately.
- **Redfish TLS Verification:** Redfish cURL requests currently disable TLS certificate verification (`CURLOPT_SSL_VERIFYPEER => false`, `CURLOPT_SSL_VERIFYHOST => false`) to accommodate self-signed BMC certificates. If your BMCs use trusted internal CA certificates, enable peer and host verification in `src/Hooks/TriggerOobBoot.php`.
- **IPMI Password Handling:** Passwords are passed to `ipmitool` via the `IPMI_PASSWORD` environment variable (`-E`) rather than `-P` so they are not exposed in process listings (`ps`).

## License

GNU General Public License v3.0
