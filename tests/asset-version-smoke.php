<?php

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/tmp/' );
define( 'FLZAGS_VERSION', '0.7.0' );
define( 'FLZAGS_DIR', dirname( __DIR__ ) . '/' );

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

require_once dirname( __DIR__ ) . '/includes/helpers.php';

if ( ! function_exists( 'flzags_asset_version' ) ) {
	throw new RuntimeException( 'Eine inhaltsabhängige Asset-Version fehlt; Browser können veraltetes JavaScript weiterverwenden.' );
}

$admin_version    = flzags_asset_version( 'assets/js/flz-ags-admin.js' );
$frontend_version = flzags_asset_version( 'assets/js/flz-ags.js' );
$missing_version  = flzags_asset_version( 'assets/js/fehlt.js' );

if ( ! str_starts_with( $admin_version, FLZAGS_VERSION . '-' ) || $admin_version === $frontend_version ) {
	throw new RuntimeException( 'Asset-Versionen bilden den jeweiligen Dateiinhalt nicht deterministisch ab.' );
}

if ( FLZAGS_VERSION !== $missing_version ) {
	throw new RuntimeException( 'Bei einem fehlenden Asset greift die Versionierung nicht sicher auf die Plugin-Version zurück.' );
}

$plugin_source = implode("
", array_map('file_get_contents', array_merge(glob(dirname(__DIR__) . '/includes/class-flzags.php'), (function () { $f = array_merge(array_merge(array(dirname(__DIR__) . '/includes/class-flzags-mailer.php', dirname(__DIR__) . '/includes/class-flzags-mail-cron.php', dirname(__DIR__) . '/includes/class-flzags-csv.php'), array(dirname(__DIR__) . '/backend/class-flzags-backend.php'), array(dirname(__DIR__) . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));
if (
	false === $plugin_source
	|| ! str_contains( $plugin_source, "flzags_asset_version('assets/js/flz-ags-admin.js')" )
	|| ! str_contains( $plugin_source, "flzags_asset_version('assets/css/flz-ags.css')" )
) {
	throw new RuntimeException( 'Admin-Script und Stylesheet verwenden die inhaltsabhängige Asset-Version nicht.' );
}

$main_source = (string) file_get_contents( dirname( __DIR__ ) . '/flz_ags.php' );
if ( ! str_contains( $main_source, "plugin_dir_url(FLZAGS_FILE)" ) && ! str_contains( $main_source, "plugins_url( '', FLZAGS_FILE )" ) ) {
	throw new RuntimeException( 'FLZAGS_URL muss an der Hauptdatei verankert sein (plugin_dir_url(FLZAGS_FILE)) — sonst 404 unter dem Hyphen-Slug flz-ags.' );
}

echo "OK: flz_ags asset version smoke test\n";
