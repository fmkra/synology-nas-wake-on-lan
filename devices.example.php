<?php
// Copy to devices.local.php or run setup.php, which creates that file if missing.
// Use the subnet broadcast address on the local LAN or a reserved PC IP on a routed LAN.
// Keep device IDs stable for bookmarks. Leave the IP or MAC blank to disable a button.
//
// Examples with fictitious addresses (assuming the NAS is on 192.168.10.0/24):
// 'home' => ['name' => 'Dom',   'ip' => '192.168.10.255', 'mac' => '02:00:00:00:00:01'],
// 'work' => ['name' => 'Biuro', 'ip' => '192.168.20.21',  'mac' => '02:00:00:00:00:02'],
return [
    'dom'         => ['name' => 'Dom',           'ip' => '', 'mac' => ''],
    'stacja0'     => ['name' => 'STACJA0',       'ip' => '', 'mac' => ''],
    'stacja1'     => ['name' => 'STACJA1',       'ip' => '', 'mac' => ''],
    'stacja0-dom' => ['name' => 'STACJA0 · Dom', 'ip' => '', 'mac' => ''],
];
