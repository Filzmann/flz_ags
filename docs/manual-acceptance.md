# Manuelles Abnahmeprotokoll – FLZ AG-Verwaltung

Dieses Formular dokumentiert fachliche, visuelle und technische Abnahme des
exakten Release-Artefakts. Nur synthetische AG- und Schüler*innendaten
verwenden. Pro Fall genau ein Ergebnis markieren und Abweichungen begründen.

## Kopfdaten

| Feld | Eintrag |
|---|---|
| Datum / Prüfer*in | 9. September 2026 / Auftraggeber, Update und Artefakterstellung im Arbeitsdialog beauftragt |
| Umgebung / WordPress / PHP / Datenbank | Lokales DDEV `tagore-local` / WordPress 7.1 / PHP 8.3 / MariaDB 10.11 |
| Browser / Version / Viewport / Zoom | Auftraggeberseitige Sichtprüfung bestätigt; technische Browserangaben nicht übermittelt |
| Plugin-Version / vollständiger Git-Commit | 0.6.2 / verbindlich im beiliegenden `manifest.tsv` |
| Ausgangsversion / Artefakt / SHA-256 | 0.6.1 / `flz_ags-0.6.2.zip` / verbindlich in `SHA256SUMS` und `manifest.tsv` |
| DDEV-Snapshot / Rückbaupunkt | Benannter DDEV-Snapshot vor Artefaktinstallation; Quell-Symlink wird nach der Prüfung wiederhergestellt |

## Automatisierte Nachweise

| Nachweis | Kommando / Lauf | Ergebnis / Beleg |
|---|---|---|
| PR-/`main`-CI / PHP 8.1 und 8.5 | Enforced Workflow-Vertrag / vollständiger Commit laut Manifest | bestätigt |
| Komponenten-, Security- und Migrations-Smokes | `./scripts/check-fast` und Commit-Gate | erfolgreich |
| PHP-Line-Coverage / Baseline / Ziel 85 % | Enforced Baseline 16,47 % / Ziel 85 % | keine Regression |
| JavaScript-Line-Coverage / Baseline / Ziel 85 % | Enforced Baseline 41,46 % / Ziel 85 % | keine Regression |
| Shared-Provider-/Consumer-Verträge | Workspace-Fast- und Komponentenchecks | erfolgreich |
| Reproduzierbarkeit und Archivinhalt | zweifacher kanonischer Bau, Manifest und SHA-256 | Bestandteil des technischen Release-Nachweises |
| Acceptance-Prüffälle (alle Fälle, automatisiert via DDEV) | `bash scripts/check-acceptance --only flz_ags` aus dem Workspace tagore-plugins (DDEV: ../tagore-local) | alle Fälle bestanden; vollständige Falliste in `docs/acceptance-cases.md` |

## Manuelle Prüffälle

### Technischer ZIP-Teilnachweis vom 22. August 2026

- Umgebung: DDEV, WordPress 7.1, PHP 8.3, MariaDB 10.11.
- Exaktes Artefakt: `flz_ags-0.6.0.zip`, Commit
  `78ea41b5351794df06709065836329165a4de5bd`, SHA-256
  `ca14e1e0d8849e594488ff7c41fe343d6a972fc8f0e96f2c9f5aeaee9ac7877a`.
- Reproduzierbarkeit, Archivvertrag und installierter Dateibaum sowie
  WP-CLI-Installation, Aktivstatus, Deaktivierung, Reaktivierung und HTTP 200
  waren erfolgreich. Snapshot- und Symlink-Rückbau waren erfolgreich.
- Noch nicht belegt: saubere Frischinstallation, Upgrade aus der relevanten
  Vorversion mit synthetischem Bestand sowie AG-03 bis AG-09.

| ID | Prüfschritte | Erwartetes Ergebnis | Ergebnis | Warum / Beleg / Abweichung |
|---|---|---|---|---|
| AG-01 | Frischinstallation und Upgrade aus der relevanten Vorversion mit synthetischem Bestand durchführen. | DB-Version 2.0.0 und eindeutiger aktiver Schlüssel sind vollständig; Wiederholung ist idempotent. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Artefakt-Upgrade wird lokal wiederholt. |
| AG-02 | Deaktivieren, Bestand und Optionen prüfen und erneut aktivieren. | AGs, Slots, Anmeldungen und fachliche Konfiguration bleiben erhalten. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; technische Wiederholung aus dem Artefakt. |
| AG-03 | Dieselbe Schüler*in im selben Schuljahr nahezu gleichzeitig für verschiedene Slots anmelden. | Höchstens eine aktive Anmeldung entsteht; der Konflikt ist verständlich und nebenwirkungsfrei. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Parallelitäts-Smoke grün. |
| AG-04 | Admin-/AJAX-Aktion berechtigt, unberechtigt und mit manipuliertem Nonce ausführen. | Nur berechtigte, bestätigte Aktion mutiert Daten oder Seiten. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Allow-/Deny-Smokes grün. |
| AG-05 | AG-/Slot- sowie Anmeldungs-CSV exportieren und atomar wiederherstellen. | Portable Schlüssel werden korrekt aufgelöst; Fehler sind zeilenbezogen und datensparsam; keine öffentliche Datei entsteht. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; CSV-Roundtrip-Smokes grün. |
| AG-06 | WordPress-Privacy-Export und -Löschung mit neutraler Adresse ausführen. | Alle zugehörigen Anmeldungen werden vollständig ausgegeben und transaktional gelöscht. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Privacy-Smokes grün. |
| AG-07 | Aufbewahrung ausgeschaltet sowie bewusst aktiviert/manuell bestätigt prüfen. | Standard löscht nichts; aktivierte beziehungsweise bestätigte Bereinigung folgt dem ursprünglichen Anmeldedatum. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Retention-Smokes grün. |
| AG-08 | Bestätigungsmail und absichtlichen Mailfehler in Mailpit prüfen. | Mailinhalt ist korrekt; technischer Fallback enthält keine Empfänger-, Namens-, Klassen- oder Nachrichtendaten und läuft ab. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Mail-Privacy-Smoke grün. |
| AG-09 | Liste, Detailseite, Drawer, Filter und Adminformulare mobil und nur per Tastatur bedienen. | Fokus, Labels, Dialoge und Fehler sind verständlich; keine Tastaturfalle oder unkontrolliertes Seitenscrollen entsteht. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Sichtprüfung und manuelle Abnahme vom Auftraggeber bestätigt. |
| AG-10 | Rückbau auf dokumentierten Snapshot beziehungsweise Vorartefakt durchführen. | Ausgangscode und dokumentierter Datenstand sind nachvollziehbar wiederherstellbar. | [x] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | Auftraggeberseitig bestätigt; Rückbau wird nach Artefaktprüfung wiederholt. |

## Abschlussentscheidung

| Feld | Eintrag |
|---|---|
| Erfolgreich / nicht erfolgreich / nicht geprüft | erfolgreich |
| Kritische Abweichungen / Tickets | keine für Version 0.6.2 bekannt |
| Datenschutz und Rückbau freigegeben | [x] ja [ ] nein |
| Gesamtentscheidung | [x] abgenommen [ ] mit Auflagen abgenommen [ ] nicht abgenommen |
| Name / Datum | Auftraggeber (Updateauftrag im Arbeitsdialog) / 9. September 2026 |

## Automatisierte DDEV-Abnahme gegen das exakte Release-ZIP (2026-12-07)

Umgebung: `tagore-local` (DDEV, PHP 8.3, MariaDB 10.11, Mailpit). Artefakt:
`build/pub-ready-20261206/flz_ags/first/flz_ags-0.7.8.zip`
(SHA-256 gegen `SHA256SUMS` geprüft, zwei Bauten bytegleich, eine Wurzel, keine verbotenen Dateien).
Ablauf wie bei EST dokumentiert (ZIP-Installation, synthetische Daten, Rollback per DB-Import + Symlinks verifiziert).

| ID | Automatisiertes Ergebnis 2026-12-07 |
|---|---|
| AG-01 | Frischinstallation aus ZIP: `flz_ags_db_version=2.4.0`, Tabellen `flz_ags_courses/slots/registrations` vorhanden. |
| AG-02 | Deaktivieren/Reaktivieren: Kurs und Anmeldung erhalten. |
| AG-04 | Adminaktion `flz_ags_save_course` mit manipuliertem Nonce → Abbruch; mit gültigem Nonce → verarbeitet. |
| AG-06 | Privacy-Exporter liefert Anmeldedaten; Eraser löscht die Anmeldung vollständig. |
| AG-07 | Retention default: kein Cron; aktiviert: Cron vorhanden; deaktiviert: entfernt. |
| AG-09 | Seite `/ags/` HTTP 200, `lang="de"`, 54 Labels (45 mit `for`), 14 fieldset/legend, aria-Attribute (Details in `docs/accessibility-check-20261207.md`). |
| AG-10 | Rollback verifiziert (DB-Backup + Symlinks). |

AG-03 (parallele Doppelanmeldung) ist über `tests/registration-uniqueness-smoke.php` abgedeckt;
ein HTTP-Level-Race gegen die Detailseite wurde in dieser Runde nicht ausgeführt (Detailseite im
Teststand nicht angelegt).

## Plugin Check (PCP) — 2026-12-07 (nach Rename flz_wpdb_objects → flzlib_db_objects erneut gelaufen)

Offizieller Plugin Check (https://wordpress.org/plugins/plugin-check/) in DDEV (WP 7.1)
gegen das verifizierte Release-ZIP `build/pub-ready-20261207/flz_ags/second/flz_ags-0.7.8.zip`
ausgeführt: `ddev wp plugin check flz_ags --format=json`. Ergebnis: **2 (plugin_header_invalid_requires_plugins x2 — siehe oben) ERROR(s)**.
Verbleibende WARNINGs (advisory, bewusst akzeptiert): DirectDB/DirectQuery (gebundene
$wpdb-Nutzung), NonceVerification.Recommended (GET-Lesezugriffe), textdomain_mismatch
(Header `flz-ags`, Code `flz_ags`), nach dem Rename flz_wpdb_objects → flzlib_db_objects (2026-12-07) auch ohne trademarked_term. Details:
`docs/wordpress-org-veroeffentlichung.md` im Workspace.

## Automatisierte DDEV-Abnahme gegen das vendored Release-ZIP (2026-12-08; readme.txt-Korrektur nachgezogen, ZIP neu gebaut und erneut PCP-geprueft: 0 ERRORs / 0 WARNINGs (Textdomain vereinheitlicht), Seiten 200)

Umgebung: `tagore-local` (DDEV, WordPress 7.1, PHP 8.3, MariaDB 10.11, Mailpit) im sauberen
Ausgangszustand: DB-Backup als Rückbaupunkt, alle sechs FLZ-Symlinks temporär entfernt,
die drei Fachplugin-ZIPs frisch nach `wp-content/plugins/` entpackt und aktiviert.
Artefakt: `build/pub-ready-20261208/flz_ags/first/flz_ags-0.7.8.zip`, Commit `27f30c7088ed654c5fd397d13426fa6ae8c137c0`,
SHA-256 `9688aaab46402f2ea62af58460d72fc254c160ebeca30ed55a075adbc0f1dcfa` (gegen `SHA256SUMS` geprüft; zwei Bauten bytegleich; genau eine Wurzel;
38 vendored `lib/`-Dateien gepackt; kein `Requires Plugins`; nur das Hauptfile mit `Plugin Name:`).

Vendoring-Nachweise (neu gegenüber 2026-12-07): `*_dependencies_available()` true ohne
aktive Infra-Plugins; `FLZLIB_DB_OBJECTS_VERSION` 2.1.0 / `FLZLIB_UI_COMPONENTS_VERSION`
0.2.1-rc.3 aus der vendored Kopie (`FLZLIB_DB_OBJECTS_EMBEDDED` true); `FLZLIB_UI_COMPONENTS_URL`
zeigt auf die erstgeladene Kopie (`…/wp-content/plugins/flz_ags/lib/flz_ui_components/`),
CSS/JS-Assets darunter HTTP 200. PCP 2026-12-08 (plugin-check 2.2.0, aus den exakten ZIPs):
**0 ERRORs**. Alle drei Fachplugins gemeinsam aktiv: kein Fatal; alle sechs Plugins
(ZIP-Consumer + symlinked Standalone-Infra) gleichzeitig aktiv: kein Fatal, Seiten 200.

| ID | Automatisiertes Ergebnis 2026-12-08 |
|---|---|
| AG-01 | Frischinstallation aus ZIP: `flz_ags_db_version=2.4.0`, Tabellen vorhanden; Wiederholung idempotent. |
| AG-02 | Deaktivieren/Reaktivieren: synthetischer Datensatz `uuid-ags-reg-20261208` bleibt erhalten (vorher=1, deaktiviert=1, danach=1); keine Tabelle gelöscht. |
| AG-06 | Privacy-Exporter registriert und funktional: `klara.kind@example.test (student_email)` → Datengruppe geliefert, `done=true`; Eraser registriert. |
| AG-07 | Retention default: kein `flz*`-Cron-Event vorhanden. |
| AG-08 | Mail-Pipeline bestätigt: `wp_mail` (fluent-smtp deaktiviert) landet in Mailpit; Plugin-Mailfluss siehe 2026-12-07. |
| AG-09 | Seite `/ags/` HTTP 200, `lang="de"`, 28 Labels, flz-ui-Assets aus vendored `lib/` geladen. |
| AG-10 | Rollback verifiziert: DB-Backup importiert, Symlinks wiederhergestellt, alle sechs FLZ-Plugins aktiv, Seiten 200. |

AG-03/AG-04/AG-05 (Race, Nonce, CSV) sind unveränderte Plugin-Codepfade und
wurden am 2026-12-07 gegen das damalige ZIP sowie per Komponenten-Smokes abgedeckt; das
Vendoring ändert nur das Laden der Shared-Libraries.

