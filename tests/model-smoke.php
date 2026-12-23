<?php

function wp_generate_uuid4(): string { return '550e8400-e29b-41d4-a716-446655440000'; }
function esc_sql( $value ) { return $value; }

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/tmp/' );
define( 'OBJECT', 'OBJECT' );

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

function flzags_status_labels(): array {
	return array(
		'active' => 'aktiv',
		'withdrawn' => 'widerrufen',
	);
}

require_once dirname( __DIR__, 2 ) . '/flz_db_objects/FlzDbObject.php';
require_once dirname( __DIR__ ) . '/includes/models/class-flzags-model.php';
require_once dirname( __DIR__ ) . '/includes/models/class-flzags-course.php';
require_once dirname( __DIR__ ) . '/includes/models/class-flzags-slot.php';
require_once dirname( __DIR__ ) . '/includes/models/class-flzags-registration.php';

final class FlzagsFakeWpdb {
	public string $prefix = 'wp_';
	public string $last_error = '';
	public int $insert_id = 0;
	public array $results = array();
	public string $last_query = '';

	public function prepare( string $query, ...$values ): string {
		// esc_sql-Stub für die geladene flz_db_objects-Kopie.

		return $query;
	}

	public function get_results( string $query, string $output = OBJECT ): array {
		$this->last_query = $query;
		return $this->results;
	}

	public function query( string $query ): int {
		$this->last_query = $query;
		return 1;
	}

	public function insert( string $table, array $data ): int {
		$this->last_query = 'INSERT ' . $table;
		$this->insert_id = 23;
		return 1;
	}

	public function update( string $table, array $data, array $where ): int {
		$this->last_query = 'UPDATE ' . $table;
		return 1;
	}
}

function flzags_test_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'Test fehlgeschlagen: ' . $message );
	}
}

function flzags_test_table_name( string $class_name ): string {
	$method = new ReflectionMethod( $class_name, 'table_name' );
	$method->setAccessible( true );
	return $method->invoke( null );
}

$wpdb = new FlzagsFakeWpdb();
$GLOBALS['wpdb'] = $wpdb;

flzags_test_check(
	flzags_test_table_name( FLZAGS_Course::class ) === 'wp_flzags_courses',
	'Der Tabellenname des AG-Modells wird nicht vom Modellnamen abgeleitet.'
);
flzags_test_check(
	flzags_test_table_name( FLZAGS_Slot::class ) === 'wp_flzags_slots',
	'Der Tabellenname des Terminmodells wird nicht vom Modellnamen abgeleitet.'
);
flzags_test_check(
	flzags_test_table_name( FLZAGS_Registration::class ) === 'wp_flzags_registrations',
	'Der Tabellenname des Anmeldungsmodells wird nicht vom Modellnamen abgeleitet.'
);

$wpdb->results = array(
	(object) array(
		'id' => '5',
		'school_year' => '2026/2027',
		'title' => 'Test-AG',
		'slug' => 'test-ag',
		'created_at' => '2026-06-24 12:00:00',
		'updated_at' => '2026-06-24 12:00:00',
	),
);
$courses = FLZAGS_Course::find_for_school_year( '2026/2027' );
flzags_test_check(
	count( $courses ) === 1 && $courses[0] instanceof FLZAGS_Course && $courses[0]->title === 'Test-AG',
	'Die AG-Abfrage wurde nicht als Modell hydriert.'
);
flzags_test_check(
	str_contains( $wpdb->last_query, 'FROM wp_flzags_courses' ),
	'Die AG-Abfrage verwendet nicht die abgeleitete Tabelle.'
);

$wpdb->results = array(
	(object) array( 'school_year' => '2026/2027' ),
	(object) array( 'school_year' => '2025/2026' ),
);
$school_years = FLZAGS_Course::find_school_years();
flzags_test_check(
	array( '2026/2027', '2025/2026' ) === $school_years,
	'Die vorhandenen Schuljahre werden nicht als skalare Liste geliefert.'
);
flzags_test_check(
	str_contains( $wpdb->last_query, 'SELECT DISTINCT school_year' )
	&& str_contains( $wpdb->last_query, 'ORDER BY school_year DESC' ),
	'Die Schuljahrliste wird nicht dedupliziert und absteigend sortiert.'
);

$wpdb->results = array();
FLZAGS_Slot::find_public_for_school_year( '2026/2027' );
flzags_test_check(
	str_contains( $wpdb->last_query, 'FROM wp_flzags_slots' )
	&& str_contains( $wpdb->last_query, 'INNER JOIN wp_flzags_courses' ),
	'Die öffentliche Terminabfrage verwendet nicht die abgeleiteten Tabellen.'
);

$course = new FLZAGS_Course(
	array(
		'school_year' => '2026/2027',
		'title' => 'Neue AG',
		'slug' => 'neue-ag',
		'created_at' => '2026-06-24 12:00:00',
		'updated_at' => '2026-06-24 12:00:00',
	)
);
$course->save();
flzags_test_check( $course->id === 23, 'Das AG-Modell hat die Insert-ID nicht übernommen.' );
flzags_test_check( $wpdb->last_query === 'INSERT wp_flzags_courses', 'Das AG-Modell speichert in die falsche Tabelle (ungequotet an wpdb, damit wpdb backticken kann).' );

echo "OK: flz_ags model smoke test\n";
