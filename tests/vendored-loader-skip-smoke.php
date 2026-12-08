<?php
// Vendored-Loader (Skip): Ist bereits eine Kopie aktiv (Sentinel gesetzt), lädt
// lib/loader.php keine zweite Kopie — so kollidieren Standalone-Plugin und
// vendored Kopien nicht.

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

// Sentinel: Standalone-Plugin (oder anderes Fachplugin) war zuerst aktiv.
define( 'FLZ_DB_OBJECTS_VERSION', '2.1.0' );
define( 'FLZ_UI_COMPONENTS_VERSION', '0.2.1-rc.3' );

require dirname( __DIR__ ) . '/lib/loader.php';

$failures = array();

if ( defined( 'FLZ_DB_OBJECTS_EMBEDDED' ) || defined( 'FLZ_UI_COMPONENTS_EMBEDDED' ) ) {
	$failures[] = 'EMBEDDED-Sentinel wurde gesetzt, obwohl bereits eine Kopie aktiv ist.';
}
if ( class_exists( 'flz_db_objects\\FlzDbObject', false ) ) {
	$failures[] = 'Vendored flz_db_objects wurde trotz aktivem Sentinel geladen.';
}
if ( function_exists( 'flz_ui' ) ) {
	$failures[] = 'Vendored flz_ui_components wurde trotz aktivem Sentinel geladen.';
}
if ( '2.1.0' !== FLZ_DB_OBJECTS_VERSION || '0.2.1-rc.3' !== FLZ_UI_COMPONENTS_VERSION ) {
	$failures[] = 'Versions-Konstanten wurden überschrieben.';
}

if ( $failures ) {
	throw new RuntimeException( implode( ' ', $failures ) );
}

echo "OK: flz_ags vendored loader skip smoke test\n";
