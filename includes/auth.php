<?php
require_once __DIR__ . '/db.php';

function auth_start(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Session-Cookie: für JavaScript unlesbar, nur über HTTPS (lokal per
        // php -S auch über HTTP), nicht bei Anfragen von fremden Seiten.
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (defined('APP_ENV') && APP_ENV === 'production');
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function auth_eingeloggt(): bool
{
    auth_start();
    return !empty($_SESSION['eingeloggt']);
}

/**
 * Prüft das Login und bei POST-Anfragen das CSRF-Token. Jede Seite mit
 * Formular ruft das auf (direkt oder über partials/header.php), darum
 * braucht jedes POST-Formular hinter dem Login csrf_feld().
 */
function auth_erforderlich(): void
{
    if (!auth_eingeloggt()) {
        $ziel = urlencode($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: /login.php?weiter=' . $ziel);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !csrf_gueltig($_POST['csrf'] ?? null)) {
        csrf_abweisen();
    }
}

function auth_benutzer_id(): int
{
    return (int)($_SESSION['benutzer_id'] ?? 0);
}

function auth_anzeigename(): string
{
    return $_SESSION['anzeigename'] ?? '';
}

function auth_anmelden(string $benutzer, string $passwort): bool
{
    $stmt = db()->prepare(
        'SELECT id, anzeigename, passwort_hash FROM benutzer WHERE benutzername = ? AND aktiv = 1'
    );
    $stmt->execute([$benutzer]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($passwort, $row['passwort_hash'])) {
        return false;
    }

    auth_start();
    session_regenerate_id(true);
    $_SESSION['eingeloggt']   = true;
    $_SESSION['benutzer_id']  = $row['id'];
    $_SESSION['benutzername'] = $benutzer;
    $_SESSION['anzeigename']  = $row['anzeigename'];
    // Neues Token pro Login.
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return true;
}

function auth_abmelden(): void
{
    auth_start();
    $_SESSION = [];
    session_destroy();
}

/**
 * Ziel nach dem Login: nur Pfade auf dieser Seite. Abgelehnt wird alles,
 * was ein Browser als fremde Adresse liest: «//host», «/\host»,
 * Steuerzeichen (Tab, Zeilenumbruch) und Schema-Angaben.
 */
function auth_sicheres_ziel(?string $ziel): string
{
    $ziel = (string)$ziel;
    if (!preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7f]*$#D', $ziel)) {
        return '/';
    }
    return $ziel;
}

// ---------------------------------------------------------------------
// CSRF-Schutz
// ---------------------------------------------------------------------

function csrf_token(): string
{
    auth_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Verstecktes Feld für POST-Formulare. */
function csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_gueltig(mixed $token): bool
{
    auth_start();
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function csrf_abweisen(): never
{
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Sitzung abgelaufen</title>'
        . '<link rel="stylesheet" href="/assets/css/reset.css">'
        . '<link rel="stylesheet" href="/assets/css/theme.css">'
        . '<link rel="stylesheet" href="/assets/css/shared-ui.css">'
        . '<link rel="stylesheet" href="/assets/css/utilities.css">'
        . '</head><body class="min-h-screen flex items-center justify-center">'
        . '<div class="card w-full max-w-sm shadow-sm p-8">'
        . '<h1 class="text-xl font-semibold mb-2">Sitzung abgelaufen</h1>'
        . '<p class="text-sm text-muted mb-6">Das Formular konnte nicht geprüft werden. '
        . 'Bitte lade die Seite neu und versuche es nochmals. Eingaben wurden nicht gespeichert.</p>'
        . '<a href="/" class="btn btn--primary w-full">Zur Startseite</a>'
        . '</div></body></html>';
    exit;
}
