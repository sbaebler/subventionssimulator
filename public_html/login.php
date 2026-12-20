<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/drosselung.php';

if (auth_eingeloggt()) {
    header('Location: /');
    exit;
}

$erfolg   = isset($_GET['zurueckgesetzt']);
$fehler   = false;
$gesperrt = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $benutzer = trim((string)($_POST['benutzer'] ?? ''));
    $passwort = (string)($_POST['passwort'] ?? '');
    $schluesselBenutzer = 'benutzer:' . $benutzer;

    if (drosselung_gesperrt('login', [
        $schluesselBenutzer => DROSSELUNG_LOGIN_PRO_BENUTZER,
        drosselung_ip()     => DROSSELUNG_LOGIN_PRO_IP,
    ])) {
        // Passwort gar nicht erst prüfen.
        $gesperrt = true;
    } elseif (auth_anmelden($benutzer, $passwort)) {
        drosselung_zuruecksetzen('login', $schluesselBenutzer);
        header('Location: ' . auth_sicheres_ziel($_GET['weiter'] ?? '/'));
        exit;
    } else {
        drosselung_vermerken('login', [$schluesselBenutzer, drosselung_ip()]);
        $fehler = true;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Anmelden – <?= defined('APP_NAME') ? htmlspecialchars(APP_NAME) : 'Subventionssimulator' ?></title>
  <link rel="stylesheet" href="/assets/css/reset.css">
  <link rel="stylesheet" href="/assets/css/theme.css">
  <link rel="stylesheet" href="/assets/css/shared-ui.css">
  <link rel="stylesheet" href="/assets/css/utilities.css">
</head>
<body class="min-h-screen flex items-center justify-center">

<div class="card w-full max-w-sm shadow-sm p-8">
  <h1 class="text-xl font-semibold text-center mb-1">
    <?= defined('APP_NAME') ? htmlspecialchars(APP_NAME) : 'Subventionssimulator' ?>
  </h1>
  <p class="text-sm text-muted text-center mb-6">Bitte melde dich an</p>

  <?php if ($erfolg): ?>
  <div class="alert alert--success mb-4">
    Passwort erfolgreich geändert. Du kannst dich jetzt anmelden.
  </div>
  <?php endif; ?>

  <?php if ($gesperrt): ?>
  <div class="alert alert--error mb-4">
    Zu viele Fehlversuche. Bitte warte <?= DROSSELUNG_FENSTER_MINUTEN ?> Minuten
    und versuche es dann nochmals.
  </div>
  <?php endif; ?>

  <?php if ($fehler): ?>
  <div class="alert alert--error mb-4">
    Benutzername oder Passwort falsch.
  </div>
  <?php endif; ?>

  <form method="post" action="/login.php<?= isset($_GET['weiter']) ? '?weiter=' . urlencode($_GET['weiter']) : '' ?>">
    <div class="mb-4">
      <label for="benutzer" class="block text-sm font-medium mb-1">Benutzername</label>
      <input type="text" id="benutzer" name="benutzer" required autofocus
             value="<?= htmlspecialchars($_POST['benutzer'] ?? '') ?>"
             class="input">
    </div>
    <div class="mb-6">
      <label for="passwort" class="block text-sm font-medium mb-1">Passwort</label>
      <input type="password" id="passwort" name="passwort" required
             class="input">
    </div>
    <button type="submit" class="btn btn--primary w-full">
      Anmelden
    </button>
  </form>

  <p class="text-sm text-center mt-4">
    <a href="/passwort-vergessen.php" class="link-muted">Passwort vergessen?</a>
  </p>
</div>

</body>
</html>
