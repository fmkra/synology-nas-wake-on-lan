<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");

function textResponse(int $status, string $message): void
{
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code($status);
    exit($message . "\n");
}

function startBrowserSession(): void
{
    $path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
    session_name('WOLSESSION');
    session_cache_limiter('');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $path,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $_SERVER['SERVER_PORT'] === '443',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0])) {
        textResponse(503, 'Nie udało się rozpocząć sesji.');
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function resetSession(): void
{
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    if (!session_regenerate_id(true)) {
        textResponse(503, 'Nie udało się odnowić sesji.');
    }
}

function signedIn(): bool
{
    global $passwordHash;
    if (empty($_SESSION['version'])) {
        return false;
    }
    if ($passwordHash === '' || !hash_equals(hash('sha256', PASSWORD_SALT . $passwordHash), $_SESSION['version'])
        || time() - $_SESSION['active'] >= SESSION_TIMEOUT) {
        resetSession();
        return false;
    }
    $_SESSION['active'] = time();
    return true;
}

function checkCsrf(): void
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        textResponse(403, 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.');
    }
}

// Build the only allowed return URL. Never forward a password or accept external URLs.
function selection(): string
{
    if (!array_key_exists('device', $_GET)) {
        return '';
    }
    $id = $_GET['device'];
    $args = ['device' => is_string($id) && strlen($id) <= 128 ? $id : ''];
    $name = $_GET['name'] ?? '';
    if (is_string($name) && trim($name) !== '' && strlen($name) <= 160) {
        $args['name'] = trim($name);
    }
    return '?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986);
}

function redirectToPage(string $message = '', bool $error = false, bool $keepSelection = true): void
{
    if ($message !== '') {
        $_SESSION['notice'] = [$message, $error];
    }
    header('Location: index.php' . ($keepSelection ? selection() : ''), true, 303);
    exit;
}

function login(mixed $password): void
{
    global $passwordHash;
    resetSession();
    if ($passwordHash === '') {
        redirectToPage('Hasło nie zostało jeszcze skonfigurowane.', true);
    }
    if (!validPassword($password)) {
        redirectToPage('Nieprawidłowe hasło. Spróbuj ponownie.', true);
    }
    $_SESSION['version'] = hash('sha256', PASSWORD_SALT . $passwordHash);
    $_SESSION['active'] = time();
    redirectToPage();
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
