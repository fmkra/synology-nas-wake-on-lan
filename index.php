<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';
startBrowserSession();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    if (($_POST['action'] ?? '') === 'logout') {
        resetSession();
        redirectToPage('', false, false);
    }
    login($_POST['password'] ?? null);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    textResponse(405, 'Wymagana metoda GET lub POST');
}

// Credentials supplied in old links are consumed before rendering any HTML.
if (array_key_exists('key', $_GET) || array_key_exists('password', $_GET)) {
    login($_GET['key'] ?? $_GET['password']);
}

$authenticated = signedIn();
$query = selection();
$single = $query !== '';
$selectedId = is_string($_GET['device'] ?? null) ? $_GET['device'] : '';
$selected = $single && $authenticated ? ($devices[$selectedId] ?? null) : null;
$alias = $_GET['name'] ?? '';
$displayName = $selected['name'] ?? '';
if ($selected && is_string($alias) && trim($alias) !== '' && strlen($alias) <= 160) {
    $displayName = trim($alias);
}

$title = !$authenticated ? 'Włącz komputer' : ($single ? ($selected ? $displayName : 'Nieznane urządzenie') : 'Twoje urządzenia');
[$notice, $error] = $_SESSION['notice'] ?? ['', false];
unset($_SESSION['notice']);
$csrf = $_SESSION['csrf'];
session_write_close();

function icon(string $id): void
{
    echo '<svg class="icon" aria-hidden="true"><use href="assets/icons.svg#' . $id . '"></use></svg>';
}

function wakeButton(string $id, array $device, string $query = ''): void
{
    global $csrf;
    if (!configured($device)) {
        echo '<button type="button" class="unconfigured" disabled>Brak konfiguracji</button>';
        return;
    }
    ?>
    <form method="post" action="wake.php<?= escape($query) ?>" class="wake">
      <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
      <input type="hidden" name="device" value="<?= escape($id) ?>">
      <button class="primary" type="submit" aria-label="Włącz <?= escape($device['name']) ?>">
        <?php icon('power') ?> Włącz
      </button>
    </form>
    <?php
}
?>
<!doctype html>
<html lang="pl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#eff0fb">
  <title><?= escape($title) ?> · Wake-on-LAN</title>
  <link rel="icon" href="assets/computer.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/ui.js" defer></script>
</head>
<body>
<main class="panel <?= !$authenticated ? 'login' : ($single ? 'single' : 'dashboard') ?>">
  <?php if ($authenticated): ?>
    <div class="topbar">
      <div class="brand"><?php icon('bolt') ?> Wake-on-LAN</div>
      <form method="post" action="index.php">
        <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
        <button class="quiet" type="submit" name="action" value="logout">Wyloguj <?php icon('logout') ?></button>
      </form>
    </div>
  <?php endif ?>
  <?php if (!$authenticated || $single): ?>
    <img class="computer" src="assets/computer.svg" width="160" height="128" alt="">
  <?php endif ?>
  <h1><?= escape($title) ?></h1>
  <?php if (!$authenticated): ?>
    <p class="subtitle">Zaloguj się, aby wybrać urządzenie.</p>
  <?php elseif ($single && $selected && $selected['name'] !== $displayName): ?>
    <p class="subtitle"><?= escape($selected['name']) ?></p>
  <?php endif ?>

  <?php if ($notice !== ''): ?>
    <p class="notice <?= $error ? 'error' : 'success' ?>" role="<?= $error ? 'alert' : 'status' ?>">
      <?php icon($error ? 'alert' : 'check') ?> <span><?= escape($notice) ?></span>
    </p>
  <?php endif ?>

  <?php if (!$authenticated): ?>
    <form method="post" action="index.php<?= escape($query) ?>" class="signin">
      <input type="hidden" name="csrf" value="<?= escape($csrf) ?>">
      <label for="password">Hasło</label>
      <div class="field">
        <?php icon('lock') ?>
        <input name="password" id="password" type="password" autocomplete="current-password"
               placeholder="Wpisz hasło" required maxlength="1024" <?= $error ? 'aria-invalid="true"' : '' ?>>
        <button class="reveal" type="button" aria-label="Pokaż hasło" hidden>
          <?php icon('eye'); icon('eye-off') ?>
        </button>
      </div>
      <button type="submit" class="primary">Zaloguj się <?php icon('arrow') ?></button>
    </form>
  <?php elseif ($single): ?>
    <?php if ($selected) wakeButton($selectedId, $selected, $query) ?>
    <a class="back" href="index.php"><?php icon('back') ?> Wszystkie urządzenia</a>
  <?php else: ?>
    <ul class="devices">
      <?php foreach ($devices as $id => $device): ?>
        <li>
          <div class="device-icon"><?php icon('desktop') ?></div>
          <h2><?= escape($device['name']) ?></h2>
          <?php wakeButton((string) $id, $device) ?>
        </li>
      <?php endforeach ?>
    </ul>
    <?php if (!$devices): ?><p class="subtitle">Brak dodanych urządzeń.</p><?php endif ?>
  <?php endif ?>
</main>
</body>
</html>
