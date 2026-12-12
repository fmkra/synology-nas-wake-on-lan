<?php
declare(strict_types=1);

// Public application-specific salt. PHP also generates a fresh random salt per hash.
const PASSWORD_SALT = 'synology-nas-wake-on-lan:1:a38bd6c14dfba270999c5022a199b635';
const SESSION_TIMEOUT = 1200;
const WOL_PORT = 9;
const DEVICES_FILE = __DIR__ . '/devices.local.php';
const PASSWORD_FILE = __DIR__ . '/password.local.php';

$devices = require (is_file(DEVICES_FILE) ? DEVICES_FILE : __DIR__ . '/devices.example.php');
$passwordHash = is_file(PASSWORD_FILE) ? require PASSWORD_FILE : '';

function passwordMaterial(string $password): string
{
    // Fixed-length hex output also avoids bcrypt's 72-byte input limit.
    return hash_hmac('sha256', $password, PASSWORD_SALT);
}

function validPassword(mixed $value): bool
{
    global $passwordHash;
    return is_string($value) && $value !== '' && strlen($value) <= 1024
        && $passwordHash !== '' && password_verify(passwordMaterial($value), $passwordHash);
}

function configured(array $device): bool
{
    $ip = $device['ip'] ?? '';
    $mac = $device['mac'] ?? '';
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && is_string($mac) && preg_match('/\A(?:[a-f0-9]{2}:){5}[a-f0-9]{2}\z/i', $mac);
}
