<?php

defined('ABSPATH') || exit;

function flzags_has_active_registration_conflict(Throwable $error): bool
{
    $current = $error;
    do {
        $message = strtolower($current->getMessage());
        if (str_contains($message, 'active_student_key') || str_contains($message, 'duplicate entry')) {
            return true;
        }
        $current = $current->getPrevious();
    } while ($current instanceof Throwable);

    return false;
}

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

require_once dirname(__DIR__) . '/backend/class-flzags-backend.php';
require_once dirname(__DIR__) . '/frontend/class-flzags-frontend.php';
require_once __DIR__ . '/class-flzags-mailer.php';
require_once __DIR__ . '/class-flzags-mail-cron.php';
require_once __DIR__ . '/class-flzags-csv.php';

/**
 * Schlanker Koordinator: verdrahtet die fachlichen Klassen an die WordPress-Hooks.
 *
 * Die Aufgaben sind aufgeteilt in FLZAGS_Backend (Admin-Seiten und -Handler),
 * FLZAGS_Frontend (Shortcodes und öffentliches Anmeldeformular), FLZAGS_Mailer /
 * FLZAGS_Mail_Cron (Mailversand und Cron) sowie FLZAGS_Csv (CSV-Import/Export).
 */
class FLZAGS_Plugin
{
    private static ?FLZAGS_Plugin $instance = null;

    private FLZAGS_Backend $backend;
    private FLZAGS_Frontend $frontend;
    private FLZAGS_Mailer $mailer;
    private FLZAGS_Mail_Cron $mail_cron;
    private FLZAGS_Csv $csv;

    public static function instance(): FLZAGS_Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        $this->backend   = new FLZAGS_Backend();
        $this->mailer    = new FLZAGS_Mailer();
        $this->frontend  = new FLZAGS_Frontend($this->backend, $this->mailer);
        $this->mail_cron = new FLZAGS_Mail_Cron($this->mailer);
        $this->csv       = new FLZAGS_Csv($this->backend);

        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_post_flzags_save_course', array($this->backend, 'handle_save_course'));
        add_action('admin_post_flzags_quick_edit_course', array($this->backend, 'handle_quick_edit_course'));
        add_action('admin_post_flzags_save_settings', array($this->backend, 'handle_save_settings'));
        add_action('admin_post_flzags_update_registration', array($this->backend, 'handle_update_registration'));
        add_action('admin_post_flzags_confirm_registration', array($this->backend, 'handle_confirm_registration'));
        add_action('admin_post_flzags_bulk_registration', array($this->backend, 'handle_bulk_registration'));
        add_action('admin_post_flzags_export_csv', array($this->csv, 'handle_export_csv'));
        add_action('admin_post_flzags_import_registrations_csv', array($this->csv, 'handle_import_registrations_csv'));
        add_action('admin_post_flzags_delete_old_registrations', array($this->mail_cron, 'handle_delete_old_registrations'));
        add_action('admin_post_flzags_clear_mock_mail_capture', array($this->backend, 'handle_clear_mock_mail_capture'));
        add_action('admin_post_flzags_export_courses_csv', array($this->csv, 'handle_export_courses_csv'));
        add_action('admin_post_flzags_export_slots_csv', array($this->csv, 'handle_export_slots_csv'));
        add_action('admin_post_flzags_import_courses_csv', array($this->csv, 'handle_import_courses_csv'));
        add_action('admin_post_flzags_install_demo', array($this->backend, 'handle_install_demo'));
        add_action('wp_ajax_flzags_search_detail_pages', array($this->backend, 'ajax_search_detail_pages'));
        add_action('wp_ajax_flzags_create_detail_page', array($this->backend, 'ajax_create_detail_page'));

        add_shortcode('flzags_liste', array($this->frontend, 'shortcode_list'));
        add_shortcode('flzags_anmeldung', array($this->frontend, 'shortcode_registration'));

        add_action('init', array($this, 'register_blocks'));
        add_action('init', array($this->mail_cron, 'handle_registration_activation'));
        add_filter('the_content', array($this->frontend, 'append_registration_to_detail_page'));
        add_action('wp_enqueue_scripts', array($this, 'register_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'register_admin_assets'));
        add_action('flzags_daily_registration_cleanup', array($this->mail_cron, 'handle_scheduled_registration_cleanup'));
        add_action('flzags_hourly_unconfirmed_registration_release', array($this->mail_cron, 'handle_scheduled_unconfirmed_registration_release'));
    }

    public function backend(): FLZAGS_Backend
    {
        return $this->backend;
    }

    public function frontend(): FLZAGS_Frontend
    {
        return $this->frontend;
    }

    public function mailer(): FLZAGS_Mailer
    {
        return $this->mailer;
    }

    public function mail_cron(): FLZAGS_Mail_Cron
    {
        return $this->mail_cron;
    }

    public function csv(): FLZAGS_Csv
    {
        return $this->csv;
    }

    public function register_blocks(): void
    {
        if (!function_exists('flzlib_ui_register_shortcode_block')) {
            return;
        }

        $school_year_selection = flzags_block_school_year_selection();

        flzlib_ui_register_shortcode_block(array(
            'name' => 'flz/ags-list',
            'shortcode' => 'flzags_liste',
            'title' => 'FLZ AG-Liste',
            'description' => 'Öffentliche Übersicht der veröffentlichten AGs mit Detailseiten.',
            'icon' => 'groups',
            'keywords' => array('ag', 'arbeitsgemeinschaft', 'flz'),
            'attributes' => array(
                'school_year' => array(
                    'type' => 'string',
                    'default' => $school_year_selection['default'],
                ),
            ),
            'fields' => array(
                'school_year' => array(
                    'label' => 'Zeitraum',
                    'description' => 'Vorhandenen AG-Zeitraum auswählen.',
                    'control' => 'select',
                    'options' => $school_year_selection['options'],
                ),
            ),
        ));

        flzlib_ui_register_shortcode_block(array(
            'name' => 'flz/ag-registration',
            'shortcode' => 'flzags_anmeldung',
            'title' => 'FLZ AG-Anmeldung',
            'description' => 'Anmeldeformular für die verknüpfte AG-Detailseite.',
            'icon' => 'forms',
            'keywords' => array('ag', 'anmeldung', 'flz'),
            'attributes' => array(
                'school_year' => array(
                    'type' => 'string',
                    'default' => $school_year_selection['default'],
                ),
                'course_id' => array(
                    'type' => 'string',
                    'default' => '',
                ),
            ),
            'fields' => array(
                'school_year' => array(
                    'label' => 'Zeitraum',
                    'description' => 'Vorhandenen AG-Zeitraum auswählen.',
                    'control' => 'select',
                    'options' => $school_year_selection['options'],
                ),
                'course_id' => array(
                    'label' => 'AG-ID',
                    'description' => 'Optional. Normalerweise leer lassen, damit die Detailseite die AG bestimmt.',
                ),
            ),
        ));
    }

    public function register_frontend_assets(): void
    {
        wp_register_style('flz-ags', FLZAGS_URL . 'assets/css/flz-ags.css', array('flz-ui-components'), flzags_asset_version('assets/css/flz-ags.css'));
        wp_register_script('flz-ags', FLZAGS_URL . 'assets/js/flz-ags.js', array('flz-ui-components'), flzags_asset_version('assets/js/flz-ags.js'), true);
    }

    public function register_admin_assets(string $hook): void
    {
        if (strpos($hook, 'flz-ags') === false) {
            return;
        }

        wp_enqueue_style('flz-ags-admin', FLZAGS_URL . 'assets/css/flz-ags.css', array('flz-ui-components'), flzags_asset_version('assets/css/flz-ags.css'));
        wp_enqueue_media();
        wp_enqueue_script('flz-ags-admin', FLZAGS_URL . 'assets/js/flz-ags-admin.js', array('jquery'), flzags_asset_version('assets/js/flz-ags-admin.js'), true);
        wp_localize_script('flz-ags-admin', 'FlzagsAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('flzags_detail_page'),
            'strings' => array(
                'searching' => 'Suche läuft …',
                'noResults' => 'Keine passende Seite gefunden.',
                'searchError' => 'Die Seitensuche konnte nicht geladen werden.',
                'createError' => 'Die Detailseite konnte nicht angelegt werden.',
                'noSelection' => 'Keine Detailseite ausgewählt.',
                'createNeedsTitle' => 'Bitte zuerst einen AG-Titel eintragen.',
            ),
        ));
    }

    public function register_admin_menu(): void
    {
        $capability = flzags_manage_capability();
        if (current_user_can($capability)) {
            add_menu_page('FLZ AGs', 'FLZ AGs', $capability, 'flz-ags', array($this->backend, 'render_admin_courses_page'), 'dashicons-groups', 26);
            add_submenu_page('flz-ags', 'AGs', 'AGs', $capability, 'flz-ags', array($this->backend, 'render_admin_courses_page'));
            add_submenu_page('flz-ags', 'Anmeldungen', 'Anmeldungen', $capability, 'flz-ags-registrations', array($this->backend, 'render_admin_registrations_page'));
            add_submenu_page('flz-ags', 'Demo-Setup', 'Demo-Setup', $capability, 'flz-ags-demo', array($this->backend, 'render_admin_demo_page'));
            add_submenu_page('flz-ags', 'Einstellungen', 'Einstellungen', $capability, 'flz-ags-settings', array($this->backend, 'render_admin_settings_page'));
            return;
        }

        if (current_user_can(flzags_view_all_registrations_capability())) {
            add_menu_page('AG-Anmeldungen', 'AG-Anmeldungen', flzags_view_all_registrations_capability(), 'flz-ags-registrations', array($this->backend, 'render_admin_registrations_page'), 'dashicons-groups', 26);
            return;
        }

        add_menu_page('Meine AG-Anmeldungen', 'Meine AGs', flzags_view_assigned_courses_capability(), 'flz-ags-registrations', array($this->backend, 'render_admin_registrations_page'), 'dashicons-groups', 26);
    }
}
