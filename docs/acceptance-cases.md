# Automatisierte Prüffälle – flz_ags

Generiert aus `tests/acceptance/cases.php` (alleinige Quelle der Wahrheit).
Nicht manuell editieren; regenerieren mit `php scripts/acceptance/generate-docs.php`
aus dem Workspace `tagore-plugins`.

Automatisierte Ausführung in der lokalen DDEV-Instanz `tagore-local`:

```bash
cd ../tagore-local && bash ../tagore-plugins/scripts/check-acceptance --only flz_ags
```

Alle Fälle verwenden ausschließlich synthetische Daten und räumen ihre
Artefakte nach dem Lauf wieder auf.


## Lebenszyklus

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-01 | Plugin aktivieren, danach erneut aktivieren; DB-Version und Tabellen prüfen. | Beide Aktivierungen laufen fehlerfrei; Option flzags_db_version ist gesetzt und die Modell-Tabellen existieren. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-02 | AG mit Slot anlegen, Plugin deaktivieren und wieder aktivieren, Bestand prüfen. | AG, Slot und Optionen bleiben nach Deaktivierung und Reaktivierung vollständig erhalten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-03 | AG und Plugin-Option setzen, Plugin deaktivieren, Bestand und Option prüfen, wieder aktivieren. | Weder AG-Daten noch Optionen werden durch die Deaktivierung entfernt; ein destruktiver Uninstall-Pfad existiert nicht im Plugin. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Admin-Seiten

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-04 | Jede registrierte Admin-Seite als Administrator aufrufen und Ausgabe prüfen. | Die Seiten AGs, Anmeldungen, Demo-Setup und Einstellungen liefern nicht-leere Ausgaben ohne Exception. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-05 | Admin-Seite als Subscriber aufrufen. | Der Aufruf wird mit wp_die (keine Berechtigung) abgewiesen; es wird nichts gerendert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Admin-Aktionen

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-06 | admin_post flzags_save_course als Admin mit gültigem Nonce und Titel absenden. | Die AG wird angelegt und der Handler leitet per Redirect zurück (AccRedirect). | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-07 | admin_post flzags_save_course ohne Nonce absenden. | check_admin_referer bricht mit wp_die ab; es wird keine AG angelegt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-08 | admin_post flzags_save_course als Subscriber mit eigenem gültigem Nonce absenden. | Die Capability-Prüfung weist den Aufruf per wp_die zurück; keine Datenänderung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-09 | admin_post flzags_save_settings mit gültigem Nonce (allow) und ohne Nonce (deny) absenden. | Allow: Redirect nach erfolgreichem Speichern. Deny: wp_die, Optionen unverändert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Frontend

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-10 | AG mit Slot anlegen und Shortcode rendern. | Die Ausgabe enthält den AG-Titel und den Slot; keine Fehlerbox. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-11 | Shortcode für ein Schuljahr ohne AGs rendern. | Die Liste rendert kontrolliert ohne AG-Karten und ohne Fatal; keine Fehlerbox. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-12 | Shortcode ohne course_id und ohne Detailseite aufrufen. | Die Ausgabe enthält den Hinweis, die Anmeldung über die AG-Detailseite aufzurufen. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Öffentliche Anmeldung

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-13 | Anmeldeformular mit gültigem Nonce, Einwilligung und gültigen Daten absenden. | Die Anmeldung wird vorgemerkt (Status active, unbestätigt) und eine Erfolgsmeldung ausgegeben. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-14 | Anmeldeformular mit falschem Nonce absenden. | Sicherheitsmeldung wird ausgegeben; es entsteht keine Anmeldung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-15 | Formular ohne consent_privacy und mit ungültiger E-Mail absenden. | Beide Validierungsmeldungen werden ausgegeben; keine Anmeldung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-16 | Zwei gültige Anmeldungen derselben Schülerin im selben Schuljahr absenden. | Die zweite Anmeldung wird mit Duplikat-Hinweis abgelehnt; nur eine aktive Anmeldung existiert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-17 | Slot mit max_participants=1 anlegen, erste Anmeldung speichern, zweite senden. | Die zweite Anmeldung erhält die Ausgebucht-Meldung; nur eine Anmeldung zählt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| AGS-18 | AG mit allowed_grades ohne Klasse 5 anlegen und Anmeldung aus Klasse 5 senden. | Meldung „Jahrgang nicht freigegeben“; keine Anmeldung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## CSV

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-19 | admin_post flzags_export_courses_csv mit gültigem Nonce (allow) und ohne Nonce (deny) aufrufen. | Allow: CSV-Ausgabe mit Kopfzeile. Deny: wp_die, keine Ausgabe. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Datenschutz

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-20 | Anmeldung mit synthetischer E-Mail anlegen; Exporter und Eraser ausführen. | Der Exporter liefert die Anmeldung; der Eraser löscht sie vollständig und meldet done. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Cron/Aufbewahrung

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-21 | Anmeldung mit created_at vor dem Cutoff anlegen; Löschlauf zweimal ausführen. | Die alte Anmeldung wird beim ersten Lauf gelöscht; der zweite Lauf löscht nichts mehr (idempotent). | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## REST

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| AGS-22 | Route registrieren, Callback mit gültigem und ungültigem school_year-Antrag aufrufen. | Gültiger Antrag liefert JSON mit AGs; ungültiger school_year wird per validate_callback abgelehnt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
