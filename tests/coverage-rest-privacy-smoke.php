<?php
/**
 * Coverage-Smoke für REST-Route und Privacy-Exporter/Eraser (includes/rest.php, includes/privacy.php).
 *
 * @package Flzags
 */

namespace {
	if ( PHP_SAPI !== 'cli' ) {
		http_response_code( 404 );
		exit;
	}

	define( 'ABSPATH', '/tmp/' );

	function add_action( ...$args ): void {}
	function add_filter( ...$args ): void {}
	function register_rest_route( ...$args ): void {}
	function __return_true(): bool {
		return true;
	}
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
	function get_option( string $name, $default = false ) {
		return 'flzags_current_school_year' === $name ? '2026/2027' : $default;
	}
	function rest_ensure_response( $data ) {
		return new WP_REST_Response( $data );
	}
	function is_email( string $email ): bool {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
	function sanitize_text_field( string $value ): string {
		return trim( preg_replace( '/<[^>]*>/', '', $value ) );
	}
	function flzags_log_error( Throwable $e, string $context ): void {}

	class WP_REST_Request {
		private array $params;
		public function __construct( array $params = array() ) {
			$this->params = $params;
		}
		public function get_param( string $key ) {
			return $this->params[ $key ] ?? null;
		}
	}
	class WP_REST_Response {
		public $data;
		public function __construct( $data ) {
			$this->data = $data;
		}
	}

	class FLZAGS_Course {
		public static array $courses = array();
		public static function find_for_school_year( string $year, bool $public_only ): array {
			return self::$courses;
		}
	}
	class FLZAGS_Slot {
		public static array $slots = array();
		public static function get_all_by( array $where, string $orderby = '', string $order = 'ASC' ): array {
			return self::$slots;
		}
	}
	class FLZAGS_Registration {
		public static array $by_email = array();
		public static array $counts = array();
		public int $id = 0;
		public string $school_year = '';
		public string $class_name = '';
		public string $student_first_name = '';
		public string $student_last_name = '';
		public string $student_email = '';
		public string $status = '';
		public string $created_at = '';
		public ?string $withdrawn_at = null;
		public static function count_by( array $criteria ): int {
			return self::$counts[ (int) ( $criteria['slot_id'] ?? 0 ) ] ?? 0;
		}
		public static function find_by_email( string $email ): array {
			return self::$by_email[ $email ] ?? array();
		}
		public function delete(): int {
			return 1;
		}
	}
	class FLZAGS_Model {
		public static function transaction( callable $fn, string $context ): int {
			return $fn();
		}
	}

	require_once dirname( __DIR__ ) . '/includes/rest.php';
	require_once dirname( __DIR__ ) . '/includes/privacy.php';

	// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	$fail = static function ( string $msg ): void {
		throw new \RuntimeException( $msg );
	};

	// REST: Route registrieren und Kursliste ausspielen.
	flzags_register_rest_routes();
	FLZAGS_Course::$courses = array(
		(object) array(
			'id' => 7, 'title' => 'Robotik', 'slug' => 'robotik', 'school_year' => '2026/2027',
			'category' => 'MINT', 'short_description' => 'Bauen', 'image_url' => '', 'allowed_grades' => '7,8',
			'registration_open' => 1,
		),
	);
	FLZAGS_Slot::$slots        = array( (object) array( 'id' => 3, 'weekday' => 1, 'start_time' => '08:00:00', 'end_time' => '09:30:00', 'room' => 'R1', 'max_participants' => 12 ) );
	FLZAGS_Registration::$counts = array( 3 => 4 );
	$response = flzags_rest_courses( new WP_REST_Request( array( 'school_year' => '2026/2027' ) ) );
	$response instanceof WP_REST_Response || $fail( 'rest response' );
	1 === count( $response->data ) && 'Robotik' === $response->data[0]['title'] || $fail( 'rest course' );
	4 === $response->data[0]['slots'][0]['reserved'] && 12 === $response->data[0]['slots'][0]['max_participants'] || $fail( 'rest slot' );
	// Ohne Param: Fallback auf Option.
	$response2 = flzags_rest_courses( new WP_REST_Request( array() ) );
	1 === count( $response2->data ) || $fail( 'rest fallback option' );

	// Privacy: Exporter registrieren und ausführen.
	$exporters = flzags_register_privacy_exporter( array() );
	isset( $exporters['flz-ags'] ) && 'flzags_privacy_exporter' === $exporters['flz-ags']['callback'] || $fail( 'exporter registriert' );
	$erasers = flzags_register_privacy_eraser( array() );
	isset( $erasers['flz-ags'] ) || $fail( 'eraser registriert' );

	$empty = flzags_privacy_exporter( 'kaputt' );
	array() === $empty['data'] && true === $empty['done'] || $fail( 'exporter invalid mail' );
	$page2 = flzags_privacy_exporter( 'a@b.de', 2 );
	array() === $page2['data'] || $fail( 'exporter page>1' );

	$reg = new FLZAGS_Registration();
	$reg->id = 5;
	$reg->school_year = '2026/2027';
	$reg->class_name = '7a';
	$reg->student_first_name = 'Lia';
	$reg->student_last_name = 'Kinz';
	$reg->student_email = 'lia@example.org';
	$reg->status = 'active';
	$reg->created_at = '2026-12-01 10:00:00';
	FLZAGS_Registration::$by_email = array( 'lia@example.org' => array( $reg ) );
	$exported = flzags_privacy_exporter( 'lia@example.org' );
	1 === count( $exported['data'] ) && 'flz-ags-registration-5' === $exported['data'][0]['item_id'] || $fail( 'exporter daten' );

	// Eraser: löscht gefundene Anmeldung.
	$erased = flzags_privacy_eraser( 'lia@example.org' );
	true === $erased['items_removed'] && false === $erased['items_retained'] && true === $erased['done'] || $fail( 'eraser entfernt' );
	$erased_invalid = flzags_privacy_eraser( 'kaputt' );
	false === $erased_invalid['items_removed'] || $fail( 'eraser invalid mail' );

	echo "OK: coverage-rest-privacy-smoke\n";
}
