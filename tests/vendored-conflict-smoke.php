<?php
// Vendored-Konflikt: Doppeltes Laden der vendored Kopien (simuliert zwei aktive
// Fachplugins mit eigener Kopie bzw. Standalone-Plugin plus vendored Kopie)
// darf nicht fatal kollidieren.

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

$lib = dirname( __DIR__ ) . '/lib';
$db = $lib . '/flz_db_objects/flz_db_objects.php';
$ui = $lib . '/flz_ui_components/flz_ui_components.php';

require $db;
require $ui;
require $db; // zweite Kopie (anderer Pfad im echten Szenario)
require $ui;

$failures = array();

if ( ! class_exists( 'flzlib_db_objects\\FlzlibDbObject', false ) || ! class_exists( 'FlzlibPerson', false ) ) {
	$failures[] = 'DB-Klassen fehlen nach Doppel-Include.';
}
if ( ! function_exists( 'flzlib_db_objects_csv_safe_cell' ) ) {
	$failures[] = 'DB-Funktionen fehlen nach Doppel-Include.';
}
if ( ! class_exists( 'Flzlib_Ui_Components_Renderer', false ) || ! function_exists( 'flzlib_ui' ) ) {
	$failures[] = 'UI-Vertrag fehlt nach Doppel-Include.';
}

if ( $failures ) {
	throw new RuntimeException( implode( ' ', $failures ) );
}

echo "OK: flz_ags vendored conflict smoke test\n";
