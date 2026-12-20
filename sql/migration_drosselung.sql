-- =============================================================
-- Migration: Drosselung von Login-Fehlversuchen und Reset-Anfragen
-- MariaDB 10.6 | utf8mb4
-- Ausführen via phpMyAdmin oder CLI:
--   mysql -u user -p datenbankname < migration_drosselung.sql
--
-- Speichert Login-Fehlversuche und «Passwort vergessen»-Anfragen,
-- damit includes/drosselung.php nach zu vielen Ereignissen sperrt.
-- IP-Adressen und Namen nur als SHA-256-Hash. Einträge älter als
-- ein Tag räumt die App selbst weg.
-- Ohne diese Tabelle läuft die App weiter, drosselt aber nicht.
-- =============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS drosselung_ereignisse (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  art             VARCHAR(20) NOT NULL,       -- 'login' | 'reset'
  schluessel_hash CHAR(64)    NOT NULL,       -- SHA-256 aus Art und IP/Name
  erstellt_am     TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_de_suche (art, schluessel_hash, erstellt_am),
  KEY idx_de_alter (erstellt_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
