<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/config.php';

function failSetup(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function readHidden(string $prompt): string
{
    if (!function_exists('exec') || !stream_isatty(STDIN)) {
        failSetup('A terminal is required. Alternatively, pipe one password line to php setup.php --stdin.');
    }
    fwrite(STDERR, $prompt);
    exec('stty -echo', $output, $status);
    if ($status !== 0) {
        failSetup('Cannot hide input. Use --stdin with a secure source instead.');
    }
    try {
        return rtrim((string) fgets(STDIN), "\r\n");
    } finally {
        exec('stty echo');
        fwrite(STDERR, PHP_EOL);
    }
}

umask(0077);
$mode = $argv[1] ?? '';
if ($mode === '--stdin') {
    $password = rtrim((string) fgets(STDIN), "\r\n");
} elseif ($mode === '--new-key') {
    $password = bin2hex(random_bytes(32));
} elseif ($mode === '') {
    $password = readHidden('New password: ');
    if ($password !== readHidden('Confirm password: ')) {
        failSetup('Passwords do not match.');
    }
} else {
    failSetup('Usage: php setup.php [--stdin | --new-key]');
}
if ($password === '' || strlen($password) > 1024) {
    failSetup('Choose a non-empty password up to 1024 bytes.');
}

if (!is_file(DEVICES_FILE) && !copy(__DIR__ . '/devices.example.php', DEVICES_FILE)) {
    failSetup('Could not create devices.local.php.');
}
$hash = password_hash(passwordMaterial($password), PASSWORD_DEFAULT);
$contents = "<?php\nreturn " . var_export($hash, true) . ";\n";
$temp = __DIR__ . '/password.local.php.' . bin2hex(random_bytes(8)) . '.php';
if (file_put_contents($temp, $contents, LOCK_EX) !== strlen($contents) || !rename($temp, PASSWORD_FILE)) {
    @unlink($temp);
    failSetup('Could not write password.local.php.');
}
if ($mode === '--new-key') {
    echo 'New client key (save privately): ', $password, PHP_EOL;
}
echo "Password updated. Check devices.local.php and PHP worker read permissions.\n";
