-- =============================================================
-- Subventionssimulator zurich-sailing.ch
-- MariaDB 10.6 | utf8mb4
-- =============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- -------------------------------------------------------------
-- 0. Benutzer
-- -------------------------------------------------------------
CREATE TABLE benutzer (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  benutzername  VARCHAR(50)  NOT NULL UNIQUE,
  anzeigename   VARCHAR(100) NOT NULL,
  email         VARCHAR(255) NULL,
  passwort_hash VARCHAR(255) NOT NULL,
  aktiv         TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  erstellt_am   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_benutzer_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 0b. Passwort-Reset-Tokens (Self-Service "Passwort vergessen")
--     Nur der SHA-256-Hash des Tokens wird gespeichert, nie der
--     Klartext (gleiches Prinzip wie passwort_hash).
-- -------------------------------------------------------------
CREATE TABLE passwort_reset_tokens (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  benutzer_id   INT UNSIGNED NOT NULL,
  token_hash    CHAR(64) NOT NULL,
  laeuft_ab_am  TIMESTAMP NOT NULL,
  eingeloest_am TIMESTAMP NULL DEFAULT NULL,
  erstellt_am   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_prt_token_hash (token_hash),
  CONSTRAINT fk_prt_benutzer
    FOREIGN KEY (benutzer_id) REFERENCES benutzer(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 0c. Drosselung von Login-Fehlversuchen und Reset-Anfragen
--     (includes/drosselung.php). IP-Adressen und Namen nur als
--     SHA-256-Hash; Einträge älter als ein Tag räumt die App weg.
-- -------------------------------------------------------------
CREATE TABLE drosselung_ereignisse (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  art             VARCHAR(20) NOT NULL,       -- 'login' | 'reset'
  schluessel_hash CHAR(64)    NOT NULL,       -- SHA-256 aus Art und IP/Name
  erstellt_am     TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_de_suche (art, schluessel_hash, erstellt_am),
  KEY idx_de_alter (erstellt_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 1. Stammdaten Subvention
-- -------------------------------------------------------------
CREATE TABLE subventionen (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bezeichnung     VARCHAR(200) NOT NULL,
  beschreibung    TEXT,
  foerderstelle   VARCHAR(150) NOT NULL,         -- z.B. "J+S", "Kanton ZH"
  kategorie       ENUM(
                    'ausbildung',
                    'lager',
                    'wettkampf',
                    'infrastruktur',
                    'jugend',
                    'sonstiges'
                  ) NOT NULL DEFAULT 'sonstiges',
  berechnungstyp  ENUM(
                    'additiv',                   -- Grundbetrag + pro TN + pro Tag (Standard)
                    'js_teilnehmertag',          -- Satz × TN × Tage (J+S Lager)
                    'js_teilnehmerstunde',       -- Satz × TN × Tage × Stunden (J+S Training)
                    'zks_ausbildungseinheit',    -- Satz × TN × Lektionen × Tage (ZKS Ausbildung)
                    'nwf_trainertag',            -- Satz × NWF-Trainer × Tage (NWF)
                    'pauschale',                 -- fixer Jahresbetrag
                    'jahresbeitrag'              -- Kennzahl-basiert (verbandsweit, Phase 3)
                  ) NOT NULL DEFAULT 'additiv',
  voraussetzungen TEXT,
  berechtigte          TEXT,                     -- Wer ist antragsberechtigt / Teilnahmeberechtigt
  einschraenkungen     TEXT,                     -- Einschränkungen / Vorgaben der Förderstelle
  verlangte_unterlagen TEXT,                     -- Verlangte Daten & Unterlagen
  berechnungsgrundlage TEXT,                     -- Beschreibung der Berechnungsgrundlage
  antragsfrist    DATE,                          -- NULL = laufend
  gueltig_von     DATE,
  gueltig_bis     DATE,
  link_extern     VARCHAR(500),
  aktiv           TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  gilt_standard   TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,  -- gilt für alle Events (Klassen/Events ausnehmbar)
  erstellt_von    INT UNSIGNED NULL,
  geaendert_von   INT UNSIGNED NULL,
  erstellt_am     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  geaendert_am    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- Papierkorb: gesetzt = in den Papierkorb verschoben, NULL = aktiv/normal sichtbar.
  -- Erst nach Verweilen im Papierkorb wird ein Eintrag endgültig (hart) gelöscht.
  geloescht_am    TIMESTAMP NULL DEFAULT NULL,
  geloescht_von   INT UNSIGNED NULL,
  CONSTRAINT fk_sv_erstellt_von
    FOREIGN KEY (erstellt_von)  REFERENCES benutzer(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sv_geaendert_von
    FOREIGN KEY (geaendert_von) REFERENCES benutzer(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sv_geloescht_von
    FOREIGN KEY (geloescht_von) REFERENCES benutzer(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 2. Betragsmodell (ein Topf kann mehrere Betragsregeln haben)
--
-- Formel pro Regel:
--   total = grundbetrag
--         + (betrag_pro_teilnehmer * anzahl_teilnehmer)
--         + (betrag_pro_tag        * anzahl_tage)
--
-- Dann: MIN(total, betrag_max_gesamt) falls betrag_max_gesamt > 0
-- -------------------------------------------------------------
CREATE TABLE subvention_betraege (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id         INT UNSIGNED NOT NULL,

  -- Bezeichnung der Regel (z.B. "Grundbeitrag", "Tagessatz Lager")
  bezeichnung           VARCHAR(100) NOT NULL DEFAULT 'Standardbetrag',

  -- Grundbetrag (fix, unabhängig von TN / Tagen)
  grundbetrag           DECIMAL(10,2) NOT NULL DEFAULT 0.00,

  -- Variable Bestandteile
  betrag_pro_teilnehmer DECIMAL(8,2)  NOT NULL DEFAULT 0.00,
  betrag_pro_tag        DECIMAL(8,2)  NOT NULL DEFAULT 0.00,

  -- Obergrenzen (0 = kein Limit)
  max_teilnehmer        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  max_tage              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  betrag_max_gesamt     DECIMAL(10,2) NOT NULL DEFAULT 0.00,

  -- Typspezifische Felder (0 = nicht genutzt / je nach berechnungstyp)
  satz_mit_uebernachtung   DECIMAL(8,2) NOT NULL DEFAULT 0.00,  -- js_teilnehmertag: Satz mit Übernachtung
  satz_ohne_uebernachtung  DECIMAL(8,2) NOT NULL DEFAULT 0.00,  -- js_teilnehmertag: Satz ohne Übernachtung
  betrag_pro_stunde        DECIMAL(8,2) NOT NULL DEFAULT 0.00,  -- js_teilnehmerstunde
  max_stunden_pro_tag      SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- js_teilnehmerstunde (0 = kein Limit)
  betrag_pro_einheit       DECIMAL(10,4) NOT NULL DEFAULT 0.0000, -- zks_ausbildungseinheit
  max_lektionen_pro_tag    SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- zks_ausbildungseinheit (0 = kein Limit)
  betrag_pro_trainertag    DECIMAL(8,2) NOT NULL DEFAULT 0.00,   -- nwf_trainertag: Satz pro NWF-Trainer und Tag

  CONSTRAINT fk_betraege_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 3. Erlaubte Trainerarten pro Subvention
--
-- Eine Subvention kann für mehrere Trainerarten gelten,
-- mit optional unterschiedlichem Zusatzbetrag.
-- -------------------------------------------------------------
CREATE TABLE subvention_trainerarten (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id   INT UNSIGNED NOT NULL,

  trainerart      ENUM(
                    'js_trainer',    -- J+S Trainer (mit J+S-Anerkennung)
                    'nwf_trainer',   -- NWF Trainer (Nachwuchsförderung)
                    'ohne'           -- Trainer ohne spezifische Anerkennung
                  ) NOT NULL,

  -- Optionaler Zusatzbetrag für diese Trainerart (kann 0 sein)
  zusatzbetrag    DECIMAL(8,2) NOT NULL DEFAULT 0.00,

  -- Bemerkung (z.B. "Nur mit gültigem J+S-Ausweis")
  bemerkung       VARCHAR(300),

  UNIQUE KEY uq_subvention_trainerart (subvention_id, trainerart),
  CONSTRAINT fk_trainerarten_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 4. Erlaubte Eventarten pro Subvention
--
-- Eine Subvention gilt für bestimmte Eventarten,
-- mit optionalem Multiplikator auf den Gesamtbetrag.
-- -------------------------------------------------------------
CREATE TABLE subvention_eventarten (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id   INT UNSIGNED NOT NULL,

  eventart        ENUM(
                    'lager',     -- Mehrtägiges Lager
                    'training'   -- Einzeltraining / Trainingsblock
                  ) NOT NULL,

  -- Multiplikator auf den berechneten Betrag (1.00 = keine Änderung)
  multiplikator   DECIMAL(5,3) NOT NULL DEFAULT 1.000,

  -- Bemerkung (z.B. "Nur bei mind. 3 Tagen Lagerdauer")
  bemerkung       VARCHAR(300),

  UNIQUE KEY uq_subvention_eventart (subvention_id, eventart),
  CONSTRAINT fk_eventarten_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 6. Zuordnung Event <-> Subvention
--
-- Legt fest, welche Subventionen für welches Event (Anlass aus dem
-- ClassManagerTool, Tabelle cm_events) zum Tragen kommen.
-- Beide Projekte teilen sich dieselbe Datenbank, daher kann der
-- Fremdschlüssel direkt auf cm_events(id) zeigen. Wird ein Event im
-- ClassManagerTool gelöscht, verschwinden die Zuordnungen automatisch.
-- -------------------------------------------------------------
CREATE TABLE subvention_events (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id      INT UNSIGNED NOT NULL,         -- referenziert cm_events(id)
  subvention_id INT UNSIGNED NOT NULL,
  bemerkung     VARCHAR(300),
  erstellt_von  INT UNSIGNED NULL,
  erstellt_am   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_event_subvention (event_id, subvention_id),
  CONSTRAINT fk_se_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_se_event
    FOREIGN KEY (event_id) REFERENCES cm_events(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_se_erstellt_von
    FOREIGN KEY (erstellt_von) REFERENCES benutzer(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 6b. Standard-Zuteilung: Ausnahmen
--
-- subventionen.gilt_standard = 1: Programm gilt für alle Events, auch neue.
-- Klassen bzw. einzelne Events können davon ausgenommen werden;
-- subvention_events ergänzt umgekehrt einzelne Events ausserhalb des Standards.
-- -------------------------------------------------------------
CREATE TABLE subvention_klassen_ausschluss (
  subvention_id INT UNSIGNED NOT NULL,
  klasse_id     INT UNSIGNED NOT NULL,         -- referenziert cm_klassen(id)
  PRIMARY KEY (subvention_id, klasse_id),
  CONSTRAINT fk_ska_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ska_klasse
    FOREIGN KEY (klasse_id) REFERENCES cm_klassen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subvention_event_ausschluss (
  subvention_id INT UNSIGNED NOT NULL,
  event_id      INT UNSIGNED NOT NULL,         -- referenziert cm_events(id)
  PRIMARY KEY (subvention_id, event_id),
  CONSTRAINT fk_sea_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_sea_event
    FOREIGN KEY (event_id) REFERENCES cm_events(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Eventkategorien (cm_events.kategorie), für die ein Standardprogramm nicht gilt.
CREATE TABLE subvention_kategorie_ausschluss (
  subvention_id INT UNSIGNED NOT NULL,
  kategorie     ENUM('breitensport','rlz','privat') NOT NULL,
  PRIMARY KEY (subvention_id, kategorie),
  CONSTRAINT fk_skat_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 7. Fristen / Termine pro Subvention
--
-- Die realen Subventionen haben oft mehrere Termine (z.B. Anmeldung
-- 30.4., Report 31.10.). Ergänzt das einzelne subventionen.antragsfrist.
-- -------------------------------------------------------------
CREATE TABLE subvention_fristen (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id INT UNSIGNED NOT NULL,
  bezeichnung   VARCHAR(150) NOT NULL,           -- z.B. "Anmeldung", "Rapport"
  datum         DATE NULL,                        -- konkretes Datum (NULL wenn nur Hinweis)
  hinweis       VARCHAR(300),                     -- Freitext, z.B. "jährlich nach Sommerferien"
  CONSTRAINT fk_fristen_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 8. Betragshistorie pro Subvention
--
-- Erfasste Ist-Beträge pro Jahr (z.B. ZKS Ausbildung 2024: 12'949 Fr).
-- Dient als Referenz und als Grundlage für Pauschal-Beiträge (Phase 2/3).
-- -------------------------------------------------------------
CREATE TABLE subvention_betrag_historie (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id INT UNSIGNED NOT NULL,
  jahr          SMALLINT UNSIGNED NOT NULL,
  betrag        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  bemerkung     VARCHAR(300),
  UNIQUE KEY uq_subvention_jahr (subvention_id, jahr),
  CONSTRAINT fk_betraghist_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------
-- 9. Verwendung / Verteilung erhaltener Beiträge
--
-- Hält fest, wohin ein (erhaltener) Subventionsbetrag pro Jahr verteilt
-- wird: auf ein Event (cm_events), eine Kaderklasse (cm_klassen), eine
-- Reserve oder ein frei benanntes Ziel. ziel_event_id/ziel_klasse_id sind
-- nur je nach ziel_typ gesetzt – die Konsistenz wird in PHP erzwungen
-- (cyon lehnt spaltenübergreifende CHECK-Constraints ab).
-- -------------------------------------------------------------
CREATE TABLE subvention_verwendung (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subvention_id  INT UNSIGNED NOT NULL,
  jahr           SMALLINT UNSIGNED NOT NULL,
  ziel_typ       ENUM('event','klasse','reserve','frei') NOT NULL DEFAULT 'frei',
  ziel_event_id  INT UNSIGNED NULL,             -- referenziert cm_events(id)
  ziel_klasse_id INT UNSIGNED NULL,             -- referenziert cm_klassen(id)
  ziel_text      VARCHAR(200),                  -- freies Ziel / Bezeichnung
  betrag         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  bemerkung      VARCHAR(300),
  erstellt_von   INT UNSIGNED NULL,
  erstellt_am    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

  CONSTRAINT fk_verw_subvention
    FOREIGN KEY (subvention_id) REFERENCES subventionen(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_verw_event
    FOREIGN KEY (ziel_event_id) REFERENCES cm_events(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_verw_klasse
    FOREIGN KEY (ziel_klasse_id) REFERENCES cm_klassen(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_verw_erstellt_von
    FOREIGN KEY (erstellt_von) REFERENCES benutzer(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zusatzangaben für den Swiss-Sailing-Rapport
CREATE TABLE swisssailing_athleten (
  schluessel     CHAR(64) NOT NULL PRIMARY KEY,   -- sha256 aus E-Mail, Vorname, Nachname
  geschlecht     ENUM('M','F') NULL,
  lizenz_nr      VARCHAR(30) NULL,                -- Swiss-Sailing-Lizenznummer
  js_nr          VARCHAR(255) NULL,               -- AHV-Nr., verschlüsselt (includes/FeldKrypto.php)
  segelklasse    VARCHAR(50) NULL,                -- überschreibt die Klasse des Events
  hat_sotc       TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,  -- Swiss Olympic Talent Card
  geaendert_von  INT UNSIGNED NULL,
  geaendert_am   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_swsa_benutzer
    FOREIGN KEY (geaendert_von) REFERENCES benutzer(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;
