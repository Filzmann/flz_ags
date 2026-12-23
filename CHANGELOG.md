# Changelog

Alle wesentlichen Änderungen an `flz_ags` werden in dieser Datei dokumentiert.
Ein Datum wird erst bei einer tatsächlichen Veröffentlichung ergänzt.

## Unreleased

- Migration (DB 2.5.0): `flzags_migrate_legacy_prefix()` benennt einmalig/idempotent alle Optionen, Cron-Hooks, Tabellen sowie Rollen/Capabilities `flz_ags_*` -> `flzags_*` um (Flag `flzags_legacy_prefix_migrated`).

- Präfix-Rename (wordpress.org-Regel, Präfix >= 4 Zeichen): `flz_ags_*` -> `flzags_*`, `FlzAgs*` -> `Flzags*`, `FLZ_AGS_*` -> `FLZAGS_*`, `flz_ag_*` -> `flzags_*` inkl. Tabellennamen und Dateiendungen.
- Self-contained: vendored Kopien von `flz_db_objects` und `flz_ui_components`
  unter `lib/` (Loader mit Sentinel-Guards), `Requires Plugins`-Header entfernt;
  das Plugin ist allein lauffähig und ins wordpress.org-Verzeichnis einreichbar.

## 0.7.12 (2026-12-09)

- - Review round 3 (wordpress.org): `esc_sql()`-Markierung der Tabellennamen in Aktivierung/Destrukturierung und Model, Nonce-Hinweise an read-only GET-Stellen per `phpcs:ignore` dokumentiert, `error_log()` auf `wp_trigger_error()` umgestellt, `WordPress.DB.DirectDatabaseQuery`-Hinweise mit Begründung unterdrückt, vendored Libs aktualisiert (`flz_db_objects` 2.1.2, `flz_ui_components` 0.2.1-rc.4). PCP-Scan (alle Kategorien): 0 Errors, 0 Warnings.

## 0.7.11 (2026-12-09)

- Review-Vorbereitung: `load_plugin_textdomain()` entfernt, vendored
  `flz_db_objects` 2.1.1 (wp_trigger_error statt direktem PHP-Logging).

## 0.7.10 (2026-12-09)

- Vendored flz_db_objects aktualisiert: SQL-Bezeichner (Tabellen-, Spalten-,
  Schema-Namen) werden zentral in Backticks gequotet — reservierte
  MySQL-Schlüsselwörter (`start`, `end`) als Spaltennamen brechen die
  Tabellenerzeugung auf MySQL sonst mit einem Aktivierungs-Fatal. Loader
  verankert Asset-URLs an `plugins_url( 'lib/…', WP_PLUGIN_DIR/<slug>/<hauptdatei> )`.

## 0.7.9 (2026-12-09)

- readme.txt: `Tested up to` auf 7.2 angehoben — der automatisierte Upload-Scan
  auf wordpress.org lehnt `Tested up to: 7.1 < 7.2` als ERROR ab
  (`outdated_tested_upto_header`).

## 0.7.8

- AG-Anmeldungen werden per Link bestätigt; vorgemerkte Plätze bleiben bis
  zur Bestätigung reserviert und können optional nach Warnung automatisch
  freigegeben werden.
- Das Backend erlaubt das einzelne oder markierte Bestätigen und Freigeben
  vorgemerkter Anmeldungen.

## 0.7.7

- Der AG-Anmeldehinweis und die ausführliche AG-Beschreibung werden im
  Backend mit dem kompakten WordPress-Editor bearbeitet.

## 0.7.6

- Der hervorgehobene Hinweis im öffentlichen AG-Anmeldeformular ist nun
  vollständig über die Einstellungen bearbeitbar; ein mehrzeiliger
  Standardtext wird bei leerer Einstellung wiederhergestellt.

## 0.7.5

- AG-/Termin- sowie Anmeldungs-CSV werden erst geprüft und danach mit einer
  separaten Bestätigung ohne erneute Dateiauswahl importiert.

## 0.7.4

- AGs und Anmeldungen können wahlweise je Schuljahr oder Schulhalbjahr geführt werden; historische Jahresdaten bleiben erhalten.
- Rolle „AG-Verwaltung“ ergänzt; sie erhält eine rein lesende Gesamtansicht aller Anmeldungen.
- Für Klasse 7 ist ein konfigurierbarer, zeitlich begrenzter Ein-AG-Anmeldezeitraum verfügbar.
- AG- und Anmeldungs-CSV verwenden verständliche Spaltenüberschriften; ältere Exporte bleiben importierbar.
- Die Einstellungsseite ist nach Organisation, Anmeldung, Klassen und Datenschutz kompakt gegliedert.

## 0.7.3 – 2026-09-25

- Raumangaben aus der öffentlichen AG-Übersicht entfernt; die Bestätigungsmail nennt den hinterlegten Raum ausschließlich als Ersttreffpunkt und verweist spätere Änderungen an die AG-Leitung.
- Verbindlichen, hervorgehobenen Halbjahres-Hinweis mit dem nächsten Anmeldetermin ergänzt; optionale Zusatzhinweise bleiben möglich.
- Die Status „aktiv“, „im Frontend sichtbar“ und „Anmeldung geöffnet“ direkt im AG-Formular erklärt.

## 0.7.2 – 2026-09-21

- Im AG-Anmeldepanel wird die Formularüberschrift nicht mehr doppelt
  angezeigt; der zugängliche Panel-Titel bleibt erhalten.

## 0.7.1 – 2026-09-21

- Das geöffnete AG-Anmeldepanel hebt nun seinen eigenen Stacking-Context über
  den Sticky Header, sodass Formular und Overlay zuverlässig darüber liegen.

## 0.7.0 – 2026-09-21

- Rolle „AG-Leiter“ ergänzt. Über einen WordPress-Benutzer je AG zugeordnet,
  sieht sie ausschließlich die zugehörigen Anmeldungen und kann keine Daten
  ändern, importieren oder exportieren.
- Mehrfachanmeldungen sind im Backend je Schuljahr einstellbar. Bei Freigabe
  bleiben doppelte aktive Anmeldungen derselben AG verhindert.
- Raumangaben aus dem öffentlichen Anmeldeformular entfernt, das geöffnete
  Formular über den Sticky Header gehoben und einen konfigurierbaren,
  standardmäßig halbjahresbezogenen Hinweis ergänzt.

## 0.6.2 – 2026-09-09

- Filter in allen Spaltenköpfen sowie auf-/absteigende Sortierung in allen
  fachlich sinnvollen Spalten der Backend-Anmeldungstabelle ergänzt.

## 0.6.1 – 2026-09-08

- Suche, Filter nach Bereich, Klassenstufe, Dozent und Wochentag sowie passende
  Sortieroptionen in öffentlicher AG-Liste und Backend ergänzt. Im Backend
  liegen sie direkt in den Tabellenköpfen; im Frontend in einem einklappbaren
  Filterbereich. Gefilterte Karten werden trotz ihres Flex-Layouts zuverlässig
  ausgeblendet.
- Backend-Aktion „Speichern und schließen“ mit eigenem kombiniertem Icon und
  Rückkehr zur AG-Liste ergänzt.
- Reproduzierbare PR-/Main-CI für PHP 8.1 und 8.5 ergänzt.
- Branchgleicher Checkout beider Shared-Plugins mit sicherem `main`-Fallback
  ergänzt.
- Formale Lizenz- und Abnahmenachweise in den Delivery-Vertrag aufgenommen.
- PHP-/JavaScript-No-Regression-Ratschen bei 16,47 beziehungsweise
  41,46 Prozent remote enforced.
- Reproduzierbaren Ein-Wurzel-ZIP-Bau mit Manifest, SHA-256 und CI-Prüfung
  ergänzt.

## 0.6.0

- Additiven, idempotenten DB-Upgradepfad und einen eindeutigen fachlichen
  Anmeldeschlüssel ergänzt.
- Datenschutzexport, Datenlöschung und datensparsames Mail-Fallback ergänzt.
- AG-/Slot- und Anmeldungs-CSV-Verträge für geschützte Direktimporte und
  -exporte gehärtet.
- Plugin Check: Slow-Query-Hinweise (`meta_value`) in der Legacy-Migration mit
  begründeten `phpcs:ignore` versehen (einmalige Migration auf festem meta_key).
- Plugin Check: 131 PrefixAllGlobals-Warnungen auf Template-Variablen per begruendeter
  file-scoped phpcs:disable entfernt (Templates laufen per extract() im Funktions-Scope).
  Danach 0 Errors, 0 Warnings.
