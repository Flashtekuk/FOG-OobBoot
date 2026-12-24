<?php
$fog_plugin = [];
$fog_plugin['name'] = 'oobboot';
$fog_plugin['description'] = 'Triggers one-time PXE boots via Redfish API or IPMI (Dell iDRAC, HPE iLO, Supermicro) when a task is queued.';
$fog_plugin['menuicon'] = 'fa fa-power-off';
$fog_plugin['menuicon_hover'] = null;
$fog_plugin['entrypoint'] = 'html/run.php';
$fog_plugin['fog_min'] = '1.6.0';
$fog_plugin['fog_max'] = '1.8.99';
$fog_plugin['version'] = '0.1.0';
$fog_plugin['author'] = 'Neil Stone';
