<?php
// Vendored-Loader: Ohne aktive Fremdkopie lädt lib/loader.php beide
// Shared-Libraries aus lib/ und setzt die EMBEDDED-Sentinel.

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/tmp/' );

function register_activation_hook(): void {}
function register_deactivation_hook(): void {}
function add_action(): void {}
function add_filter(): void {}
function plugin_dir_path( string $file ): string {
	return dirname( $file ) . '/';
}
function plugin_dir_url( string $file ): string {
	return 'https://example.test/plugins/' . basename( dirname( $file ) ) . '/';
}

function plugins_url( string $path = '', string $plugin = '' ): string {
	$base = 'https://example.test/plugins/';
	if ( '' !== $plugin ) {
		$base .= basename( dirname( $plugin ) ) . '/';
	}
	return $base . ltrim( $path, '/' );
}

require dirname( __DIR__ ) . '/lib/loader.php';

$failures = array();

if ( ! defined( 'FLZ_DB_OBJECTS_EMBEDDED' ) || true !== FLZ_DB_OBJECTS_EMBEDDED ) {
	$failures[] = 'FLZ_DB_OBJECTS_EMBEDDED wurde nicht gesetzt.';
}
if ( ! defined( 'FLZ_UI_COMPONENTS_EMBEDDED' ) || true !== FLZ_UI_COMPONENTS_EMBEDDED ) {
	$failures[] = 'FLZ_UI_COMPONENTS_EMBEDDED wurde nicht gesetzt.';
}
if ( ! defined( 'FLZ_DB_OBJECTS_VERSION' ) || ! class_exists( 'flz_db_objects\\FlzDbObject', false ) ) {
	$failures[] = 'Vendored flz_db_objects wurde nicht geladen.';
}
if ( ! function_exists( 'flz_db_objects_csv_safe_cell' ) ) {
	$failures[] = 'Vendored DB-Helper-Funktion fehlt.';
}
if ( ! defined( 'FLZ_UI_COMPONENTS_VERSION' ) || ! function_exists( 'flz_ui' ) || ! class_exists( 'Flz_Ui_Components_Renderer', false ) ) {
	$failures[] = 'Vendored flz_ui_components wurde nicht geladen.';
}

if ( FLZ_UI_COMPONENTS_URL !== 'https://example.test/plugins/flz_ags/lib/flz_ui_components/' ) {
	$failures[] = 'FLZ_UI_COMPONENTS_URL zeigt nicht auf die vendored Kopie im eigenen Plugin.';
}

// Regression: Der Loader darf den Consumer-Slug nicht hartkodieren — auf
// wordpress.org liegt das Plugin unter dem Hyphen-Slug (flz-ags).
$loader_src = file_get_contents( dirname( __DIR__ ) . '/lib/loader.php' );
if ( false === strpos( (string) $loader_src, 'basename( dirname( __DIR__ ) )' ) ) {
	$failures[] = 'Loader hartkodiert den Consumer-Slug — Asset-URLs brechen unter dem Hyphen-Slug auf wordpress.org.';
}

if ( $failures ) {
	throw new RuntimeException( implode( ' ', $failures ) );
}

echo "OK: flz_ags vendored loader smoke test\n";
