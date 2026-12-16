<?php
// Dependency-Contract: Das Fachplugin ist self-contained. Die Shared-Libraries
// werden als vendored Kopien aus lib/ geladen; "Requires Plugins" darf nicht
// mehr vorkommen (die Slugs werden nie im wordpress.org-Verzeichnis freigegeben).

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
$root = dirname( __DIR__ );
$source = file_get_contents( $root . '/flz_ags.php' );
$readme = file_get_contents( $root . '/readme.txt' );
$vendored_db = $root . '/lib/flz_db_objects/flz_db_objects.php';
$vendored_db_source = is_file( $vendored_db ) ? file_get_contents( $vendored_db ) : false;

if ( false === $source || false === $readme ) {
	throw new RuntimeException( 'Plugin-Bootstrap oder readme.txt konnte nicht gelesen werden.' );
}

$checks = array(
	array( ! str_contains( $source, 'WP_PLUGIN_DIR' ), 'Das Plugin lädt noch Dateien aus einem Nachbar-Plugin.' ),
	array( ! str_contains( $source, 'Requires Plugins' ), 'Der Header "Requires Plugins" verweist auf nie freigegebene Verzeichnis-Slugs.' ),
	array( ! str_contains( $readme, 'Requires Plugins' ), 'readme.txt enthält noch "Requires Plugins".' ),
	array( str_contains( $source, "require_once __DIR__ . '/lib/loader.php'" ), 'Der vendored Loader lib/loader.php wird nicht geladen.' ),
	array( str_contains( $source, "add_action('plugins_loaded'" ), 'Der Bootstrap wartet nicht auf plugins_loaded.' ),
	array( str_contains( $source, 'FLZLIB_DB_OBJECTS_VERSION' ), 'Die DB-Mindestversion wird nicht geprüft.' ),
	array( str_contains( $source, 'FLZLIB_UI_COMPONENTS_VERSION' ), 'Die UI-Mindestversion wird nicht geprüft.' ),
	array( is_file( $root . '/lib/flz_db_objects/flz_db_objects.php' ), 'Vendored Kopie lib/flz_db_objects/flz_db_objects.php fehlt.' ),
	array( is_file( $root . '/lib/flz_ui_components/flz_ui_components.php' ), 'Vendored Kopie lib/flz_ui_components/flz_ui_components.php fehlt.' ),
	array( is_file( $root . '/lib/SYNC-MANIFEST.tsv' ), 'Sync-Manifest lib/SYNC-MANIFEST.tsv fehlt.' ),
	array( is_string( $vendored_db_source ) && ! str_contains( $vendored_db_source, 'Plugin Name' ), 'Vendored Main File enthält noch einen Plugin-Header.' ),
);

foreach ( $checks as list( $passed, $message ) ) {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}
}

echo "OK: flz_ags dependency contract smoke test\n";
