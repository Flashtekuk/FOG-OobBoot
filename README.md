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
