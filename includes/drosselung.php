<?php
// Drosselung von Login-Fehlversuchen und Passwort-Reset-Anfragen.
//
// Jedes Ereignis wird mit Art und gehashtem Schlüssel (IP-Adresse,
// Benutzername, Eingabe) in drosselung_ereignisse gespeichert; IP-Adressen
// und Namen liegen also nie im Klartext in der DB. Ist die Tabelle nicht
// vorhanden oder die DB nicht erreichbar, wird nicht gedrosselt (fail open),
// damit das Login nicht an der Drosselung scheitert. Der Fehler landet im
// error_log.
require_once __DIR__ . '/db.php';

const DROSSELUNG_FENSTER_MINUTEN = 15;

// Login: Fehlversuche pro Benutzername und pro IP-Adresse im Fenster.
const DROSSELUNG_LOGIN_PRO_BENUTZER = 10;
const DROSSELUNG_LOGIN_PRO_IP       = 30;

// Passwort vergessen: Anfragen pro Eingabe und pro IP-Adresse im Fenster.
const DROSSELUNG_RESET_PRO_EINGABE = 3;
const DROSSELUNG_RESET_PRO_IP      = 10;

function drosselung_ip(): string
{
    // Bewusst nur REMOTE_ADDR: X-Forwarded-For kann jeder setzen.
    return 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unbekannt');
}

function drosselung_hash(string $art, string $schluessel): string
{
    return hash('sha256', $art . '|' . mb_strtolower(trim($schluessel)));
}

/**
 * true, wenn einer der Schlüssel sein Maximum im Fenster erreicht hat.
 *
 * @param array<string,int> $grenzen Schlüssel => erlaubte Ereignisse
 */
function drosselung_gesperrt(string $art, array $grenzen): bool
{
    try {
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM drosselung_ereignisse
             WHERE art = ? AND schluessel_hash = ?
               AND erstellt_am >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
        );
        foreach ($grenzen as $schluessel => $max) {
            $stmt->execute([$art, drosselung_hash($art, (string)$schluessel), DROSSELUNG_FENSTER_MINUTEN]);
            if ((int)$stmt->fetchColumn() >= $max) {
                return true;
            }
        }
    } catch (Throwable $e) {
        error_log('[Subventionssimulator] drosselung_gesperrt(): ' . $e->getMessage());
    }
    return false;
}

/** @param list<string> $schluessel */
function drosselung_vermerken(string $art, array $schluessel): void
{
    try {
        $stmt = db()->prepare('INSERT INTO drosselung_ereignisse (art, schluessel_hash) VALUES (?, ?)');
        foreach ($schluessel as $s) {
            $stmt->execute([$art, drosselung_hash($art, $s)]);
        }
        // Gelegentlich aufräumen: Ereignisse älter als einen Tag braucht niemand.
        if (random_int(1, 50) === 1) {
            db()->exec('DELETE FROM drosselung_ereignisse WHERE erstellt_am < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        }
    } catch (Throwable $e) {
        error_log('[Subventionssimulator] drosselung_vermerken(): ' . $e->getMessage());
    }
}

function drosselung_zuruecksetzen(string $art, string $schluessel): void
{
    try {
        db()->prepare('DELETE FROM drosselung_ereignisse WHERE art = ? AND schluessel_hash = ?')
            ->execute([$art, drosselung_hash($art, $schluessel)]);
    } catch (Throwable $e) {
        error_log('[Subventionssimulator] drosselung_zuruecksetzen(): ' . $e->getMessage());
    }
}
