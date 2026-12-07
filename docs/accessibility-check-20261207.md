# Accessibility-Check — FLZ AGs (2026-12-07)

Automatisierter, lesender Runtime-Nachweis in der lokalen DDEV-Instanz
(`tagore-local`, nur lesende Requests, keine Zustandsänderungen). Kein
Screenreader- und kein Kontrastmesswerkzeug — siehe „Offene manuelle Prüfungen".

## Gemessene Evidenz (öffentliche AG-Seite `/ags/`, page_id 42410)

| Prüfpunkt | Ergebnis |
|---|---|
| HTTP-Status | 200 |
| `html lang` | `de` |
| Formulare | 8 |
| `<label>`-Elemente | 54, davon 45 mit `for`-Attribut |
| Pflichtfelder | 124 mit `required` |
| Gruppierung | 14 `<fieldset>`/`<legend>` (Kurswahl-Kategorien) |
| ARIA-Attribute im Seitenmarkup | `aria-describedby`, `aria-live`, `aria-label`, `aria-labelledby`, `aria-required`, `aria-controls`, `aria-expanded`, `aria-haspopup`, `aria-hidden`, `aria-modal` |
| flz-ui-Komponentenklassen | u. a. `flz-ui-form`, `flz-ui-field` (--text/--email/--select/--checkbox/--search), `flz-ui-label`, `flz-ui-input`, `flz-ui-checkbox`, `flz-ui-radio`, `flz-ui-choice-card`, `flz-ui-card--choice`, `flz-ui-required`, `flz-ui-sr-only`, `flz-ui-button` (--primary/--secondary/--icon-only) |
| flz-ui-CSS (`flz-ui-components.css`, HTTP 200) | 7 Regeln mit `:focus-visible`, 1 Regel `.flz-ui-sr-only` |

## Offene manuelle Prüfungen (noch nicht nachgewiesen)

- Screenreader-Durchlauf (NVDA/VoiceOver) der kompletten AG-Anmeldung inkl. Fehlerfälle
- Kontrastmessung der flz-ui-Farben gegen WCAG 2.1 AA (4,5:1 Text, 3:1 UI)
- Komplette Anmeldung per Tastatur allein (Fokus-Reihenfolge, sichtbarer Fokus)
- Mobile Viewports (ab 320 px) und Zoom 200 %
- `prefers-reduced-motion` und `forced-colors` sind im flz-ui-CSS derzeit
  nicht abgedeckt — Gap für die Roadmap
