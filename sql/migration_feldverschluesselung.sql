-- Spalte für verschlüsselte AHV-Nummern verbreitern (includes/FeldKrypto.php).
-- VOR den Deploys beider Apps einspielen; der bisherige Code läuft damit
-- unverändert weiter. Zugehörig: gleichnamige Datei im Class Manager Tool.
ALTER TABLE swisssailing_athleten
  MODIFY js_nr VARCHAR(255) NULL;
