<?php
// Swiss-Sailing-Rapport mit verschlüsselten AHV-Nummern:
//   php tests/feldkrypto_rapport.php
// Braucht eine Dev-DB mit dem Schema beider Apps und FELD_SCHLUESSEL in
// config.php; bricht bei APP_ENV === 'production' ab. Alles läuft mit
// erfundenen Daten, die am Ende gelöscht werden.

require_once __DIR__ . '/../includes/SwissSailingRapport.php';
if (!defined('APP_ENV') || APP_ENV === 'production') { echo "Abbruch: nur gegen eine Dev-/Test-DB.\n"; exit(2); }

$fehler = 0;
function pruefe(string $name, $ist, $soll = true): void {
    global $fehler;
    if ($ist === $soll) { echo "ok     $name\n"; return; }
    $fehler++;
    echo "FEHLER $name: " . var_export($ist, true) . ' statt ' . var_export($soll, true) . "\n";
}
function wirft(callable $f): bool { try { $f(); return false; } catch (FeldKryptoException) { return true; } }

$S = SwissSailingRapport::class;
const AHV_A = '756.9217.0769.85';   // veröffentlichte Beispielnummer
const AHV_B = '756.0000.0000.19';   // erfunden
pruefe('Maske', [$S::ahvMaskiert(AHV_A), $S::ahvMaskiert('123'), $S::ahvMaskiert(null)], ['756.****.****.85', '****', '']);

$pdo = db();
$name = 'fktest_' . bin2hex(random_bytes(4));
$schluessel = [];
try {
    $pdo->prepare("INSERT INTO cm_users (benutzername, anzeigename, passwort_hash, rolle) VALUES (?, 'Test', 'x', 'admin')")->execute([$name]);
    $uid = (int)$pdo->lastInsertId();
    $klasse = (int)$pdo->query('SELECT id FROM cm_klassen WHERE ist_demo = 0 AND ist_uebergreifend = 0 ORDER BY id LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO cm_events (klasse_id, bezeichnung, datum_von, datum_bis, kategorie, status, erstellt_von)
                   VALUES (?, ?, '2026-07-06', '2026-07-10', 'breitensport', 'durchgefuehrt', ?)")->execute([$klasse, $name, $uid]);
    $eid = (int)$pdo->lastInsertId();
    $tn = [];
    foreach (['Eva', 'Tim', 'Uli'] as $v) {
        $pdo->prepare("INSERT INTO cm_teilnehmer (event_id, email_norm, vorname, nachname, jahrgang, anwesend) VALUES (?, ?, ?, 'Test', 2012, 1)")
            ->execute([$eid, "$v@example.com", $v]);
        $tn[$v] = (int)$pdo->lastInsertId();
        $schluessel[$v] = $S::schluessel("$v@example.com", $v, 'Test');
    }
    $setzen = $pdo->prepare('UPDATE cm_teilnehmer SET ahv_nr = ? WHERE id = ?');
    $setzen->execute([FeldKrypto::verschluesseln(AHV_A, FeldKrypto::kontext('cm_teilnehmer', 'ahv_nr', $tn['Eva'])), $tn['Eva']]);
    $setzen->execute([AHV_A, $tn['Tim']]);   // alter Klartext
    $event = array_values(array_filter($S::events(2026), fn($e) => (int)$e['id'] === $eid))[0];
    $nr = fn() => array_column($S::athleten($event), 'js_nr', 'vorname');
    pruefe('gemischter Bestand', $nr(), ['Eva' => AHV_A, 'Tim' => AHV_A, 'Uli' => null]);

    $db = function (string $v) use ($pdo, &$schluessel) {
        $s = $pdo->prepare('SELECT js_nr FROM swisssailing_athleten WHERE schluessel = ?'); $s->execute([$schluessel[$v]]); return $s->fetchColumn();
    };
    $S::speichern([$schluessel['Uli'] => ['js_nr' => '7560000000019']], null);
    pruefe('Korrektur verschlüsselt gespeichert', [str_starts_with((string)$db('Uli'), 'enc1:'), $nr()['Uli']], [true, AHV_B]);
    $S::speichern([$schluessel['Uli'] => ['js_nr' => '', 'lizenz_nr' => '77']], null);
    pruefe('leeres Feld lässt Korrektur stehen', $nr()['Uli'], AHV_B);

    $xlsx = $S::xlsx($S::zellen($event, ['organisator' => 'ZSF', 'verantwortlich' => 'V', 'kontakt' => ''], [], $S::athleten($event)));
    $tmp = tempnam(sys_get_temp_dir(), 't'); file_put_contents($tmp, $xlsx);
    $zip = new ZipArchive(); $zip->open($tmp); $xml = $zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close(); unlink($tmp);
    pruefe('Excel: volle Nummern, kein Chiffrat', [substr_count($xml, AHV_A), substr_count($xml, AHV_B), str_contains($xml, 'enc1:')], [2, 1, false]);

    $S::speichern([$schluessel['Uli'] => ['js_nr' => '', 'lizenz_nr' => '77', 'js_nr_loeschen' => '1']], null);
    pruefe('Korrektur ausdrücklich gelöscht', [$db('Uli'), $nr()['Uli']], [null, null]);

    FeldKrypto::$testSchluessel = base64_encode(random_bytes(32));
    pruefe('falscher Schlüssel: kein Rapport', wirft(fn() => $S::athleten($event)));
    FeldKrypto::$testSchluessel = '';
    pruefe('ohne Schlüssel: Speichern bricht ab', wirft(fn() => $S::speichern([$schluessel['Uli'] => ['js_nr' => '7560000000019']], null)));
    FeldKrypto::$testSchluessel = null;
    pruefe('… und schreibt nichts', $db('Uli'), null);
    // Wert einer anderen Person untergeschoben
    $pdo->prepare('UPDATE cm_teilnehmer z JOIN cm_teilnehmer q ON q.id = ? SET z.ahv_nr = q.ahv_nr WHERE z.id = ?')->execute([$tn['Eva'], $tn['Uli']]);
    pruefe('kopierter Wert fällt auf', wirft(fn() => $S::athleten($event)));
} finally {
    FeldKrypto::$testSchluessel = null;
    foreach ($schluessel as $s) $pdo->prepare('DELETE FROM swisssailing_athleten WHERE schluessel = ?')->execute([$s]);
    if (isset($eid)) $pdo->prepare('DELETE FROM cm_events WHERE id = ?')->execute([$eid]);
    if (isset($uid)) $pdo->prepare('DELETE FROM cm_users WHERE id = ?')->execute([$uid]);
}
echo $fehler ? "\n$fehler Fehler\n" : "\nAlles ok\n";
exit($fehler ? 1 : 0);
