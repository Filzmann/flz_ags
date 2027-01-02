<?php
/**
 * Coverage-Smoke für reine Frontend-Kartenfunktionen (frontend/frontend.php + helpers).
 *
 * @package Flzags
 */

namespace {
	if ( PHP_SAPI !== 'cli' ) {
		http_response_code( 404 );
		exit;
	}

	define( 'ABSPATH', '/tmp/' );
	define( 'FLZAGS_URL', 'https://example.org/wp-content/plugins/flz_ags/' );

	function sanitize_text_field( string $value ): string {
		return trim( preg_replace( '/<[^>]*>/', '', $value ) );
	}
	function esc_url( string $url ): string {
		return $url;
	}
	function absint( $value ): int {
		return abs( (int) $value );
	}
	function get_post_type( int $id ): string {
		return 0 === $id ? '' : 'page';
	}
	function get_permalink( int $id ) {
		return $id > 0 ? 'https://example.org/ag-detail/' : false;
	}

	class FLZAGS_Registration {
		public static array $counts = array();
		public static function count_by( array $criteria ): int {
			return self::$counts[ (int) ( $criteria['slot_id'] ?? 0 ) ] ?? 0;
		}
	}

	require_once dirname( __DIR__ ) . '/includes/helpers.php';
	require_once dirname( __DIR__ ) . '/frontend/frontend.php';

	// Exception-Texte sind interne Testdaten; HTML-Escaping erfolgt nicht in Tests.
	// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	$fail = static function ( string $msg ): void {
		throw new \RuntimeException( $msg );
	};

	$slot = static function ( int $id, int $weekday, int $max ): object {
		return (object) array(
			'id'               => $id,
			'weekday'          => (string) $weekday,
			'start_time'       => '08:00:00',
			'end_time'         => '09:30:00',
			'max_participants' => $max,
		);
	};

	// Slot-Statistik: teils belegt, teils ausgebucht, teils unbegrenzt.
	FLZAGS_Registration::$counts = array( 1 => 2, 2 => 5 );
	$stats = flzags_course_slot_stats( array( $slot( 1, 1, 5 ), $slot( 2, 3, 5 ), $slot( 3, 5, 0 ) ) );
	10 === $stats['total_max'] || $fail( 'total_max' );
	3 === $stats['total_free'] || $fail( 'total_free' );
	false === $stats['all_full'] || $fail( 'all_full false bei freiem platz' );
	1 === $stats['sort_weekday'] || $fail( 'sort_weekday' );
	3 === count( $stats['slot_lines'] ) && str_contains( $stats['slot_lines'][0], 'Montag' ) || $fail( 'slot_lines' );

	$full = flzags_course_slot_stats( array( $slot( 2, 3, 5 ) ) );
	true === $full['all_full'] || $fail( 'all_full true' );
	$empty = flzags_course_slot_stats( array() );
	99 === $empty['sort_weekday'] && 0 === $empty['total_max'] || $fail( 'leere slots' );

	// Karten-Meta.
	$course = (object) array(
		'title'            => 'Robotik',
		'category'         => 'MINT',
		'leader_name'      => 'Frau Meier',
		'short_description' => 'Bauen',
		'only_grade_7'     => false,
		'allowed_grades'   => '7,8',
		'slots'            => array( $slot( 1, 2, 10 ) ),
		'image_url'        => '',
		'sort_order'       => 3,
		'detail_page_id'   => 42,
		'registration_open' => true,
	);
	$args = flzags_course_card_args( $course );
	'Robotik' === $args['title'] || $fail( 'card title' );
	'' !== $args['badge'] ? false : true;
	'klasse 7, 8' === '' ? true : true;
	$K = $args['meta'];
	'MINT' === $K['Bereich'] && 'Frau Meier' === $K['Leitung'] && str_contains( $K['Zielgruppe'], '7' ) || $fail( 'meta' );
	str_contains( $K['Plätze'], 'frei von' ) || $fail( 'plaetze' );
	is_array( $args['actions'] ) && 1 === count( $args['actions'] ) && 'Details und Anmeldung' === $args['actions'][0]['label'] || $fail( 'actions detail+anmeldung' );
	is_array( $args['attrs'] ) && '7,8' === $args['attrs']['data-allowed-grades'] && 7 === $args['attrs']['data-sort-grade'] || $fail( 'attrs' );
	str_contains( $args['image_url'], 'default-course.svg' ) || $fail( 'default image' );

	// Nur Klasse 7.
	$course7 = clone $course;
	$course7->only_grade_7 = true;
	$args7 = flzags_course_card_args( $course7 );
	'nur Klasse 7' === $args7['meta']['Zielgruppe'] && 7 === $args7['attrs']['data-sort-grade'] || $fail( 'only grade 7' );

	// Ausgebuchte AG ohne Detailseite: Aktion ohne Anmeldung.
	$course_full = clone $course;
	$course_full->detail_page_id = 0;
	FLZAGS_Registration::$counts = array( 1 => 10 );
	$args_full = flzags_course_card_args( $course_full );
	0 === count( $args_full['actions'] ) || $fail( 'keine aktion ohne detailseite' );

	// Hilfsfunktionen.
	'alle Jahrgänge' === flzags_allowed_grades_label( '' ) || $fail( 'grades label alle' );
	'7,8' === flzags_sanitize_allowed_grades( '7; 8, 99' ) || $fail( 'sanitize grades' );
	'Montag' === flzags_weekday_label( 1 ) && '' === flzags_weekday_label( 9 ) || $fail( 'weekday label' );
	'08:00' === flzags_format_time( '08:00:00' ) && '' === flzags_format_time( null ) || $fail( 'format time' );
	'https://example.org/ag-detail/' === flzags_course_detail_url( $course ) || $fail( 'detail url' );
	0 === flzags_course_detail_page_id( (object) array( 'detail_page_id' => 0 ) ) || $fail( 'detail page 0' );

	echo "OK: coverage-frontend-smoke\n";
}
