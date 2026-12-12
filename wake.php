<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== '--new-key') {
        exit("Use php setup.php to set a password or php wake.php --new-key to replace it with a random key.\n");
    }
    require __DIR__ . '/setup.php';
    exit;
}

require_once __DIR__ . '/app.php';

function sendWakePacket(array $device): bool
{
    $mac = hex2bin(str_replace(':', '', $device['mac']));
    $packet = str_repeat("\xff", 6) . str_repeat($mac, 16);

    // An ephemeral UDP source port lets PHP streams enable SO_BROADCAST.
    $context = stream_context_create(['socket' => ['so_broadcast' => true]]);
    $socket = @stream_socket_server('udp://0.0.0.0:0', $errno, $error, STREAM_SERVER_BIND, $context);
    if ($socket === false) {
        return false;
    }
    $sent = @stream_socket_sendto($socket, $packet, 0, $device['ip'] . ':' . WOL_PORT);
    fclose($socket);
    return $sent === strlen($packet);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $_GET) {
        require __DIR__ . '/index.php';
        exit;
    }
    header('Allow: POST');
    textResponse(405, 'Wymagana metoda POST');
}

// Existing programmatic clients send key + device. Browser forms use a session and CSRF.
$api = array_key_exists('key', $_POST);
if ($api) {
    if ($passwordHash === '') {
        textResponse(503, 'Brak konfiguracji klucza');
    }
    if (!validPassword($_POST['key'])) {
        textResponse(403, 'Błąd: Nieprawidłowy klucz');
    }
} else {
    if (!isset($_POST['csrf'])) {
        textResponse(403, 'Błąd: Brak klucza');
    }
    startBrowserSession();
    if (!signedIn()) {
        redirectToPage('Sesja wygasła. Zaloguj się ponownie.', true);
    }
    checkCsrf();
}

$id = $_POST['device'] ?? null;
if (!is_string($id) || !isset($devices[$id])) {
    $status = 404;
    $message = 'Nie znaleziono urządzenia';
} elseif (!configured($devices[$id])) {
    $status = 503;
    $message = 'Sprawdź konfigurację urządzenia';
} elseif (!sendWakePacket($devices[$id])) {
    $status = 502;
    $message = 'Nie udało się wysłać pakietu';
} else {
    $status = 200;
    $message = 'Wysłano pakiet wybudzający';
}

if ($api) {
    textResponse($status, $message);
}
if ($status === 200) {
    $message = 'Wysłano pakiet do urządzenia „' . $devices[$id]['name'] . '”.';
}
redirectToPage($message, $status !== 200);
