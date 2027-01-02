<?php
/**
 * Coverage-Smoke für kleine inkludierte Templates (templates/).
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
	function esc_html( string $v ): string {
		return htmlspecialchars( $v, ENT_QUOTES );
	}
	function esc_attr( string $v ): string {
		return htmlspecialchars( $v, ENT_QUOTES );
	}
	function esc_url( string $url ): string {
		return $url;
	}
	function wp_kses( string $html, array $allowed ): string {
		return $html;
	}
	function get_option( string $name, $default = false ) {
		return $default;
	}
	function absint( $v ): int {
		return abs( (int) $v );
	}
	function get_post_type( int $id ): string {
		return 0 === $id ? '' : 'page';
	}
	function get_permalink( int $id ) {
		return $id > 0 ? 'https://example.org/ag/' : false;
	}
	function flzlib_ui_components_kses_allowed_html(): array {
		return array( 'div' => array( 'class' => true ) );
	}
	function flzlib_ui_format_datetime( string $a, string $b ): string {
		return $b;
	}
	class FlzagsUiStub {
		public function card( array $args ): string {
			return '<div class="card">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</div>';
		}
		public function field( array $args ): string {
			return '<select name="' . esc_attr( (string) $args['name'] ) . '"></select>';
		}
		public function input( string $type, array $args ): string {
			return '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( (string) $args['name'] ) . '">';
		}
		public function notice( string $msg, string $type = 'success' ): string {
			return '<p>' . esc_html( $msg ) . '</p>';
		}
	}
	function flzlib_ui(): FlzagsUiStub {
		return new FlzagsUiStub();
	}

	require_once dirname( __DIR__ ) . '/includes/helpers.php';

	// Exception-Texte sind interne Testdaten; HTML-Escaping erfolgt nicht in Tests.
	// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	$fail = static function ( string $msg ): void {
		throw new \RuntimeException( $msg );
	};
	$render = static function ( string $template, array $vars ) use ( $fail ): string {
		$file = dirname( __DIR__ ) . '/templates/' . $template;
		extract( $vars, EXTR_SKIP );
		ob_start();
		include $file;
		$out = (string) ob_get_clean();
		'' === $out && $fail( 'template leer: ' . $template );
		return $out;
	};

	$out = $render( 'admin-page-open.php', array( 'flzags_page_title' => 'AGs', 'flzags_notices' => array( '<p>hi</p>' ) ) );
	str_contains( $out, 'AGs' ) || $fail( 'page-open' );
	$render( 'admin-page-close.php', array() );

	$out = $render( 'admin-leader-registrations.php', array( 'courses' => array(), 'registrations' => array(), 'empty_message' => 'leer' ) );
	str_contains( $out, 'keine AGs zugeordnet' ) || $fail( 'leader empty' );
	$course = (object) array( 'title' => 'Robotik' );
	$out = $render( 'admin-leader-registrations.php', array( 'courses' => array( $course ), 'registrations' => array(), 'empty_message' => 'leer' ) );
	str_contains( $out, 'Robotik' ) || $fail( 'leader course' );

	$card_args = array( 'title' => 'Robotik', 'class' => 'c', 'attrs' => array() );
	$out = $render( 'frontend-course-card.php', array(
		'card_args' => $card_args,
		'filter_attrs' => array( 'data-weekdays' => '1', 'data-full' => '0' ),
		'registration_panel_html' => '',
	) );
	str_contains( $out, 'data-weekdays="1"' ) && str_contains( $out, 'Robotik' ) || $fail( 'course-card' );

	$out = $render( 'frontend-filters.php', array( 'include_classes' => false, 'courses' => array( (object) array( 'leader_name' => 'Meier', 'category' => 'MINT' ) ) ) );
	str_contains( $out, 'class_filter' ) && str_contains( $out, 'leader_filter' ) || $fail( 'filters list' );
	$out = $render( 'frontend-filters.php', array( 'include_classes' => true, 'courses' => array() ) );
	str_contains( $out, 'class_name' ) || $fail( 'filters classes' );

	echo "OK: coverage-templates-smoke\n";
}
