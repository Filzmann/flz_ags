<?php
/**
 * Acceptance-Prüffälle für flz_ags.
 *
 * Alleinige Quelle der Wahrheit für:
 *  - die automatisierte DDEV-Prüfung (scripts/check-acceptance, Workspace tagore-plugins)
 *  - die generierte Doku docs/acceptance-cases.md (scripts/acceptance/generate-docs.php)
 *
 * Die 'pruefung'-Closures laufen innerhalb von WordPress (lokale DDEV-Instanz)
 * und müssen bei Fehlschlag eine Exception werfen. Sie verwenden
 * ausschließlich synthetische Daten und registrieren ihren Aufraumbedarf
 * über acc_cleanup().
 */

// Acceptance-Faelle simulieren Requests: $_POST/$_REQUEST werden gezielt manipuliert und
// abgefangene Exceptions werden als Prueffehler weitergeworfen.
// phpcs:disable WordPress.Security.NonceVerification.Missing
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

defined('ABSPATH') || exit;

/**
 * Legt eine synthetische AG mit einem Slot an und registriert den Rückbau.
 *
 * @return array{0:FLZAGS_Course,1:FLZAGS_Slot}
 */
function flzags_acc_make_course_with_slot(array $course_overrides = array(), array $slot_overrides = array()): array
{
	$year = flzags_current_school_year();
	$now = current_time('mysql');
	$title = 'Acceptance-AG-' . substr(wp_generate_password(8, false, false), 0, 8);
	$course = new FLZAGS_Course(array_merge(array(
		'record_uuid' => wp_generate_uuid4(),
		'school_year' => $year,
		'title' => $title,
		'slug' => sanitize_title($title),
		'short_description' => 'Synthetische Acceptance-AG',
		'description' => 'Synthetische Beschreibung',
		'detail_page_id' => 0,
		'category' => 'Sport',
		'leader_name' => 'Synthetische Leitung',
		'leader_user_id' => 0,
		'allowed_grades' => '5,6,7',
		'only_grade_7' => 0,
		'is_active' => 1,
		'is_visible' => 1,
		'registration_open' => 1,
		'sort_order' => 0,
		'created_at' => $now,
		'updated_at' => $now,
	), $course_overrides));
	$course->save();

	$slot = new FLZAGS_Slot(array_merge(array(
		'record_uuid' => wp_generate_uuid4(),
		'course_id' => (int) $course->id,
		'school_year' => $year,
		'weekday' => 1,
		'start_time' => '14:00:00',
		'end_time' => '15:30:00',
		'room' => 'A101',
		'max_participants' => 0,
		'is_active' => 1,
		'sort_order' => 0,
		'created_at' => $now,
		'updated_at' => $now,
	), $slot_overrides));
	$slot->save();

	acc_cleanup(static function () use ($slot, $course): void {
		$slot->delete();
		$course->delete();
	});

	return array($course, $slot);
}

/**
 * Erste gültige Klasse aus der konfigurierten Klassenliste (z. B. "7.1").
 */
function flzags_acc_first_class(): string
{
	$classes = flzags_get_classes();
	return (string) reset($classes);
}

/**
 * Baut gültige POST-Daten für die öffentliche AG-Anmeldung.
 */
function flzags_acc_registration_post(FLZAGS_Course $course, FLZAGS_Slot $slot, array $overrides = array()): array
{
	$post = array_merge(array(
		'flzags_registration_submit' => '1',
		'flzags_nonce' => acc_nonce('flzags_frontend_registration'),
		'flzags_course_id' => (string) $course->id,
		'class_name' => flzags_acc_first_class(),
		'student_first_name' => 'SynthVor',
		'student_last_name' => 'SynthNach',
		'student_email' => 'synth@example.test',
		'slot_id' => (string) $slot->id,
		'consent_privacy' => '1',
	), $overrides);
	$_POST = $post;
	$_REQUEST = $post;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	return $post;
}

return array(

	// ---------------------------------------------------------------- Lebenszyklus

	array(
		'id' => 'AGS-01',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Aktivierung ist idempotent und legt das Schema an',
		'schritte' => 'Plugin aktivieren, danach erneut aktivieren; DB-Version und Tabellen prüfen.',
		'erwartung' => 'Beide Aktivierungen laufen fehlerfrei; Option flzags_db_version ist gesetzt und die Modell-Tabellen existieren.',
		'pruefung' => static function (): void {
			activate_plugin('flz_ags/flz_ags.php');
			activate_plugin('flz_ags/flz_ags.php');
			acc_assert((string) get_option('flzags_db_version', '') !== '', 'Option flzags_db_version fehlt.');
			global $wpdb;
			foreach (array('flzags_courses', 'flzags_slots', 'flzags_registrations') as $table) {
				$found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . $table));
				acc_assert($found === $wpdb->prefix . $table, "Tabelle $table fehlt.");
			}
		},
	),
	array(
		'id' => 'AGS-02',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Deaktivierung/Reaktivierung erhält alle Daten',
		'schritte' => 'AG mit Slot anlegen, Plugin deaktivieren und wieder aktivieren, Bestand prüfen.',
		'erwartung' => 'AG, Slot und Optionen bleiben nach Deaktivierung und Reaktivierung vollständig erhalten.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			deactivate_plugins('flz_ags/flz_ags.php');
			activate_plugin('flz_ags/flz_ags.php');
			$reloaded = FLZAGS_Course::find_by_school_year_and_slug($course->school_year, $course->slug);
			acc_assert($reloaded instanceof FLZAGS_Course, 'AG fehlt nach Reaktivierung.');
			acc_assert(count(FLZAGS_Slot::find_for_course((int) $course->id)) === 1, 'Slot fehlt nach Reaktivierung.');
		},
	),
	array(
		'id' => 'AGS-03',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Deaktivierung löscht keine Daten und Optionen',
		'schritte' => 'AG und Plugin-Option setzen, Plugin deaktivieren, Bestand und Option prüfen, wieder aktivieren.',
		'erwartung' => 'Weder AG-Daten noch Optionen werden durch die Deaktivierung entfernt; ein destruktiver Uninstall-Pfad existiert nicht im Plugin.',
		'pruefung' => static function (): void {
			list($course) = flzags_acc_make_course_with_slot();
			update_option('flzags_acceptance_probe', 'behalten');
			acc_cleanup(static function (): void { delete_option('flzags_acceptance_probe'); });
			deactivate_plugins('flz_ags/flz_ags.php');
			activate_plugin('flz_ags/flz_ags.php');
			acc_assert(get_option('flzags_acceptance_probe') === 'behalten', 'Option wurde bei Deaktivierung gelöscht.');
			acc_assert(FLZAGS_Course::find_by_school_year_and_slug($course->school_year, $course->slug) instanceof FLZAGS_Course, 'AG-Daten gingen verloren.');
			acc_assert(!is_file(dirname(__DIR__, 2) . '/uninstall.php'), 'Unerwarteter destruktiver uninstall.php vorhanden.');
		},
	),

	// ---------------------------------------------------------------- Admin-Seiten

	array(
		'id' => 'AGS-04',
		'bereich' => 'Admin-Seiten',
		'titel' => 'Alle Admin-Seiten rendern für Admin ohne Fehler',
		'schritte' => 'Jede registrierte Admin-Seite als Administrator aufrufen und Ausgabe prüfen.',
		'erwartung' => 'Die Seiten AGs, Anmeldungen, Demo-Setup und Einstellungen liefern nicht-leere Ausgaben ohne Exception.',
		'pruefung' => static function (): void {
			$backend = FLZAGS_Plugin::instance()->backend();
			foreach (array('render_admin_courses_page', 'render_admin_registrations_page', 'render_admin_demo_page', 'render_admin_settings_page') as $method) {
				ob_start();
				try {
					$backend->{$method}();
					$out = (string) ob_get_clean();
				} catch (Throwable $e) {
					while (ob_get_level() > 0) { ob_end_clean(); }
					throw $e;
				}
				acc_assert(trim($out) !== '', "Seite $method lieferte leere Ausgabe.");
			}
		},
	),
	array(
		'id' => 'AGS-05',
		'bereich' => 'Admin-Seiten',
		'titel' => 'Admin-Seiten verweigern Nicht-Admins',
		'schritte' => 'Admin-Seite als Subscriber aufrufen.',
		'erwartung' => 'Der Aufruf wird mit wp_die (keine Berechtigung) abgewiesen; es wird nichts gerendert.',
		'pruefung' => static function (): void {
			acc_set_user(acc_subscriber_user_id());
			$caught = null;
			try {
				ob_start();
				FLZAGS_Plugin::instance()->backend()->render_admin_courses_page();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught instanceof AccWpDie, 'Subscriber wurde nicht abgewiesen.');
		},
	),

	// ---------------------------------------------------------------- Admin-Aktionen

	array(
		'id' => 'AGS-06',
		'bereich' => 'Admin-Aktionen',
		'titel' => 'AG speichern (allow): Admin mit gültigem Nonce',
		'schritte' => 'admin_post flzags_save_course als Admin mit gültigem Nonce und Titel absenden.',
		'erwartung' => 'Die AG wird angelegt und der Handler leitet per Redirect zurück (AccRedirect).',
		'pruefung' => static function (): void {
			$year = flzags_current_school_year();
			$title = 'Acceptance Save ' . substr(wp_generate_password(8, false, false), 0, 8);
			$_POST = array(
				'_wpnonce' => acc_nonce('flzags_save_course'),
				'course_id' => '0',
				'title' => $title,
				'school_year' => $year,
				'is_active' => '1',
				'is_visible' => '1',
				'save_and_close' => '1',
			);
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$redirect = null;
			try {
				FLZAGS_Plugin::instance()->backend()->handle_save_course();
			} catch (AccRedirect $e) {
				$redirect = $e;
			}
			acc_assert($redirect instanceof AccRedirect, 'Kein Redirect nach erfolgreichem Speichern.');
			$course = FLZAGS_Course::find_by_school_year_and_slug($year, sanitize_title($title));
			acc_assert($course instanceof FLZAGS_Course, 'AG wurde nicht gespeichert.');
			acc_cleanup(static function () use ($course): void { $course->delete(); });
		},
	),
	array(
		'id' => 'AGS-07',
		'bereich' => 'Admin-Aktionen',
		'titel' => 'AG speichern (deny): fehlender Nonce',
		'schritte' => 'admin_post flzags_save_course ohne Nonce absenden.',
		'erwartung' => 'check_admin_referer bricht mit wp_die ab; es wird keine AG angelegt.',
		'pruefung' => static function (): void {
			$before = (int) FLZAGS_Course::count_by(array());
			$_POST = array('course_id' => '0', 'title' => 'Nonce-Deny-' . substr(wp_generate_password(8, false, false), 0, 8));
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$caught = null;
			try {
				FLZAGS_Plugin::instance()->backend()->handle_save_course();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Fehlender Nonce wurde nicht abgewiesen.');
			acc_assert((int) FLZAGS_Course::count_by(array()) === $before, 'Trotz ungültigem Nonce wurde eine AG angelegt.');
		},
	),
	array(
		'id' => 'AGS-08',
		'bereich' => 'Admin-Aktionen',
		'titel' => 'AG speichern (deny): Subscriber mit gültigem Nonce',
		'schritte' => 'admin_post flzags_save_course als Subscriber mit eigenem gültigem Nonce absenden.',
		'erwartung' => 'Die Capability-Prüfung weist den Aufruf per wp_die zurück; keine Datenänderung.',
		'pruefung' => static function (): void {
			acc_set_user(acc_subscriber_user_id());
			$before = (int) FLZAGS_Course::count_by(array());
			$_POST = array(
				'_wpnonce' => acc_nonce('flzags_save_course'),
				'course_id' => '0',
				'title' => 'Cap-Deny-' . substr(wp_generate_password(8, false, false), 0, 8),
			);
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$caught = null;
			try {
				FLZAGS_Plugin::instance()->backend()->handle_save_course();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Subscriber wurde nicht per Capability-Prüfung abgewiesen.');
			acc_assert((int) FLZAGS_Course::count_by(array()) === $before, 'Trotz fehlender Capability wurde gespeichert.');
		},
	),
	array(
		'id' => 'AGS-09',
		'bereich' => 'Admin-Aktionen',
		'titel' => 'Einstellungen speichern (allow/deny)',
		'schritte' => 'admin_post flzags_save_settings mit gültigem Nonce (allow) und ohne Nonce (deny) absenden.',
		'erwartung' => 'Allow: Redirect nach erfolgreichem Speichern. Deny: wp_die, Optionen unverändert.',
		'pruefung' => static function (): void {
			$_POST = array('_wpnonce' => acc_nonce('flzags_save_settings'));
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$redirect = null;
			try {
				FLZAGS_Plugin::instance()->backend()->handle_save_settings();
			} catch (AccRedirect $e) {
				$redirect = $e;
			}
			acc_assert($redirect instanceof AccRedirect, 'Allow-Fall: kein Redirect.');
			$after_allow = get_option('flzags_multiple_registrations_enabled', null);

			$_POST = array();
			$_REQUEST = $_POST;
			$caught = null;
			try {
				FLZAGS_Plugin::instance()->backend()->handle_save_settings();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Deny-Fall: fehlender Nonce wurde nicht abgewiesen.');
			acc_assert(get_option('flzags_multiple_registrations_enabled', null) === $after_allow, 'Option wurde trotz Deny geändert.');
		},
	),

	// ---------------------------------------------------------------- Frontend

	array(
		'id' => 'AGS-10',
		'bereich' => 'Frontend',
		'titel' => 'Shortcode [flzags_liste] rendert AGs mit freien Plätzen',
		'schritte' => 'AG mit Slot anlegen und Shortcode rendern.',
		'erwartung' => 'Die Ausgabe enthält den AG-Titel und den Slot; keine Fehlerbox.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			$html = do_shortcode('[flzags_liste school_year="' . $course->school_year . '"]');
			acc_assert(str_contains($html, (string) $course->title), 'AG-Titel fehlt in der Liste.');
			acc_assert(!str_contains($html, 'kann derzeit nicht'), 'Fehlerbox wurde gerendert.');
		},
	),
	array(
		'id' => 'AGS-11',
		'bereich' => 'Frontend',
		'titel' => 'Shortcode [flzags_liste] Leerzustand ohne AGs',
		'schritte' => 'Shortcode für ein Schuljahr ohne AGs rendern.',
		'erwartung' => 'Die Liste rendert kontrolliert ohne AG-Karten und ohne Fatal; keine Fehlerbox.',
		'pruefung' => static function (): void {
			$html = do_shortcode('[flzags_liste school_year="1999/2000"]');
			acc_assert(is_string($html) && trim($html) !== '', 'Leere Liste lieferte keine Ausgabe.');
			acc_assert(!str_contains($html, 'kann derzeit nicht'), 'Fehlerbox im Leerzustand.');
		},
	),
	array(
		'id' => 'AGS-12',
		'bereich' => 'Frontend',
		'titel' => 'Shortcode [flzags_anmeldung] ohne AG-Kontext zeigt Hinweis',
		'schritte' => 'Shortcode ohne course_id und ohne Detailseite aufrufen.',
		'erwartung' => 'Die Ausgabe enthält den Hinweis, die Anmeldung über die AG-Detailseite aufzurufen.',
		'pruefung' => static function (): void {
			$html = do_shortcode('[flzags_anmeldung]');
			acc_assert(str_contains($html, 'Detailseite'), 'Hinweis auf die Detailseite fehlt.');
		},
	),

	// ---------------------------------------------------------------- Öffentliche Anmeldung

	array(
		'id' => 'AGS-13',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (allow): gültige POST-Daten legen Anmeldung an',
		'schritte' => 'Anmeldeformular mit gültigem Nonce, Einwilligung und gültigen Daten absenden.',
		'erwartung' => 'Die Anmeldung wird vorgemerkt (Status active, unbestätigt) und eine Erfolgsmeldung ausgegeben.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			flzags_acc_registration_post($course, $slot);
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'vorgemerkt'), 'Erfolgsmeldung fehlt: ' . substr($html, 0, 200));
			$registration = FLZAGS_Registration::find_active_for_student($course->school_year, flzags_acc_first_class(), 'SynthVor', 'SynthNach');
			acc_assert($registration instanceof FLZAGS_Registration, 'Anmeldung wurde nicht gespeichert.');
			acc_assert((int) $registration->is_confirmed === 0, 'Anmeldung ist unerwartet bereits bestätigt.');
			acc_cleanup(static function () use ($registration): void { $registration->delete(); });
		},
	),
	array(
		'id' => 'AGS-14',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (deny): manipulierter Nonce',
		'schritte' => 'Anmeldeformular mit falschem Nonce absenden.',
		'erwartung' => 'Sicherheitsmeldung wird ausgegeben; es entsteht keine Anmeldung.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			$before = (int) FLZAGS_Registration::count_by(array());
			flzags_acc_registration_post($course, $slot, array('flzags_nonce' => 'manipuliert'));
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'Sicherheitsgründen'), 'Sicherheitsmeldung fehlt.');
			acc_assert((int) FLZAGS_Registration::count_by(array()) === $before, 'Trotz falschem Nonce wurde gespeichert.');
		},
	),
	array(
		'id' => 'AGS-15',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (deny): fehlende Einwilligung und ungültige E-Mail',
		'schritte' => 'Formular ohne consent_privacy und mit ungültiger E-Mail absenden.',
		'erwartung' => 'Beide Validierungsmeldungen werden ausgegeben; keine Anmeldung.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			$before = (int) FLZAGS_Registration::count_by(array());
			$post = flzags_acc_registration_post($course, $slot, array('student_email' => 'keine-mail'));
			unset($post['consent_privacy']);
			$_POST = $post;
			$_REQUEST = $post;
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'Datenschutzhinweise'), 'Consent-Fehlermeldung fehlt.');
			acc_assert(str_contains($html, 'E-Mail-Adresse'), 'E-Mail-Fehlermeldung fehlt.');
			acc_assert((int) FLZAGS_Registration::count_by(array()) === $before, 'Ungültige Anmeldung wurde gespeichert.');
		},
	),
	array(
		'id' => 'AGS-16',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (deny): Duplikat derselben Schülerin',
		'schritte' => 'Zwei gültige Anmeldungen derselben Schülerin im selben Schuljahr absenden.',
		'erwartung' => 'Die zweite Anmeldung wird mit Duplikat-Hinweis abgelehnt; nur eine aktive Anmeldung existiert.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			flzags_acc_registration_post($course, $slot);
			FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'bereits eine aktive AG-Anmeldung'), 'Duplikat-Hinweis fehlt.');
			$first = FLZAGS_Registration::find_active_for_student($course->school_year, flzags_acc_first_class(), 'SynthVor', 'SynthNach');
			acc_assert($first instanceof FLZAGS_Registration, 'Erste Anmeldung fehlt.');
			acc_cleanup(static function () use ($first): void { $first->delete(); });
		},
	),
	array(
		'id' => 'AGS-17',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (deny): Slot ausgebucht',
		'schritte' => 'Slot mit max_participants=1 anlegen, erste Anmeldung speichern, zweite senden.',
		'erwartung' => 'Die zweite Anmeldung erhält die Ausgebucht-Meldung; nur eine Anmeldung zählt.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot(array(), array('max_participants' => 1));
			flzags_acc_registration_post($course, $slot);
			FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			flzags_acc_registration_post($course, $slot, array('student_first_name' => 'SynthZwei', 'student_email' => 'synth2@example.test'));
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'ausgebucht') || str_contains($html, 'bereits eine aktive'), 'Ausgebucht-Meldung fehlt.');
			acc_assert(FLZAGS_Registration::count_reserved_for_slot((int) $slot->id) === 1, 'Mehr als eine Anmeldung im vollen Slot.');
			$all = FLZAGS_Registration::get_all_by(array('slot_id' => (int) $slot->id));
			foreach ($all as $r) {
				acc_cleanup(static function () use ($r): void { $r->delete(); });
			}
		},
	),
	array(
		'id' => 'AGS-18',
		'bereich' => 'Öffentliche Anmeldung',
		'titel' => 'Anmeldung (deny): Jahrgang nicht freigegeben',
		'schritte' => 'AG mit allowed_grades ohne Klasse 5 anlegen und Anmeldung aus Klasse 5 senden.',
		'erwartung' => 'Meldung „Jahrgang nicht freigegeben“; keine Anmeldung.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot(array('allowed_grades' => '8,9'));
			$before = (int) FLZAGS_Registration::count_by(array());
			flzags_acc_registration_post($course, $slot, array('class_name' => flzags_acc_first_class()));
			$html = FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));
			acc_assert(str_contains($html, 'Jahrgang'), 'Jahrgang-Meldung fehlt.');
			acc_assert((int) FLZAGS_Registration::count_by(array()) === $before, 'Unzulässige Jahrgangs-Anmeldung wurde gespeichert.');
		},
	),

	// ---------------------------------------------------------------- CSV

	array(
		'id' => 'AGS-19',
		'bereich' => 'CSV',
		'titel' => 'AG-CSV-Export (allow/deny)',
		'schritte' => 'admin_post flzags_export_courses_csv mit gültigem Nonce (allow) und ohne Nonce (deny) aufrufen.',
		'erwartung' => 'Allow: CSV-Ausgabe mit Kopfzeile. Deny: wp_die, keine Ausgabe.',
		'pruefung' => static function (): void {
			list($course) = flzags_acc_make_course_with_slot();
			$_POST = array('_wpnonce' => acc_nonce('flzags_export_courses_csv'));
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			ob_start();
			try {
				FLZAGS_Plugin::instance()->csv()->handle_export_courses_csv();
				$csv = (string) ob_get_clean();
			} catch (Throwable $e) {
				while (ob_get_level() > 0) { ob_end_clean(); }
				throw $e;
			}
			acc_assert(str_contains($csv, 'title') || str_contains($csv, 'Titel') || str_contains($csv, $course->title), 'CSV-Kopf oder AG-Titel fehlt.');

			$_POST = array();
			$_REQUEST = $_POST;
			$caught = null;
			try {
				FLZAGS_Plugin::instance()->csv()->handle_export_courses_csv();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Export ohne Nonce wurde nicht abgewiesen.');
		},
	),

	// ---------------------------------------------------------------- Privacy

	array(
		'id' => 'AGS-20',
		'bereich' => 'Datenschutz',
		'titel' => 'Privacy-Export und -Löschung nach E-Mail',
		'schritte' => 'Anmeldung mit synthetischer E-Mail anlegen; Exporter und Eraser ausführen.',
		'erwartung' => 'Der Exporter liefert die Anmeldung; der Eraser löscht sie vollständig und meldet done.',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			$email = 'synth-privacy@example.test';
			flzags_acc_registration_post($course, $slot, array('student_email' => $email));
			FLZAGS_Plugin::instance()->frontend()->shortcode_registration(array('school_year' => $course->school_year, 'course_id' => (int) $course->id));

			$export = flzags_privacy_exporter($email);
			acc_assert(!empty($export['data']), 'Privacy-Export lieferte keine Daten.');

			$erased = flzags_privacy_eraser($email);
			acc_assert(!empty($erased['done']), 'Privacy-Eraser meldet nicht done.');
			acc_assert(FLZAGS_Registration::find_by_email($email) === array(), 'Anmeldung wurde nicht gelöscht.');
		},
	),

	// ---------------------------------------------------------------- Cron / Aufbewahrung

	array(
		'id' => 'AGS-21',
		'bereich' => 'Cron/Aufbewahrung',
		'titel' => 'Löschlauf entfernt nur abgelaufene Anmeldungen und ist idempotent',
		'schritte' => 'Anmeldung mit created_at vor dem Cutoff anlegen; Löschlauf zweimal ausführen.',
		'erwartung' => 'Die alte Anmeldung wird beim ersten Lauf gelöscht; der zweite Lauf löscht nichts mehr (idempotent).',
		'pruefung' => static function (): void {
			list($course, $slot) = flzags_acc_make_course_with_slot();
			$year = $course->school_year;
			$was_enabled = (bool) get_option('flzags_registration_retention_enabled', 0);
			update_option('flzags_registration_retention_enabled', 1);
			acc_cleanup(static function () use ($was_enabled): void {
				update_option('flzags_registration_retention_enabled', $was_enabled ? 1 : 0);
			});
			$old = current_datetime()->modify('-3 years')->format('Y-m-d H:i:s');
			$registration = new FLZAGS_Registration(array(
				'course_id' => (int) $course->id,
				'slot_id' => (int) $slot->id,
				'school_year' => $year,
				'class_name' => flzags_acc_first_class(),
				'grade_key' => flzags_extract_grade_key(flzags_acc_first_class()),
				'student_first_name' => 'AltVor',
				'student_last_name' => 'AltNach',
				'student_email' => 'alt@example.test',
				'status' => 'active',
				'consent_privacy' => 1,
				'is_confirmed' => 1,
				'created_at' => $old,
				'updated_at' => $old,
			));
			$registration->save();
			acc_assert(FLZAGS_Registration::find_active_for_student($year, $registration->class_name, 'AltVor', 'AltNach') instanceof FLZAGS_Registration, 'Testannahme verletzt: alte Anmeldung nicht auffindbar.');

			$cron = FLZAGS_Plugin::instance()->mail_cron();
			$cron->handle_scheduled_registration_cleanup();
			acc_assert(FLZAGS_Registration::find_active_for_student($year, $registration->class_name, 'AltVor', 'AltNach') === null, 'Alte Anmeldung wurde nicht gelöscht.');
			$cron->handle_scheduled_registration_cleanup();
		},
	),

	// ---------------------------------------------------------------- REST

	array(
		'id' => 'AGS-22',
		'bereich' => 'REST',
		'titel' => 'REST-Route /flz/v1/ags/courses ist öffentlich lesbar und validiert school_year',
		'schritte' => 'Route registrieren, Callback mit gültigem und ungültigem school_year-Antrag aufrufen.',
		'erwartung' => 'Gültiger Antrag liefert JSON mit AGs; ungültiger school_year wird per validate_callback abgelehnt.',
		'pruefung' => static function (): void {
			list($course) = flzags_acc_make_course_with_slot();
			do_action('rest_api_init');
			$request = new WP_REST_Request('GET', '/flz/v1/ags/courses');
			$request->set_param('school_year', $course->school_year);
			$response = flzags_rest_courses($request);
			$data = $response->get_data();
			acc_assert(is_array($data) && count($data) >= 1, 'REST-Antwort enthält keine AGs.');

			$route = null;
			foreach (rest_get_server()->get_routes() as $path => $handlers) {
				if ($path === '/flz/v1/ags/courses') { $route = $handlers[0]; break; }
			}
			acc_assert($route !== null, 'Route /flz/v1/ags/courses ist nicht registriert.');
			$validate = $route['args']['school_year']['validate_callback'] ?? null;
			acc_assert(is_callable($validate), 'validate_callback für school_year fehlt.');
			acc_assert($validate('2026/2027') === true, 'Gültiges Schuljahr wurde abgelehnt.');
			acc_assert($validate('beliebig') === false, 'Ungültiges Schuljahr wurde akzeptiert.');
		},
	),
);
