<?php
/**
 * Vendored Shared-Libraries dieses Fachplugins.
 *
 * Lädt flz_db_objects und flz_ui_components aus lib/, sofern nicht bereits eine
 * andere Kopie aktiv ist (Standalone-Plugin oder anderes Fachplugin). Die
 * Bibliotheken sind dual-use und deklarieren nur beim ersten Laden Klassen,
 * Funktionen und Hooks. Kanonische Quellen: repositories/flz_db_objects und
 * repositories/flz_ui_components. Dieser Inhalt wird ausschließlich durch
 * scripts/sync-vendored-libs regeneriert — nicht manuell editieren.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'FLZ_DB_OBJECTS_VERSION' ) ) {
	define( 'FLZ_DB_OBJECTS_EMBEDDED', true );
	require_once __DIR__ . '/flz_db_objects/flz_db_objects.php';
}

if ( ! defined( 'FLZ_UI_COMPONENTS_VERSION' ) ) {
	define( 'FLZ_UI_COMPONENTS_EMBEDDED', true );
	require_once __DIR__ . '/flz_ui_components/flz_ui_components.php';
}
