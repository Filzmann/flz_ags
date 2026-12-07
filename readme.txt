=== FLZ AG-Verwaltung ===
Contributors: filzmann
Tags: clubs, activities, registration, school, ag, arbeitsgemeinschaft, signup
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: flz_wpdb_objects, flz_ui_components
Stable tag: 0.7.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Management and registration for clubs / extracurricular activities: weekly slots, capacity, class logic, CSV import/export, confirmation mails — organization-neutral.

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

Dependencies: `flz_wpdb_objects` and `flz_ui_components` must be installed and active (available in the directory or as a bundle download).

== Installation ==

1. Install and activate `flz_wpdb_objects` and `flz_ui_components`.
2. Install and activate FLZ AG-Verwaltung.
3. Configure school year and classes in the admin; create pages with the shortcodes.

== Changelog ==

= 0.7.8 =
* Stable release: courses, slots, registrations, CSV, privacy, retention
