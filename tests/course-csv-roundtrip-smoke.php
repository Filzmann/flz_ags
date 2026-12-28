<?php

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

define( 'ABSPATH', __DIR__ . '/' );

function sanitize_text_field( $value ): string {
	return trim( strip_tags( (string) $value ) );
}

function sanitize_textarea_field( $value ): string {
	return trim( strip_tags( (string) $value ) );
}

function sanitize_title( $value ): string {
	$value = strtolower( sanitize_text_field( $value ) );
	return trim( preg_replace( '/[^a-z0-9]+/', '-', $value ), '-' );
}

function wp_kses_post( $value ): string {
	return (string) $value;
}

function esc_url_raw( $value ): string {
	return filter_var( (string) $value, FILTER_VALIDATE_URL ) ? (string) $value : '';
}

function absint( $value ): int {
	return abs( (int) $value );
}

function flzags_sanitize_allowed_grades( $value ): string {
	$grades = array_filter(
		array_map( 'trim', explode( ',', (string) $value ) ),
		static fn( string $grade ): bool => in_array( $grade, array( '7', '8', '9', '10', '11', '12' ), true )
	);
	return implode( ',', $grades );
}

$service_file = dirname( __DIR__ ) . '/includes/class-flzags-course-csv.php';
if ( ! is_file( $service_file ) ) {
	throw new RuntimeException( 'Der versionierte AG-/Slot-CSV-Service fehlt.' );
}
require_once $service_file;

function flzags_csv_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$course = (object) array(
	'record_uuid'       => '550e8400-e29b-41d4-a716-446655440000',
	'id'                => 17,
	'school_year'       => '2026/2027',
	'title'             => 'Schach AG',
	'slug'              => 'schach-ag',
	'short_description' => 'Strategisch spielen.',
	'description'       => '<p>Für Einsteiger*innen.</p>',
	'image_url'         => 'https://example.test/schach.jpg',
	'detail_page_id'    => 23,
	'category'          => 'Spiele',
	'leader_name'       => 'Max Muster',
	'allowed_grades'    => '7,8',
	'only_grade_7'      => 0,
	'is_active'         => 1,
	'is_visible'        => 1,
	'registration_open' => 1,
	'sort_order'        => 4,
);
$slot = (object) array(
	'record_uuid'     => '550e8400-e29b-41d4-a716-446655440001',
	'weekday'         => 2,
	'start_time'      => '14:00:00',
	'end_time'        => '15:30:00',
	'room'            => 'B 201',
	'max_participants'=> 16,
	'is_active'       => 1,
	'sort_order'      => 0,
);

$rows = FLZAGS_Course_CSV::export_rows(
	array( $course ),
	static fn( int $course_id ): array => 17 === $course_id ? array( $slot ) : array(),
	static fn( int $page_id ): string => 23 === $page_id ? 'ags/schach-ag' : ''
);
$header = FLZAGS_Course_CSV::header();
flzags_csv_assert( ! in_array( 'format_version', $header, true ), 'Der AG-Export enthält weiterhin eine unklare Format-Version.' );
flzags_csv_assert( ! in_array( 'record_type', $header, true ), 'Der AG-Export enthält weiterhin einen technischen Datensatztyp.' );
flzags_csv_assert( ! in_array( 'course_key', $header, true ), 'Der AG-Export enthält weiterhin einen technischen AG-Schlüssel.' );
flzags_csv_assert( in_array( 'AG', $header, true ), 'Der AG-Export enthält keine verständliche AG-Spalte.' );
$parsed = FLZAGS_Course_CSV::parse( array_merge( array( FLZAGS_Course_CSV::header() ), $rows ) );

flzags_csv_assert( count( $rows ) === 2, 'Der Export enthält nicht genau einen AG- und einen Slot-Datensatz.' );
flzags_csv_assert( isset( $parsed['2026/2027|schach-ag'] ), 'Der Roundtrip erhält den portablen AG-Schlüssel nicht.' );
flzags_csv_assert( $parsed['2026/2027|schach-ag']['course']['record_uuid'] === $course->record_uuid, 'Die AG-Datensatz-ID geht verloren.' );
flzags_csv_assert( $parsed['2026/2027|schach-ag']['slots'][0]['record_uuid'] === $slot->record_uuid, 'Die Termin-Datensatz-ID geht verloren.' );
flzags_csv_assert( count( $parsed['2026/2027|schach-ag']['slots'] ) === 1, 'Der Roundtrip erhält den AG-Slot nicht.' );
flzags_csv_assert( $parsed['2026/2027|schach-ag']['course']['title'] === 'Schach AG', 'Der Roundtrip verändert den AG-Titel.' );
flzags_csv_assert( $parsed['2026/2027|schach-ag']['course']['detail_page_path'] === 'ags/schach-ag', 'Der Roundtrip erhält den portablen Detailseitenpfad nicht.' );
flzags_csv_assert( ! in_array( 'detail_page_id', FLZAGS_Course_CSV::header(), true ), 'Der CSV-Vertrag exportiert weiterhin installationsabhängige Seiten-IDs.' );

$slot_rows = FLZAGS_Course_CSV::export_slot_rows(array($course), static fn(int $course_id): array => 17 === $course_id ? array($slot) : array());
$parsed_slots = FLZAGS_Course_CSV::parse_slot_csv(array_merge(array(FLZAGS_Course_CSV::slot_header()), $slot_rows));
flzags_csv_assert(isset($parsed_slots['2026/2027|schach-ag']), 'Die getrennte Termin-CSV lässt sich nicht wieder einlesen.');
flzags_csv_assert(1 === count($parsed_slots['2026/2027|schach-ag']['slots']), 'Der getrennte Termin-CSV-Import verliert Termine.');

$slot_csv_assert_rejected = static function (array $rows, string $expected_message): void {
	try {
		FLZAGS_Course_CSV::parse_slot_csv($rows);
		throw new RuntimeException('Eine manipulierte Termin-CSV wurde akzeptiert.');
	} catch (UnexpectedValueException $error) {
		flzags_csv_assert(str_contains($error->getMessage(), $expected_message), 'Die manipulierte Termin-CSV liefert keinen verständlichen Fehler: ' . $expected_message);
	}
};
$slot_csv_assert_rejected(array(array('falsche', 'Kopfzeile')), 'Kopfzeile');
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header()), 'keine Datensätze');
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), array_slice($slot_rows[0], 0, 8)), 'Spaltenzahl');
$invalid_slot = $slot_rows[0];
$invalid_slot[1] = '';
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $invalid_slot), 'AG-Titel');
$invalid_slot = $slot_rows[0];
$invalid_slot[2] = '8';
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $invalid_slot), 'Termin');
$invalid_slot = $slot_rows[0];
$invalid_slot[3] = '25:00';
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $invalid_slot), 'Zeit');
$invalid_slot = $slot_rows[0];
$invalid_slot[6] = '-1';
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $invalid_slot), 'negativen Wert');
$invalid_slot = $slot_rows[0];
$invalid_slot[7] = 'ja';
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $invalid_slot), 'booleschen Wert');
$slot_csv_assert_rejected(array(FLZAGS_Course_CSV::slot_header(), $slot_rows[0], $slot_rows[0]), 'mehrfach');

$course_only_rows = FLZAGS_Course_CSV::export_rows(
	array( $course ),
	static fn( int $course_id ): array => array(),
	static fn( int $page_id ): string => 'ags/schach-ag'
);
$course_only = FLZAGS_Course_CSV::parse_tolerant(array_merge(array(FLZAGS_Course_CSV::header()), $course_only_rows));
flzags_csv_assert( count( $course_only_rows ) === 1, 'Der Export ohne Termine enthält weiterhin Slot-Zeilen.' );
flzags_csv_assert( count( $course_only['courses']['2026/2027|schach-ag']['slots'] ) === 0, 'Der Import erkennt eine AG-CSV ohne Slots nicht automatisch.' );

$remapped = FLZAGS_Course_CSV::remap_school_year($tolerant = array(
	'courses' => $parsed,
	'warnings' => array(),
), '2027/2028');
flzags_csv_assert( isset( $remapped['courses']['2027/2028|schach-ag'] ), 'Der Import kann AGs nicht in ein ausgewähltes Schuljahr übertragen.' );
flzags_csv_assert( $remapped['courses']['2027/2028|schach-ag']['course']['school_year'] === '2027/2028', 'Das Zielschuljahr wird nicht an der AG gespeichert.' );
flzags_csv_assert( $remapped['courses']['2027/2028|schach-ag']['slots'][0]['school_year'] === '2027/2028', 'Das Zielschuljahr wird nicht an den Slots gespeichert.' );
try {
	FLZAGS_Course_CSV::remap_school_year($tolerant, '2027/2029');
	throw new RuntimeException( 'Ein nicht aufeinanderfolgendes Zielschuljahr wurde akzeptiert.' );
} catch ( UnexpectedValueException $error ) {
	flzags_csv_assert( str_contains( $error->getMessage(), 'Zielschuljahr' ), 'Ein ungültiges Zielschuljahr liefert keine verständliche Meldung.' );
}
$collision_item = $parsed['2026/2027|schach-ag'];
$collision_item['course']['school_year'] = '2025/2026';
$collision_item['course']['title'] = 'Schach Alt';
$collision_input = array(
	'courses' => $parsed + array('2025/2026|schach-ag' => $collision_item),
	'warnings' => array(),
);
$collision_result = FLZAGS_Course_CSV::remap_school_year($collision_input, '2027/2028');
flzags_csv_assert( count( $collision_result['courses'] ) === 1, 'Kollidierende Slugs aus mehreren Quellschuljahren werden nicht einzeln übersprungen.' );
flzags_csv_assert( str_contains( implode( "\n", $collision_result['warnings'] ), 'doppelt' ), 'Eine Schuljahrkollision wird nicht verständlich gemeldet.' );
flzags_csv_assert( $collision_result['courses']['2027/2028|schach-ag']['course']['school_year'] === '2027/2028', 'Bei einer Schuljahrkollision bleibt das Zielschuljahr nicht konsistent.' );
flzags_csv_assert( $collision_result['courses']['2027/2028|schach-ag']['course']['title'] === 'Schach AG', 'Bei einer Schuljahrkollision gewinnt nicht das neueste Quellschuljahr.' );

$invalid_version = array_merge( array( FLZAGS_Course_CSV::header() ), $rows );
$invalid_version[1][0] = '2027/2029';
try {
	FLZAGS_Course_CSV::parse( $invalid_version );
	throw new RuntimeException( 'Ein ungültiger Zeitraum wurde akzeptiert.' );
} catch ( UnexpectedValueException $error ) {
	flzags_csv_assert( str_contains( $error->getMessage(), 'Schuljahr' ), 'Ein ungültiger Zeitraum liefert keinen verständlichen Fehler.' );
}

$orphan_slot = array( FLZAGS_Course_CSV::header(), $rows[1] );
try {
	FLZAGS_Course_CSV::parse( $orphan_slot );
	throw new RuntimeException( 'Ein Slot ohne zugehörige AG wurde akzeptiert.' );
} catch ( UnexpectedValueException $error ) {
	flzags_csv_assert( str_contains( $error->getMessage(), 'AG-Datensatz' ), 'Der verwaiste Slot liefert keinen verständlichen Fehler.' );
}

$duplicate_course = array_merge( array( FLZAGS_Course_CSV::header() ), $rows, array( $rows[0] ) );
try {
	FLZAGS_Course_CSV::parse( $duplicate_course );
	throw new RuntimeException( 'Ein doppelter AG-Schlüssel wurde akzeptiert.' );
} catch ( UnexpectedValueException $error ) {
	flzags_csv_assert( str_contains( $error->getMessage(), 'mehrfach' ), 'Der doppelte AG-Schlüssel liefert keinen verständlichen Fehler.' );
}

$repairable_course = $rows[0];
$repairable_course[4] = 'keine-url';
$broken_slot = $rows[1];
$broken_slot[15] = '99:00';
$tolerant = FLZAGS_Course_CSV::parse_tolerant(array(
	array_slice(FLZAGS_Course_CSV::header(), 0, -1),
	array_slice($repairable_course, 0, -1),
	array_slice($broken_slot, 0, -1),
	array_slice($rows[1], 0, -1),
	array_slice($rows[1], 0, -1),
));
flzags_csv_assert( isset( $tolerant['courses']['2026/2027|schach-ag'] ), 'Der fehlertolerante Import verwirft eine reparierbare AG.' );
flzags_csv_assert( $tolerant['courses']['2026/2027|schach-ag']['course']['image_url'] === '', 'Eine ungültige optionale Bild-URL wird nicht sicher geleert.' );
flzags_csv_assert( count( $tolerant['courses']['2026/2027|schach-ag']['slots'] ) === 1, 'Fehlerhafte oder doppelte Slots werden nicht einzeln übersprungen.' );
flzags_csv_assert( count( $tolerant['warnings'] ) >= 3, 'Der fehlertolerante Import meldet Korrekturen und ausgelassene Zeilen nicht vollständig.' );
flzags_csv_assert( str_contains( implode( "\n", $tolerant['warnings'] ), 'Zeile 2' ), 'Importhinweise enthalten keine nachvollziehbaren Zeilennummern.' );

$missing_identity = $rows[0];
$missing_identity[1] = 'Robotik AG';
$missing_identity[8] = '7,unbekannt';
$reconstructed = FLZAGS_Course_CSV::parse_tolerant(array(FLZAGS_Course_CSV::header(), $missing_identity));
flzags_csv_assert( isset( $reconstructed['courses']['2026/2027|robotik-ag'] ), 'Ein fehlender technischer AG-Schlüssel wird nicht aus Schuljahr und Titel rekonstruiert.' );
flzags_csv_assert( $reconstructed['courses']['2026/2027|robotik-ag']['course']['allowed_grades'] === '7', 'Ungültige Zielgruppenanteile werden nicht einzeln bereinigt.' );
flzags_csv_assert( count( $reconstructed['warnings'] ) >= 1, 'Die bereinigte Zielgruppe wird nicht vollständig gemeldet.' );

$plugin_source = implode("
", array_map('file_get_contents', array_merge(glob(dirname(__DIR__) . '/includes/class-flzags.php'), (function () { $f = array_merge(array_merge(array(dirname(__DIR__) . '/includes/class-flzags-mailer.php', dirname(__DIR__) . '/includes/class-flzags-mail-cron.php', dirname(__DIR__) . '/includes/class-flzags-csv.php'), array(dirname(__DIR__) . '/backend/class-flzags-backend.php'), array(dirname(__DIR__) . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));
$template_source = file_get_contents( dirname( __DIR__ ) . '/templates/admin-course-list.php' );
if ( false === $plugin_source || false === $template_source ) {
	throw new RuntimeException( 'Controller oder AG-Listen-Template konnte nicht gelesen werden.' );
}

flzags_csv_assert( str_contains( $plugin_source, "add_action('admin_post_flzags_export_courses_csv'" ), 'Der geschützte AG-CSV-Export-Handler ist nicht registriert.' );
flzags_csv_assert( str_contains( $plugin_source, "add_action('admin_post_flzags_import_courses_csv'" ), 'Der geschützte AG-CSV-Import-Handler ist nicht registriert.' );
$export_start = strpos( $plugin_source, 'public function handle_export_courses_csv(): void' );
$export_end = strpos( $plugin_source, 'public function handle_import_courses_csv(): void', $export_start ?: 0 );
flzags_csv_assert( false !== $export_start && false !== $export_end, 'Der AG-CSV-Export-Handler konnte nicht isoliert geprüft werden.' );
$export_source = substr( $plugin_source, $export_start, $export_end - $export_start );
flzags_csv_assert( str_contains( $export_source, 'FLZAGS_Course_CSV::export_course_rows' ), 'Der AG-CSV-Export erzeugt keine getrennte Stammdaten-Datei.' );
flzags_csv_assert( str_contains( $plugin_source, 'handle_export_slots_csv' ), 'Der getrennte AG-Termin-CSV-Export fehlt.' );
$import_start = strpos( $plugin_source, 'public function handle_import_courses_csv(): void' );
$import_end = strpos( $plugin_source, 'public function handle_export_csv(): void', $import_start ?: 0 );
flzags_csv_assert( false !== $import_start && false !== $import_end, 'Der AG-CSV-Import-Handler konnte nicht isoliert geprüft werden.' );
$import_source = substr( $plugin_source, $import_start, $import_end - $import_start );
flzags_csv_assert( str_contains( $import_source, 'flzags_assert_admin_permission();' ), 'Der AG-CSV-Import prüft keine Berechtigung.' );
flzags_csv_assert( str_contains( $import_source, "check_admin_referer('flzags_import_courses_csv')" ), 'Der AG-CSV-Import prüft keinen Nonce.' );
flzags_csv_assert( str_contains( $import_source, "isset(\$_POST['confirm_course_csv_import'])" ), 'Der AG-CSV-Import verlangt keine bestätigte Prüfphase.' );
flzags_csv_assert( str_contains( $import_source, 'FlzlibCsvImportStage::store' ), 'Der AG-CSV-Import speichert den geprüften Stand nicht serverseitig.' );
flzags_csv_assert( str_contains( $import_source, 'FlzlibCsvImportStage::consume' ), 'Der AG-CSV-Import verwendet den geprüften Stand nicht genau einmal.' );
flzags_csv_assert( str_contains( $import_source, 'FLZAGS_Course_CSV::parse_tolerant(' ), 'Der AG-CSV-Import verwendet nicht die fehlertolerante Aufbereitung.' );
flzags_csv_assert( str_contains( $import_source, 'FLZAGS_Course_CSV::parse_slot_csv(' ), 'Der AG-CSV-Import erkennt keine getrennte Termin-Datei.' );
flzags_csv_assert( str_contains( $import_source, "\$school_year_mode = isset(\$_POST['school_year_mode'])" ), 'Der Import wertet die Wahl des Schuljahrmodus nicht aus.' );
flzags_csv_assert( str_contains( $template_source, 'Geprüfte AG-CSV jetzt importieren' ), 'Die AG-Oberfläche bietet keine eindeutige Importbestätigung.' );
flzags_csv_assert( str_contains( $template_source, "'confirm_course_csv_import' => '1'" ), 'Die AG-Importbestätigung übermittelt keine serverseitige Bestätigung.' );
flzags_csv_assert( str_contains( $template_source, 'echo wp_kses($ui->button_save(array(' ), 'Die AG-Importbestätigung nutzt keinen verlässlichen Submit-Button.' );
flzags_csv_assert( str_contains( $plugin_source, 'course_csv_dry_run_report_key' ), 'Der AG-Dry-Run speichert keinen verständlichen Änderungsbericht.' );
flzags_csv_assert( str_contains( $plugin_source, 'AG-CSV geprüft:' ), 'Der AG-Dry-Run zeigt keine Zusammenfassung geplanter Änderungen.' );
flzags_csv_assert( str_contains( $import_source, 'FLZAGS_Course_CSV::remap_school_year(' ), 'Der Import überträgt CSV-Daten nicht in das ausgewählte Zielschuljahr.' );
flzags_csv_assert( str_contains( $import_source, "'school_year' => 'replace' === \$school_year_mode ? \$target_school_year : \$school_year" ), 'Nach einer Schuljahrübertragung zeigt die AG-Liste nicht das Zielschuljahr.' );
flzags_csv_assert( str_contains( $import_source, '$this->assert_course_csv_upload();' ), 'Fehlende oder abgebrochene CSV-Uploads erhalten keine gezielte Prüfung.' );
flzags_csv_assert( str_contains( $import_source, 'set_transient(flzags_course_csv_report_key(), $report,' ), 'Der Import speichert keinen datensparsamen Ergebnisbericht.' );
flzags_csv_assert( ! str_contains( $import_source, 'set_transient(flzags_course_csv_report_key(), $plan,' ), 'Der Import speichert unnötig den vollständigen Importplan.' );
flzags_csv_assert( str_contains( $import_source, 'FLZAGS_Model::transaction(' ), 'Der AG-CSV-Import ist nicht atomar abgesichert.' );
flzags_csv_assert( str_contains( $template_source, 'AG-CSV hochladen' ), 'Die AG-Liste bietet keinen verständlichen direkten Upload an.' );
flzags_csv_assert( ! str_contains( $template_source, 'Dry-Run' ), 'Die AG-Liste erwähnt weiterhin einen Dry-Run.' );
flzags_csv_assert( str_contains( $template_source, "\$ui->input('file'" ) && str_contains( $template_source, "'name'   => 'course-csv'" ), 'Die AG-Liste zeigt keinen eindeutigen CSV-Dateiupload an.' );
flzags_csv_assert( substr_count( $template_source, "array('name' => 'submit_csv')" ) === 1, 'Die AG-Liste zeigt mehr als eine CSV-Upload-Aktion an.' );
flzags_csv_assert( str_contains( $template_source, 'flz-ags-csv-report' ), 'Die AG-Liste zeigt keinen eigenen verständlichen Importbericht an.' );
flzags_csv_assert( str_contains( $template_source, 'Hinweise zum letzten CSV-Import' ), 'Der Importbericht besitzt keine verständliche Überschrift.' );
flzags_csv_assert( str_contains( $template_source, 'AG-Stammdaten herunterladen' ), 'Der Stammdaten-Download ist nicht verständlich beschriftet.' );
flzags_csv_assert( str_contains( $template_source, 'AG-Termine herunterladen' ), 'Der getrennte Termin-Download ist nicht verständlich beschriftet.' );
flzags_csv_assert( str_contains( $template_source, "'name' => 'school_year_mode'" ), 'Das Importformular bietet keine Wahl für den Umgang mit dem Schuljahr.' );
flzags_csv_assert( str_contains( $template_source, 'Schuljahre aus CSV behalten' ), 'Der Beibehalten-Modus ist nicht verständlich beschriftet.' );
flzags_csv_assert( str_contains( $template_source, 'Alle AGs in folgendes Schuljahr importieren' ), 'Der Zielschuljahr-Modus ist nicht verständlich beschriftet.' );

echo "OK: flz_ags course CSV roundtrip smoke test\n";
