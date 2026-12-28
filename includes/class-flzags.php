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

require_once dirname(__DIR__) . '/backend/trait-flzags-backend.php';
require_once dirname(__DIR__) . '/frontend/trait-flzags-frontend.php';
require_once __DIR__ . '/trait-flzags-mail-cron.php';
require_once __DIR__ . '/trait-flzags-csv.php';

class FLZAGS_Plugin
{
    private static ?FLZAGS_Plugin $instance = null;
    private bool $rendering_embedded_registration = false;

    public static function instance(): FLZAGS_Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_post_flzags_save_course', array($this, 'handle_save_course'));
        add_action('admin_post_flzags_quick_edit_course', array($this, 'handle_quick_edit_course'));
        add_action('admin_post_flzags_save_settings', array($this, 'handle_save_settings'));
        add_action('admin_post_flzags_update_registration', array($this, 'handle_update_registration'));
        add_action('admin_post_flzags_confirm_registration', array($this, 'handle_confirm_registration'));
        add_action('admin_post_flzags_bulk_registration', array($this, 'handle_bulk_registration'));
        add_action('admin_post_flzags_export_csv', array($this, 'handle_export_csv'));
        add_action('admin_post_flzags_import_registrations_csv', array($this, 'handle_import_registrations_csv'));
        add_action('admin_post_flzags_delete_old_registrations', array($this, 'handle_delete_old_registrations'));
        add_action('admin_post_flzags_clear_mock_mail_capture', array($this, 'handle_clear_mock_mail_capture'));
        add_action('admin_post_flzags_export_courses_csv', array($this, 'handle_export_courses_csv'));
        add_action('admin_post_flzags_export_slots_csv', array($this, 'handle_export_slots_csv'));
        add_action('admin_post_flzags_import_courses_csv', array($this, 'handle_import_courses_csv'));
        add_action('admin_post_flzags_install_demo', array($this, 'handle_install_demo'));
        add_action('wp_ajax_flzags_search_detail_pages', array($this, 'ajax_search_detail_pages'));
        add_action('wp_ajax_flzags_create_detail_page', array($this, 'ajax_create_detail_page'));

        add_shortcode('flzags_liste', array($this, 'shortcode_list'));
        add_shortcode('flzags_anmeldung', array($this, 'shortcode_registration'));

        add_action('init', array($this, 'register_blocks'));
        add_action('init', array($this, 'handle_registration_activation'));
        add_filter('the_content', array($this, 'append_registration_to_detail_page'));
        add_action('wp_enqueue_scripts', array($this, 'register_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'register_admin_assets'));
        add_action('flzags_daily_registration_cleanup', array($this, 'handle_scheduled_registration_cleanup'));
        add_action('flzags_hourly_unconfirmed_registration_release', array($this, 'handle_scheduled_unconfirmed_registration_release'));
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
            add_menu_page('FLZ AGs', 'FLZ AGs', $capability, 'flz-ags', array($this, 'render_admin_courses_page'), 'dashicons-groups', 26);
            add_submenu_page('flz-ags', 'AGs', 'AGs', $capability, 'flz-ags', array($this, 'render_admin_courses_page'));
            add_submenu_page('flz-ags', 'Anmeldungen', 'Anmeldungen', $capability, 'flz-ags-registrations', array($this, 'render_admin_registrations_page'));
            add_submenu_page('flz-ags', 'Demo-Setup', 'Demo-Setup', $capability, 'flz-ags-demo', array($this, 'render_admin_demo_page'));
            add_submenu_page('flz-ags', 'Einstellungen', 'Einstellungen', $capability, 'flz-ags-settings', array($this, 'render_admin_settings_page'));
            return;
        }

        if (current_user_can(flzags_view_all_registrations_capability())) {
            add_menu_page('AG-Anmeldungen', 'AG-Anmeldungen', flzags_view_all_registrations_capability(), 'flz-ags-registrations', array($this, 'render_admin_registrations_page'), 'dashicons-groups', 26);
            return;
        }

        add_menu_page('Meine AG-Anmeldungen', 'Meine AGs', flzags_view_assigned_courses_capability(), 'flz-ags-registrations', array($this, 'render_admin_registrations_page'), 'dashicons-groups', 26);
    }

    private function assert_admin_permission(): void
    {
        if (!current_user_can(flzags_manage_capability())) {
            wp_die(esc_html__('Keine Berechtigung.', 'flz-ags'));
        }
    }

    private function assert_ajax_permission(): void
    {
        if (!current_user_can(flzags_manage_capability())) {
            wp_send_json_error(array('message' => 'Keine Berechtigung.'), 403);
        }
    }

    private function is_manager(): bool
    {
        return current_user_can(flzags_manage_capability());
    }

    private function can_view_all_registrations(): bool
    {
        return $this->is_manager() || current_user_can(flzags_view_all_registrations_capability());
    }

    private function assert_registration_read_permission(): void
    {
        if (!$this->can_view_all_registrations() && !current_user_can(flzags_view_assigned_courses_capability())) {
            wp_die(esc_html__('Keine Berechtigung.', 'flz-ags'));
        }
    }

    private function redirect_admin_error(Throwable $error, string $context, string $code, array $args): void
    {
        flzags_log_error($error, $context);
        $args['flzags_error'] = $code;
        flzags_safe_redirect(flzags_admin_url($args));
    }

    public function append_registration_to_detail_page(string $content): string
    {
        if (
            is_admin()
            || $this->rendering_embedded_registration
            || !is_singular('page')
            || !in_the_loop()
            || !is_main_query()
            || has_shortcode($content, 'flzags_anmeldung')
        ) {
            return $content;
        }

        $page_id = (int) get_queried_object_id();
        if ($page_id <= 0) {
            return $content;
        }

        try {
            $course = $this->get_public_course_for_detail_page($page_id, flzags_current_school_year());
            if (!$course instanceof FLZAGS_Course) {
                return $content;
            }

            $this->rendering_embedded_registration = true;
            $registration = $this->shortcode_registration(array(
                'school_year' => (string) $course->school_year,
                'course_id' => (int) $course->id,
            ));
            $this->rendering_embedded_registration = false;

            return $content . flzlib_ui()->floating_action_panel(array(
                'id' => 'flz-ags-registration-panel-' . (int) $course->id,
                'title' => 'AG-Anmeldung',
                'button_label' => !empty($course->registration_open) ? 'Jetzt AG anmelden' : 'AG-Anmeldung anzeigen',
                'button_icon' => 'check',
                'content' => $registration,
                'open' => $this->is_registration_post_for_course((int) $course->id),
                'class' => 'flz-ags-registration-panel',
            ));
        } catch (Throwable $error) {
            $this->rendering_embedded_registration = false;
            flzags_log_error($error, 'Automatisches Einbetten der AG-Anmeldung');
            return $content;
        }
    }

    use FLZAGS_Backend_Trait;
    use FLZAGS_Frontend_Trait;
    use FLZAGS_Mail_Cron_Trait;
    use FLZAGS_Csv_Trait;
}
