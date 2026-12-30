<?php
// ---------------------------------------------------------------------
// Verschlüsselung einzelner Datenbankfelder (AES-256-GCM): Bankdaten und
// AHV-Nummern. IDENTISCHE KOPIE im Class Manager Tool und im
// Subventionssimulator (beide lesen dieselbe Datenbank) – Änderungen immer in
// beiden Projekten; tests/feldkrypto.php im Class Manager Tool vergleicht sie.
//
// Gespeichert wird  enc1:<base64(IV 12 Byte | Tag 16 Byte | Chiffrat)>.
// Der Kontext («tabelle.spalte:id») ist Teil der Prüfsumme: Ein Wert lässt
// sich nicht unbemerkt in eine andere Zeile oder Spalte kopieren.
//
// Schlüssel: FELD_SCHLUESSEL in config.php, base64 von 32 Zufallsbytes, in
// beiden Apps derselbe. Fehlt er oder ist er ungültig, wird geworfen – es wird
// nie Klartext geschrieben. Meldungen enthalten nie Werte oder Schlüssel.
//
// Bewusst DB-frei, damit alles ohne Datenbank testbar bleibt.
// ---------------------------------------------------------------------

class FeldKryptoException extends RuntimeException {}

class FeldKrypto {

    public const PRAEFIX = 'enc1:';

    // Übergangszeit: Werte ohne Präfix gelten beim LESEN als alter Klartext.
    // Nach der Umstellung der Bestandsdaten entfällt das (Branch
    // sicherheit/feldverschluesselung-abschluss).
    public const KLARTEXT_LESBAR = true;

    // Nur für Tests: ersetzt FELD_SCHLUESSEL ('' = kein Schlüssel).
    public static ?string $testSchluessel = null;

    // Wirft, wenn kein brauchbarer Schlüssel da ist. Vor Abläufen aufrufen,
    // die viele Zeilen schreiben, damit sie gar nicht erst beginnen.
    public static function pruefen(): void {
        self::schluessel();
    }

    public static function kontext(string $tabelle, string $spalte, int|string $id): string {
        if ((string)$id === '' || (string)$id === '0') {
            throw new FeldKryptoException('Kontext ohne Zeilen-ID.');
        }
        return $tabelle . '.' . $spalte . ':' . $id;
    }

    public static function istVerschluesselt(?string $wert): bool {
        return $wert !== null && str_starts_with($wert, self::PRAEFIX);
    }

    // null und '' ergeben null (nichts erfasst).
    public static function verschluesseln(?string $klartext, string $kontext): ?string {
        if ($klartext === null || $klartext === '') {
            return null;
        }
        $iv    = random_bytes(12);
        $tag   = '';
        $daten = openssl_encrypt($klartext, 'aes-256-gcm', self::schluessel(), OPENSSL_RAW_DATA, $iv, $tag, $kontext, 16);
        if ($daten === false) {
            throw new FeldKryptoException('Verschlüsselung fehlgeschlagen.');
        }
        return self::PRAEFIX . base64_encode($iv . $tag . $daten);
    }

    public static function entschluesseln(?string $wert, string $kontext): ?string {
        if ($wert === null || $wert === '') {
            return null;
        }
        if (!self::istVerschluesselt($wert)) {
            if (self::KLARTEXT_LESBAR) {
                return $wert;
            }
            throw new FeldKryptoException('Unverschlüsselter Wert in ' . $kontext . '.');
        }
        $roh      = base64_decode(substr($wert, strlen(self::PRAEFIX)), true);
        $klartext = $roh === false || strlen($roh) <= 28 ? false : openssl_decrypt(
            substr($roh, 28), 'aes-256-gcm', self::schluessel(), OPENSSL_RAW_DATA,
            substr($roh, 0, 12), substr($roh, 12, 16), $kontext
        );
        if ($klartext === false) {
            throw new FeldKryptoException('Wert in ' . $kontext . ' nicht lesbar (falscher Schlüssel oder verändert).');
        }
        return $klartext;
    }

    // Kurzkennung des Schlüssels, um zwei Installationen zu vergleichen.
    // Lässt keinen Rückschluss auf den Schlüssel zu.
    public static function schluesselKennung(): string {
        return substr(hash_hmac('sha256', 'feldkrypto-kennung', self::schluessel()), 0, 8);
    }

    private static function schluessel(): string {
        $text = self::$testSchluessel ?? (defined('FELD_SCHLUESSEL') ? (string)FELD_SCHLUESSEL : '');
        $roh  = base64_decode($text, true);
        if ($roh === false || strlen($roh) !== 32) {
            throw new FeldKryptoException('FELD_SCHLUESSEL fehlt oder ist ungültig.');
        }
        return $roh;
    }
}
