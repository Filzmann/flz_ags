<?php

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$service_file = dirname( __DIR__ ) . '/includes/class-flzags-registration-csv.php';
if ( ! is_file( $service_file ) ) {
	throw new RuntimeException( 'Der versionierte Anmeldungs-CSV-Service fehlt.' );
}
require_once $service_file;

function flzags_registration_csv_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$registration = (object) array(
	'record_uuid'       => '550e8400-e29b-41d4-a716-446655440000',
	'school_year'       => '2026/2027',
	'status'            => 'withdrawn',
	'class_name'        => '8.2',
	'grade_key'         => '8',
	'student_last_name' => 'Muster',
	'student_first_name'=> 'Mia',
	'student_email'     => 'mia@example.test',
	'consent_privacy'   => 1,
	'slug'              => 'schach-ag',
	'title'             => 'Schach AG',
	'weekday'           => 2,
	'start_time'        => '14:00:00',
	'end_time'          => '15:30:00',
	'room'              => 'B 201',
	'withdrawn_at'      => '2026-09-20 10:00:00',
	'withdrawn_reason'  => 'Wechsel',
	'created_at'        => '2026-09-01 08:15:00',
	'updated_at'        => '2026-09-20 10:00:00',
);

$rows = FLZAGS_Registration_CSV::export_rows( array( $registration ) );
$header = FLZAGS_Registration_CSV::header();
flzags_registration_csv_assert( ! in_array( 'format_version', $header, true ), 'Der Export enthält weiterhin eine unklare Format-Version.' );
flzags_registration_csv_assert( ! in_array( 'course_slug', $header, true ), 'Der Export enthält weiterhin einen technischen AG-Slug.' );
flzags_registration_csv_assert( in_array( 'AG', $header, true ), 'Der Export enthält keine verständliche AG-Spalte.' );
$parsed = FLZAGS_Registration_CSV::parse_tolerant(
	array_merge( array( $header ), $rows )
);

flzags_registration_csv_assert( count( $parsed['registrations'] ) === 1, 'Der Anmeldungs-CSV-Roundtrip verliert den Datensatz.' );
$restored = $parsed['registrations'][0];
flzags_registration_csv_assert( $restored['record_uuid'] === $registration->record_uuid, 'Die portable Datensatz-ID geht verloren.' );
$old_rows = array( array_slice($header, 0, -1), array_slice($rows[0], 0, -1) );
flzags_registration_csv_assert( '' === FLZAGS_Registration_CSV::parse_tolerant($old_rows)['registrations'][0]['record_uuid'], 'Das bisherige CSV-Format wird nicht gelesen.' );
try {
	FLZAGS_Registration_CSV::parse_tolerant(array($header, $rows[0], $rows[0]));
	throw new RuntimeException('Eine doppelte Datensatz-ID wurde akzeptiert.');
} catch (UnexpectedValueException $error) {
	flzags_registration_csv_assert(str_contains($error->getMessage(), 'Datensatz-ID'), 'Doppelte IDs liefern keine verständliche Fehlermeldung.');
}
flzags_registration_csv_assert( $restored['course_slug'] === 'schach-ag', 'Der portable AG-Schlüssel geht verloren.' );
flzags_registration_csv_assert( $restored['status'] === 'withdrawn', 'Der fachliche Status geht verloren.' );
flzags_registration_csv_assert( $restored['consent_privacy'] === 1, 'Die dokumentierte Einwilligung geht verloren.' );
flzags_registration_csv_assert( $restored['withdrawn_reason'] === 'Wechsel', 'Widerrufsdaten gehen verloren.' );
flzags_registration_csv_assert( ! in_array( 'course_id', FLZAGS_Registration_CSV::header(), true ), 'Der Backupvertrag enthält installationsabhängige AG-IDs.' );
flzags_registration_csv_assert( ! in_array( 'slot_id', FLZAGS_Registration_CSV::header(), true ), 'Der Backupvertrag enthält installationsabhängige Slot-IDs.' );

$repairable = $rows[0];
$repairable[1] = 'unbekannt';
$repairable[2] = '';
$repairable[4] = '';
$repairable[5] = '';
$repairable[6] = 'keine-mail';
$repairable[7] = 'vielleicht';
$repaired = FLZAGS_Registration_CSV::parse_tolerant( array( FLZAGS_Registration_CSV::header(), $repairable ) );
flzags_registration_csv_assert( count( $repaired['registrations'] ) === 1, 'Ein reparierbarer Anmeldedatensatz wird vollständig verworfen.' );
flzags_registration_csv_assert( $repaired['registrations'][0]['status'] === 'cancelled', 'Ein unbekannter Status erhält keinen sicheren Platzhalter.' );
flzags_registration_csv_assert( $repaired['registrations'][0]['class_name'] === 'Unbekannt', 'Eine fehlende Klasse erhält keinen Platzhalter.' );
flzags_registration_csv_assert( $repaired['registrations'][0]['student_first_name'] === 'Ohne Vorname', 'Ein fehlender Vorname erhält keinen Platzhalter.' );
flzags_registration_csv_assert( $repaired['registrations'][0]['student_email'] === '', 'Eine ungültige optionale E-Mail wird nicht sicher geleert.' );
flzags_registration_csv_assert( count( $repaired['warnings'] ) >= 5, 'Automatische Reparaturen werden nicht vollständig gemeldet.' );
flzags_registration_csv_assert( str_contains( implode( "\n", $repaired['warnings'] ), 'Zeile 2' ), 'Importhinweise enthalten keine Zeilennummer.' );

$broken = $rows[0];
$broken[0] = '';
$broken[8] = '';
$broken[10] = '99:00';
$skipped = FLZAGS_Registration_CSV::parse_tolerant( array( FLZAGS_Registration_CSV::header(), $broken ) );
flzags_registration_csv_assert( count( $skipped['registrations'] ) === 0, 'Ein Datensatz ohne Schuljahr/AG/Slot wird importiert.' );
flzags_registration_csv_assert( str_contains( implode( "\n", $skipped['warnings'] ), 'übersprungen' ), 'Ein ausgelassener Datensatz wird nicht verständlich gemeldet.' );

$plugin_source = implode("
", array_map('file_get_contents', array_merge(glob(dirname(__DIR__) . '/includes/class-flzags.php'), (function () { $f = array_merge(array_merge(array(dirname(__DIR__) . '/includes/class-flzags-mailer.php', dirname(__DIR__) . '/includes/class-flzags-mail-cron.php', dirname(__DIR__) . '/includes/class-flzags-csv.php'), array(dirname(__DIR__) . '/backend/class-flzags-backend.php'), array(dirname(__DIR__) . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));
$template_source = file_get_contents( dirname( __DIR__ ) . '/templates/admin-registrations.php' );
if ( false === $plugin_source || false === $template_source ) {
	throw new RuntimeException( 'Controller oder Anmeldungs-Template konnte nicht gelesen werden.' );
}
flzags_registration_csv_assert( str_contains( $plugin_source, "add_action('admin_post_flzags_import_registrations_csv'" ), 'Der geschützte Upload-Handler ist nicht registriert.' );
flzags_registration_csv_assert( str_contains( $plugin_source, "FLZAGS_Registration::find_for_admin(\$school_year, 'all', true)" ), 'Das Backup enthält nicht alle Status des gewählten Schuljahrs.' );
$handler_start = strpos( $plugin_source, 'public function handle_import_registrations_csv(): void' );
$handler_end = strpos( $plugin_source, 'public function handle_export_csv(): void', $handler_start ?: 0 );
flzags_registration_csv_assert( false !== $handler_start && false !== $handler_end, 'Der Anmeldungs-Importhandler konnte nicht isoliert werden.' );
$handler = substr( $plugin_source, $handler_start, $handler_end - $handler_start );
flzags_registration_csv_assert( str_contains( $handler, 'flzags_assert_admin_permission();' ), 'Der Anmeldungs-Import prüft keine Berechtigung.' );
flzags_registration_csv_assert( str_contains( $handler, "check_admin_referer('flzags_import_registrations_csv')" ), 'Der Anmeldungs-Import prüft keinen Nonce.' );
flzags_registration_csv_assert( str_contains( $handler, "isset(\$_POST['confirm_registration_csv_import'])" ), 'Der Anmeldungsimport verlangt keine ausdrückliche Bestätigung.' );
flzags_registration_csv_assert( str_contains( $handler, 'FlzlibCsvImportStage::store' ), 'Der Anmeldungsimport speichert den geprüften Stand nicht serverseitig.' );
flzags_registration_csv_assert( str_contains( $handler, 'FlzlibCsvImportStage::consume' ), 'Der Anmeldungsimport verwendet den geprüften Stand nicht genau einmal.' );
flzags_registration_csv_assert( ! str_contains( $handler, 'wp_mail(' ), 'Ein Backup-Import versendet unerwartet Bestätigungsmails.' );
flzags_registration_csv_assert( str_contains( $handler, 'FLZAGS_Model::transaction(' ), 'Der Anmeldungs-Import ist nicht atomar abgesichert.' );
flzags_registration_csv_assert( str_contains( $template_source, 'Anmeldungs-CSV hochladen' ), 'Die Anmeldungsseite bietet keinen Upload.' );
flzags_registration_csv_assert( str_contains( $template_source, 'Geprüfte Anmeldungs-CSV jetzt importieren' ), 'Die Anmeldungsoberfläche bietet keine eindeutige Importbestätigung.' );
flzags_registration_csv_assert( str_contains( $template_source, "'confirm_registration_csv_import' => '1'" ), 'Die Anmeldungsimportbestätigung übermittelt keine serverseitige Bestätigung.' );
flzags_registration_csv_assert( str_contains( $template_source, 'echo wp_kses($ui->button_save(array(' ), 'Die Anmeldungsimportbestätigung nutzt keinen verlässlichen Submit-Button.' );
flzags_registration_csv_assert( str_contains( $plugin_source, 'registration_csv_dry_run_report_key' ), 'Der Anmeldungs-Dry-Run speichert keinen verständlichen Prüfbericht.' );
flzags_registration_csv_assert( str_contains( $plugin_source, 'Anmeldungs-CSV geprüft:' ), 'Der Anmeldungs-Dry-Run zeigt keine Zusammenfassung.' );
flzags_registration_csv_assert( ! str_contains( $template_source, 'Dry-Run' ), 'Der Upload irritiert weiterhin mit einem Dry-Run.' );
flzags_registration_csv_assert( str_contains( $template_source, 'Hinweise zum letzten Anmeldungs-Import' ), 'Der Importbericht besitzt keine klare Überschrift.' );

echo "OK: flz_ags registration CSV roundtrip smoke test\n";
