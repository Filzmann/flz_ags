=== FLZ AG-Verwaltung ===
Contributors: filzmann
Tags: clubs, activities, registration, school, ag
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.7.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Verwaltung und Anmeldung für Arbeitsgemeinschaften und außerschulische Angebote: wöchentliche Slots, Kapazität, CSV-Import/-Export und Bestätigungs-E-Mails.

== Beschreibung ==

FLZ AG-Verwaltung verwaltet Arbeitsgemeinschaften und deren Anmeldungen — ohne schul-spezifische Logik, wiederverwendbar für Vereine, Verbände und die außerschulische Bildung.

Funktionen:

* Kursliste und Detailseiten mit wöchentlichen Slots, Bildern, Kapazität
* Öffentliche Anmeldung (Shortcodes `flz_ag_liste` / `flz_ag_anmeldung`), kein Login
* Transaktionssichere Eindeutigkeit (eine aktive Anmeldung pro Schüler*in und Schuljahr)
* Bestätigungs-E-Mails, Admin-Backoffice mit Inline-Bearbeitung und Massenaktionen
* CSV-Export/-Import mit portablen UUIDs und SHA-256-Staging
* WordPress-Privacy-Exporter/Eraser; optionale Aufbewahrungs-Bereinigung
* Datensparsam: Name, Klasse, E-Mail von Schüler*in/Eltern

Abhängigkeiten: keine — das Plugin ist self-contained. Die verwendeten Shared-Libraries (`flz_db_objects`, `flz_ui_components`) sind als vendored Kopien unter `lib/` gebündelt und laden automatisch; kein weiteres Plugin muss installiert oder aktiv sein.

== Installation ==

1. FLZ AG-Verwaltung installieren und aktivieren.
2. Schuljahr und Klassen im Admin konfigurieren; Seiten mit den Shortcodes anlegen.

== Screenshots ==

1. 1. AG-Übersicht im Backoffice (screenshot-1.png)
2. 2. Anmeldungen im Backoffice (screenshot-2.png)
3. 3. Einstellungen (screenshot-3.png)
4. 4. Öffentliche AG-Liste (screenshot-4.png)
5. 5. Anmeldung Schritt 1: öffentliche AG-Liste (screenshot-5.png)
6. 6. Anmeldung Schritt 2: Anmeldeformular (screenshot-6.png)
7. 7. Anmeldung Schritt 3: Bestätigung (screenshot-7.png)

== Changelog ==

= 0.7.12 =
* Review-Runde 3 (wordpress.org): `esc_sql()` auf Tabellennamen, `wp_trigger_error()` statt `error_log()`, Nonce-Hinweise dokumentiert, DirectDatabaseQuery-Hinweise mit Begründung unterdrückt; vendored Libs aktualisiert. PCP-Scan (alle Kategorien): 0 Fehler, 0 Warnungen.

= 0.7.11 =
* Review-Vorbereitung: `load_plugin_textdomain()` entfernt, vendored `flz_db_objects` 2.1.1 (`wp_trigger_error()`).

= 0.7.10 =
* Review-Fixes über vendored flz_db_objects: SQL-Identifier werden zentral backtick-quotiert (reservierte MySQL-Schlüsselwörter wie `start`/`end` als Spaltennamen brechen die Tabellenerstellung auf MySQL nicht mehr); vendored Loader verankert Asset-URLs über `plugins_url(..., Hauptdatei des Plugins)`.

= 0.7.9 =
* `Tested up to` auf 7.2 angehoben — der wordpress.org-Upload-Scan lehnt `Tested up to: 7.1 < 7.2` ab (`outdated_tested_upto_header`).

= 0.7.8 =
* Stabiles Release: Kurse, Slots, Anmeldungen, CSV, Datenschutz, Aufbewahrung
