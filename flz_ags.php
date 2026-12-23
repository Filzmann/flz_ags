<?php
/**
 * Plugin Name: FLZ AG-Verwaltung
 * Description: Verwaltung und Anmeldung für Arbeitsgemeinschaften mit Schuljahr, Vorschaubildern, wöchentlichen Slots, Klassenlogik, Demo-Setup sowie CSV-Import und -Export.
 * Version: 0.7.12
 * Author: Filzmann
 * License: GPLv2 or later
 * Text Domain: flz-ags
 * Requires at least: 6.5
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit;

// Vendored Shared-Libraries (flzlib_db_objects, flzlib_ui_components) aus lib/ laden,
// sofern nicht bereits eine andere Kopie aktiv ist. Self-contained: kein
// Requires-Plugins-Header nötig, die Slugs werden nie im Verzeichnis freigegeben.
require_once __DIR__ . '/lib/loader.php';

define('FLZAGS_VERSION', '0.7.12');
define('FLZAGS_DB_VERSION', '2.5.0');
define('FLZAGS_FILE', __FILE__);
define('FLZAGS_DIR', plugin_dir_path(__FILE__));
define('FLZAGS_URL', plugin_dir_url(FLZAGS_FILE));

require_once FLZAGS_DIR . 'includes/helpers.php';

const FLZAGS_MIN_DB_OBJECTS_VERSION = '2.1.0';
const FLZAGS_MIN_UI_COMPONENTS_VERSION = '0.2.0';

function flzags_dependencies_available(): bool
{
    return defined('FLZLIB_DB_OBJECTS_VERSION')
        && version_compare(FLZLIB_DB_OBJECTS_VERSION, FLZAGS_MIN_DB_OBJECTS_VERSION, '>=')
        && class_exists('flzlib_db_objects\\FlzlibDbObject')
        && defined('FLZLIB_UI_COMPONENTS_VERSION')
        && version_compare(FLZLIB_UI_COMPONENTS_VERSION, FLZAGS_MIN_UI_COMPONENTS_VERSION, '>=')
        && function_exists( 'flzlib_ui' );
}

function flzags_dependency_notice(): void
{
    add_action('admin_notices', static function (): void {
        echo wp_kses_post(
            flzags_notice(
                'FLZ AGs benötigt aktuelle, aktive Versionen von flzlib_db_objects und flzlib_ui_components. Die AG-Verwaltung wurde nicht gestartet.',
                'error'
            )
        );
    });
}

function flzags_bootstrap(): bool
{
    static $loaded = false;

    if ($loaded) {
        return true;
    }
    if (!flzags_dependencies_available()) {
        flzags_dependency_notice();
        return false;
    }

    require_once FLZAGS_DIR . 'includes/models/class-flzags-model.php';
    require_once FLZAGS_DIR . 'includes/models/class-flzags-course.php';
    require_once FLZAGS_DIR . 'includes/models/class-flzags-slot.php';
    require_once FLZAGS_DIR . 'includes/models/class-flzags-registration.php';
    require_once FLZAGS_DIR . 'includes/class-flzags-course-csv.php';
    require_once FLZAGS_DIR . 'includes/class-flzags-registration-csv.php';
    require_once FLZAGS_DIR . 'includes/privacy.php';
    require_once FLZAGS_DIR . 'includes/rest.php';
    require_once FLZAGS_DIR . 'activate-deactivate.php';
    require_once FLZAGS_DIR . 'backend/backend.php';
    require_once FLZAGS_DIR . 'frontend/frontend.php';
    require_once FLZAGS_DIR . 'includes/class-flzags.php';

    try {
        flzags_maybe_upgrade();
    } catch (Throwable $error) {
        flzags_log_error($error, 'Aktualisieren des AG-Datenbankschemas');
        add_action('admin_notices', static function (): void {
            echo wp_kses_post(
                flzags_notice(
                    'Die AG-Datenbank konnte nicht aktualisiert werden. Details stehen im Serverprotokoll.',
                    'error'
                )
            );
        });
        return false;
    }
    FLZAGS_Plugin::instance();
    $loaded = true;

    return true;
}

function flzags_activate_plugin(): void
{
    if (!flzags_bootstrap()) {
        wp_die(esc_html__('Aktivierung abgebrochen: Erforderliche FLZ-Plugins fehlen oder sind zu alt.', 'flz-ags'));
    }
    flzags_activate();
}

function flzags_deactivate_plugin(): void
{
    if (!function_exists('flzags_deactivate')) {
        require_once FLZAGS_DIR . 'activate-deactivate.php';
    }
    flzags_deactivate();
}

register_activation_hook(__FILE__, 'flzags_activate_plugin');
register_deactivation_hook(__FILE__, 'flzags_deactivate_plugin');
add_action('plugins_loaded', 'flzags_bootstrap', 20);

if (did_action('plugins_loaded')) {
    flzags_bootstrap();
}
