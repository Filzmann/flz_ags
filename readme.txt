=== FLZ AG-Verwaltung ===
Contributors: filzmann
Tags: clubs, activities, registration, school, ag
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.7.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Management and registration for clubs and extracurricular activities: weekly slots, capacity, CSV import/export and confirmation mails.

== Description ==

FLZ AG-Verwaltung manages clubs and their registrations — without school-specific logic, reusable for clubs, associations and community education.

Features:

* Course list and detail pages with weekly slots, images, capacity
* Public registration (shortcodes `flz_ag_liste` / `flz_ag_anmeldung`), no login
* Transaction-safe uniqueness (one active registration per student per year)
* Confirmation mails, admin back office with inline editing and bulk actions
* CSV export/import with portable UUIDs and SHA-256 staging
* WordPress privacy exporter/eraser; opt-in retention cleanup
* Data-minimal: name, class, email of the student/parent

Dependencies: none — the plugin is self-contained. The shared libraries it uses (`flz_db_objects`, `flz_ui_components`) are bundled as vendored copies under `lib/` and load automatically; no other plugin needs to be installed or active.

== Installation ==

1. Install and activate FLZ AG-Verwaltung.
2. Configure school year and classes in the admin; create pages with the shortcodes.

== Screenshots ==

1. Course overview in the back office (screenshot-1.png)
2. Registrations in the back office (screenshot-2.png)
3. Settings (screenshot-3.png)
4. Public course list (screenshot-4.png)
5. Registration step 1: public course list (screenshot-5.png)
6. Registration step 2: registration form (screenshot-6.png)
7. Registration step 3: confirmation (screenshot-7.png)

== Changelog ==

= 0.7.12 =
* * Review round 3 (wordpress.org): `esc_sql()` on table names, `wp_trigger_error()` instead of `error_log()`, nonce hints documented, DirectDatabaseQuery hints suppressed with justification; vendored libs updated. PCP scan (all categories): 0 errors, 0 warnings.

= 0.7.11 =
* Review preparation: `load_plugin_textdomain()` removed, vendored `flz_db_objects` 2.1.1 (`wp_trigger_error()`).

= 0.7.10 =
* Review fixes via vendored flz_db_objects: SQL identifiers are backtick-quoted centrally (reserved MySQL keywords like `start`/`end` as column names no longer break table creation on MySQL); vendored loader anchors asset URLs via `plugins_url(..., main plugin file)`.

= 0.7.9 =
* `Tested up to` raised to 7.2 — the wordpress.org upload scan rejects `Tested up to: 7.1 < 7.2` (`outdated_tested_upto_header`).

= 0.7.8 =
* Stable release: courses, slots, registrations, CSV, privacy, retention
