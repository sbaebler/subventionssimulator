<?php
// Kopiere diese Datei zu config.php und trage deine cyon-Daten ein.
// config.php ist in .gitignore und wird NICHT ins Repo committet.

define('DB_HOST', 'localhost');
define('DB_NAME', 'dein_datenbankname');   // z.B. sailing_subv
define('DB_USER', 'dein_datenbankuser');
define('DB_PASS', 'dein_passwort');
define('DB_CHARSET', 'utf8mb4');

// Schlüssel für Bankdaten und AHV-Nummern (includes/FeldKrypto.php): base64 von
// 32 Zufallsbytes, z.B. aus  openssl rand -base64 32. Class Manager Tool und
// Subventionssimulator brauchen DENSELBEN Schlüssel. Geht er verloren, sind die
// Daten verloren – im Passwortmanager ablegen. Lokal einen eigenen Testschlüssel
// verwenden, nie den produktiven. Deploy: GitHub-Secret FELD_SCHLUESSEL.
define('FELD_SCHLUESSEL', '');

define('APP_NAME', 'Subventionssimulator');
define('APP_BASE_URL', 'https://subventionssimulator.zurich-sailing.ch');
define('APP_ENV', 'production'); // 'development' | 'production'

// Absenderadresse für System-E-Mails (Passwort-Reset etc.)
define('MAIL_FROM_ADDRESS', 'noreply@deine-domain.ch');
define('MAIL_FROM_NAME', APP_NAME);

// Benutzer werden in der DB-Tabelle 'benutzer' verwaltet (nicht mehr in config.php).
// Ersten Benutzer anlegen via sql/migration_benutzer.sql.
