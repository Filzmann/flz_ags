<?php

defined('ABSPATH') || exit;

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Liefert eine reproduzierbare, inhaltsabhängige Version für Plugin-Assets.
 */
function flz_ags_asset_version(string $relative_path): string
{
    $relative_path = ltrim(str_replace('\\', '/', $relative_path), '/');
    if ($relative_path === '' || str_contains($relative_path, '../')) {
        return FLZ_AGS_VERSION;
    }

    $file = FLZ_AGS_DIR . $relative_path;
    if (!is_file($file) || !is_readable($file)) {
        return FLZ_AGS_VERSION;
    }

    $hash = hash_file('sha256', $file);
    return is_string($hash) && $hash !== ''
        ? FLZ_AGS_VERSION . '-' . substr($hash, 0, 12)
        : FLZ_AGS_VERSION;
}

/**
 * Protokolliert technische Ursachen ohne sie an Besucher auszugeben.
 */
function flz_ags_log_error(Throwable $error, string $context): void
{
    flzlib_db_objects\FlzlibDbObjectsException::log_error($error, 'flz_ags', $context);
}

/**
 * Liefert sichere Meldungen für bekannte Fehlercodes aus Weiterleitungen.
 */
function flz_ags_error_message(string $code): string
{
    $messages = array(
        'save-course' => 'Die AG konnte nicht vollständig gespeichert werden. Es wurden keine Teiländerungen übernommen.',
        'save-course-detail-page' => 'Die AG konnte nicht gespeichert werden: Für eine geöffnete Anmeldung muss eine gültige AG-Detailseite ausgewählt oder angelegt werden.',
        'quick-edit-course' => 'Die AG konnte nicht per Schnellbearbeitung gespeichert werden.',
        'save-settings' => 'Die AG-Einstellungen konnten nicht gespeichert werden. Bitte die Angaben prüfen.',
        'install-demo' => 'Die Demo-AGs konnten nicht vollständig angelegt werden. Es wurden keine Teiländerungen übernommen.',
        'update-registration' => 'Die Anmeldung konnte nicht aktualisiert werden.',
        'export' => 'Der CSV-Export konnte nicht erstellt werden.',
        'course-export' => 'Der AG-CSV-Export konnte nicht erstellt werden.',
        'course-import' => 'Die AG-CSV konnte nicht sicher geprüft oder importiert werden.',
        'registration-import' => 'Die Anmeldungs-CSV konnte nicht importiert werden. Die verständliche Ursache steht im Importbericht.',
        'delete-old-registrations' => 'Die alten Anmeldungen konnten nicht vollständig gelöscht werden. Es wurden keine Teiländerungen übernommen.',
    );

    return $messages[$code] ?? 'Die angeforderten AG-Daten konnten nicht verarbeitet werden.';
}

/**
 * Führt eine interne Weiterleitung aus und behandelt auch deren Fehlschlag.
 */
function flz_ags_safe_redirect(string $url): void
{
    if (!wp_safe_redirect($url)) {
        wp_die(esc_html__('Die interne Weiterleitung ist fehlgeschlagen.', 'flz-ags'));
    }
    exit;
}

/**
 * Rendert ein AG-Template aus dem Pluginverzeichnis.
 *
 * Controller bereiten Daten vor; größere HTML-Blöcke bleiben in
 * `templates/`, damit Backend-, Frontend- und Servicelogik lesbar bleiben.
 *
 * @param array<string,mixed> $vars Template-Variablen.
 */
function flz_ags_render_template(string $template, array $vars = array()): void
{
    $template = trim(str_replace(array('..', '\\'), '', $template), '/');
    $file = FLZ_AGS_DIR . 'templates/' . $template . '.php';
    if (!is_readable($file)) {
        throw new RuntimeException('Das AG-Template "' . $template . '" wurde nicht gefunden.');
    }

    extract($vars, EXTR_SKIP);
    include $file;
}

/**
 * Rendert ein AG-Template als String.
 *
 * @param array<string,mixed> $vars Template-Variablen.
 */
function flz_ags_get_template(string $template, array $vars = array()): string
{
    ob_start();
    flz_ags_render_template($template, $vars);

    return (string) ob_get_clean();
}

function flz_ags_manage_capability(): string
{
    return (string) apply_filters('flz_ags_manage_capability', 'manage_options');
}

function flz_ags_view_assigned_courses_capability(): string
{
    return 'flz_ags_view_assigned_courses';
}

function flz_ags_view_all_registrations_capability(): string
{
    return 'flz_ags_view_all_registrations';
}

function flz_ags_leader_role_slug(): string
{
    return 'flz_ags_leader';
}

function flz_ags_administration_role_slug(): string
{
    return 'flz_ags_administration';
}

function flz_ags_multiple_registrations_enabled(): bool
{
    return (bool) get_option('flz_ags_multiple_registrations_enabled', 0);
}

/** Standardtext für den editierbaren Hinweis in jedem öffentlichen Anmeldeformular. */
function flz_ags_default_registration_form_notice(): string
{
    return 'Die Anmeldung für diese AG gilt nur für ein Schulhalbjahr. Wenn ihr im darauffolgenden Halbjahr wieder eine AG besuchen wollt, dann müsst ihr euch am Anfang des Halbjahres neu anmelden. Das gilt auch, wenn ihr in dieser AG bleiben wollt. Die nächste Anmeldemöglichkeit ist ab dem 31.01.2027 möglich.';
}

function flz_ags_registration_form_notice(): string
{
    $notice = get_option( 'flz_ags_registration_form_notice', '' );

    return is_string( $notice ) && trim( $notice ) !== ''
        ? $notice
        : flz_ags_default_registration_form_notice();
}

/**
 * Bestimmt das Backendziel nach dem Speichern einer AG.
 *
 * Schließen hat Vorrang, falls ein manipulierter Request mehrere Aktionen
 * gleichzeitig übermittelt.
 */
function flz_ags_course_save_redirect_args(int $course_id, bool $save_and_new, bool $save_and_close): array
{
    if ($save_and_close) {
        return array('page' => 'flz-ags', 'saved' => 1);
    }
    if ($save_and_new) {
        return array('page' => 'flz-ags', 'action' => 'new', 'saved' => 1);
    }

    return array('page' => 'flz-ags', 'action' => 'edit', 'course_id' => $course_id, 'saved' => 1);
}

function flz_ags_default_school_year(): string
{
    return flz_ags_default_school_year_for_date(current_datetime());
}

/** Der Modus beeinflusst ausschließlich neue Perioden; historische Jahreswerte bleiben gültig. */
function flz_ags_period_mode(): string
{
    return 'semester' === get_option('flz_ags_period_mode', 'school_year') ? 'semester' : 'school_year';
}

function flz_ags_default_period_for_date(DateTimeInterface $date, ?string $mode = null): string
{
    $school_year = flz_ags_default_school_year_for_date($date);
    if ('semester' !== ($mode ?? flz_ags_period_mode())) {
        return $school_year;
    }

    return $school_year . ((int) $date->format('n') >= 2 && (int) $date->format('n') <= 7 ? '-2' : '-1');
}

function flz_ags_current_period(): string
{
    $value = (string) get_option('flz_ags_current_school_year', '');
    return '' !== $value ? flz_ags_sanitize_period($value) : flz_ags_default_period_for_date(current_datetime());
}

function flz_ags_sanitize_period($value): string
{
    $value = preg_replace('/\s+/', '', sanitize_text_field((string) $value));
    if (preg_match('/^(\d{4})\/(\d{4})(?:-([12]))?$/', $value, $matches) && (int) $matches[2] === (int) $matches[1] + 1) {
        return $value;
    }

    return flz_ags_default_period_for_date(current_datetime());
}

/**
 * Bestimmt das Schuljahr am Berliner Sommerferienbeginn.
 *
 * Quelle der Stichtage 2025–2030: Langfristige Sommerferienregelung der
 * Kultusministerkonferenz, Beschluss vom 09.12.2021.
 * https://www.kmk.org/fileadmin/Dateien/pdf/Ferienkalender/Sommerferienregelung_2025-2030_2022-09-21.pdf
 */
function flz_ags_default_school_year_for_date(DateTimeInterface $date): string
{
    $year = (int) $date->format('Y');
    $summer_holiday_starts = array(
        2025 => '2025-07-24',
        2026 => '2026-07-09',
        2027 => '2027-07-01',
        2028 => '2028-07-01',
        2029 => '2029-07-01',
        2030 => '2030-07-04',
    );

    // Für noch nicht amtlich veröffentlichte Jahre bleibt die bisherige
    // Umschaltung zum 1. August erhalten, statt einen Ferientermin zu erfinden.
    $rollover_date = $summer_holiday_starts[$year] ?? sprintf('%04d-08-01', $year);
    $rollover = new DateTimeImmutable($rollover_date . ' 00:00:00', $date->getTimezone());

    if ($date >= $rollover) {
        return $year . '/' . ($year + 1);
    }

    return ($year - 1) . '/' . $year;
}

/**
 * Liefert Standardwert und Optionen für Schuljahrfelder der Gutenberg-Blöcke.
 *
 * @return array{default:string,options:array<string,string>}
 */
function flz_ags_block_school_year_selection(): array
{
    $default = flz_ags_current_period();
    $school_years = array($default);

    if (class_exists('FLZ_AGS_Course')) {
        try {
            $school_years = array_merge($school_years, FLZ_AGS_Course::find_school_years());
        } catch (Throwable $error) {
            flz_ags_log_error($error, 'Laden der Schuljahre für Gutenberg-Blöcke');
        }
    }

    $school_years = array_values(array_unique(array_filter(
        array_map('strval', $school_years),
        static function (string $school_year): bool {
            return preg_match('/^\d{4}\/\d{4}(?:-[12])?$/', $school_year) === 1;
        }
    )));
    rsort($school_years, SORT_STRING);

    $options = array();
    foreach ($school_years as $school_year) {
        $options[$school_year] = $school_year;
    }

    return array(
        'default' => $default,
        'options' => $options,
    );
}

function flz_ags_current_school_year(): string
{
    return flz_ags_current_period();
}

function flz_ags_sanitize_school_year($value): string
{
    return flz_ags_sanitize_period($value);
}

function flz_ags_registration_grade_7_exclusive_start(): string
{
    $value = (string) get_option('flz_ags_registration_grade_7_exclusive_start', '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
}

function flz_ags_registration_grade_7_exclusive_days(): int
{
    return max(1, min(31, (int) get_option('flz_ags_registration_grade_7_exclusive_days', 7)));
}

function flz_ags_grade_7_exclusive_window_active(?DateTimeInterface $now = null): bool
{
    $start_value = flz_ags_registration_grade_7_exclusive_start();
    if ('' === $start_value) {
        return false;
    }
    $now = $now ?? current_datetime();
    $start = new DateTimeImmutable($start_value . ' 00:00:00', $now->getTimezone());
    $end = $start->modify('+' . flz_ags_registration_grade_7_exclusive_days() . ' days');
    return $now >= $start && $now < $end;
}

function flz_ags_default_classes(): array
{
    // Klassenliste für das Anmeldeformular: Schüler*innen wählen ihre echte
    // Klasse. AG-Zielgruppen werden separat über flz_ags_default_grades()
    // auf Jahrgänge reduziert.
    return array(
        '7.1', '7.2', '7.3', '7.4', '7.5',
        '8.1', '8.2', '8.3', '8.4', '8.5',
        '9.1', '9.2', '9.3', '9.4', '9.5', '9.6',
        '10.1', '10.2', '10.3', '10.4', '10.5',
        '11_BENK', '11_BLUM', '11_EDEL', '11_BEYE', '11_JOER', '11_KEYS', '11_KRUE', '11_MOES', '11_REIM', '11_WALT',
        '12_BERT', '12_BEST', '12_BEYE', '12_DITT', '12_DOLE', '12_GROS', '12_GUEN', '12_KELL', '12_BIRK', '12_MOHK', '12_TSCH',
    );
}

function flz_ags_default_grades(): array
{
    return array('7', '8', '9', '10', '11', '12');
}

function flz_ags_get_classes(): array
{
    $classes = get_option('flz_ags_classes', array());
    if (!is_array($classes) || empty($classes)) {
        return flz_ags_default_classes();
    }

    $classes = flz_ags_normalize_classes($classes);

    if (empty($classes) || flz_ags_classes_are_grade_only($classes)) {
        return flz_ags_default_classes();
    }

    return $classes;
}

function flz_ags_sanitize_classes_from_text(string $text): array
{
    $lines = preg_split('/[\r\n,;]+/', $text);
    $classes = array();

    foreach ((array) $lines as $line) {
        $line = flz_ags_normalize_class_name(sanitize_text_field($line));
        if ($line !== '') {
            $classes[] = $line;
        }
    }

    $classes = array_values(array_unique($classes));

    return flz_ags_classes_are_grade_only($classes) ? flz_ags_default_classes() : $classes;
}

function flz_ags_normalize_classes(array $classes): array
{
    $normalized = array();

    foreach ($classes as $class_name) {
        $class_name = flz_ags_normalize_class_name((string) $class_name);
        if ($class_name !== '') {
            $normalized[] = $class_name;
        }
    }

    return array_values(array_unique($normalized));
}

function flz_ags_classes_are_grade_only(array $classes): bool
{
    if (empty($classes)) {
        return false;
    }

    foreach ($classes as $class_name) {
        if (!in_array((string) $class_name, flz_ags_default_grades(), true)) {
            return false;
        }
    }

    return true;
}

function flz_ags_normalize_class_name(string $class_name): string
{
    $class_name = strtoupper(trim(str_replace("\xc2\xa0", ' ', $class_name)));
    $class_name = preg_replace('/\s+/', '', $class_name) ?? $class_name;
    $class_name = preg_replace('/^KLASSE/', '', $class_name) ?? $class_name;

    if (preg_match('/^(7|8|9|10)\.(\d{1,2})$/', $class_name, $matches)) {
        return $matches[1] . '.' . (int) $matches[2];
    }

    if (preg_match('/^(11|12)[._-]([A-ZÄÖÜ]{2,})$/u', $class_name, $matches)) {
        return $matches[1] . '_' . $matches[2];
    }

    if (in_array($class_name, flz_ags_default_grades(), true)) {
        return $class_name;
    }

    return '';
}

function flz_ags_class_label(string $class_name): string
{
    $class_name = flz_ags_normalize_class_name($class_name);

    return $class_name;
}

function flz_ags_class_options(): array
{
    $options = array();

    foreach (flz_ags_get_classes() as $class_name) {
        $options[$class_name] = flz_ags_class_label($class_name);
    }

    return $options;
}

function flz_ags_allowed_grades_label(string $allowed_grades): string
{
    $allowed_grades = flz_ags_sanitize_allowed_grades($allowed_grades);
    if ($allowed_grades === '') {
        return 'alle Jahrgänge';
    }

    return implode(
        ', ',
        array_map(
            'flz_ags_grade_label',
            explode(',', $allowed_grades)
        )
    );
}

function flz_ags_grade_label(string $grade_key): string
{
    $grade_key = flz_ags_extract_grade_key($grade_key);

    return $grade_key !== '' ? 'Klasse ' . $grade_key : '';
}

function flz_ags_grade_options(): array
{
    $options = array();

    foreach (flz_ags_default_grades() as $grade_key) {
        $options[$grade_key] = flz_ags_grade_label($grade_key);
    }

    return $options;
}

function flz_ags_extract_grade_key(string $class_name): string
{
    $class_name = strtoupper(trim(str_replace("\xc2\xa0", ' ', $class_name)));

    if (preg_match('/(?:^|\b)KLASSE\s*(7|8|9|10|11|12)\b/', $class_name, $matches)) {
        return $matches[1];
    }

    if (preg_match('/^(7|8|9|10|11|12)(?=\D|$)/', $class_name, $matches)) {
        return (string) (int) $matches[1];
    }

    return '';
}

function flz_ags_is_valid_class(string $class_name): bool
{
    return in_array(flz_ags_normalize_class_name($class_name), flz_ags_get_classes(), true);
}

function flz_ags_sanitize_allowed_grades($value): string
{
    if (is_array($value)) {
        $items = $value;
    } else {
        $items = preg_split('/[\s,;]+/', (string) $value);
    }

    $allowed = array();
    foreach ((array) $items as $item) {
        $item = strtoupper(trim(sanitize_text_field((string) $item)));
        if ($item === '') {
            continue;
        }
        $grade_key = flz_ags_extract_grade_key($item);
        if (in_array($grade_key, flz_ags_default_grades(), true)) {
            $allowed[] = $grade_key;
        }
    }

    return implode(',', array_values(array_unique($allowed)));
}

function flz_ags_grade_is_allowed(string $class_name, string $allowed_grades, bool $only_grade_7): bool
{
    $grade_key = flz_ags_extract_grade_key($class_name);

    if ($only_grade_7 && $grade_key !== '7') {
        return false;
    }

    $allowed_grades = flz_ags_sanitize_allowed_grades($allowed_grades);
    if ($allowed_grades === '') {
        return true;
    }

    $allowed = array_map('trim', explode(',', $allowed_grades));
    return in_array($grade_key, $allowed, true);
}

function flz_ags_weekdays(): array
{
    return array(
        1 => 'Montag',
        2 => 'Dienstag',
        3 => 'Mittwoch',
        4 => 'Donnerstag',
        5 => 'Freitag',
        6 => 'Samstag',
        7 => 'Sonntag',
    );
}

function flz_ags_weekday_label($weekday): string
{
    $weekdays = flz_ags_weekdays();
    $weekday = (int) $weekday;
    return $weekdays[$weekday] ?? '';
}

function flz_ags_status_labels(): array
{
    return array(
		'active' => 'aktiv',
        'withdrawn' => 'widerrufen',
        'cancelled' => 'abgesagt',
        'waitlist' => 'Warteliste',
    );
}

function flz_ags_status_label(string $status): string
{
    $labels = flz_ags_status_labels();
    return $labels[$status] ?? $status;
}

function flz_ags_registration_retention_months(): int
{
    return max(1, min(120, absint(get_option('flz_ags_registration_retention_months', 24))));
}

function flz_ags_unconfirmed_registration_release_hours(): int
{
    return max(1, min(720, absint(get_option('flz_ags_unconfirmed_registration_release_hours', 48))));
}

function flz_ags_unconfirmed_registration_warning_hours(): int
{
    return max(0, min(flz_ags_unconfirmed_registration_release_hours() - 1, absint(get_option('flz_ags_unconfirmed_registration_warning_hours', 24))));
}

/**
 * Das ursprüngliche Anmeldedatum ist die alleinige Fristbasis; Statusänderungen
 * verlängern die Speicherung personenbezogener Daten nicht.
 */
function flz_ags_registration_retention_cutoff(): string
{
    return current_datetime()
        ->modify('-' . flz_ags_registration_retention_months() . ' months')
        ->format('Y-m-d H:i:s');
}

function flz_ags_format_time(?string $time): string
{
    if (function_exists('flzlib_ui_format_time')) {
        return flzlib_ui_format_time($time);
    }

    $time = (string) $time;
    if ($time === '') {
        return '';
    }

    return substr($time, 0, 5);
}

function flz_ags_admin_url(array $args = array()): string
{
    return add_query_arg($args, admin_url('admin.php'));
}

function flz_ags_notice(string $message, string $type = 'success'): string
{
    if (function_exists( 'flzlib_ui' )) {
        return flzlib_ui()->notice($message, $type);
    }

    $class = $type === 'error' ? 'notice notice-error' : 'notice notice-success';
    return '<div class="' . esc_attr($class) . '"><p>' . esc_html($message) . '</p></div>';
}

function flz_ags_course_image_url($image_url): string
{
    $image_url = trim((string) $image_url);
    if ($image_url !== '') {
        return esc_url($image_url);
    }

    return esc_url(FLZ_AGS_URL . 'assets/img/default-course.svg');
}

/**
 * Ermittelt die WordPress-Seite, die als öffentliche AG-Detailseite dient.
 */
function flz_ags_course_detail_page_id(object $course): int
{
    $detail_page_id = isset($course->detail_page_id) ? absint($course->detail_page_id) : 0;
    if ($detail_page_id > 0 && get_post_type($detail_page_id) === 'page') {
        return $detail_page_id;
    }

    return 0;
}

/**
 * Liefert die öffentliche URL zur Detailseite einer AG.
 */
function flz_ags_course_detail_url(object $course): string
{
    $detail_page_id = flz_ags_course_detail_page_id($course);
    if ($detail_page_id <= 0) {
        return '';
    }

    $permalink = get_permalink($detail_page_id);
    return is_string($permalink) ? $permalink : '';
}

/**
 * Liefert die explizit eingestellte AG-Hauptseite.
 */
function flz_ags_configured_detail_parent_page_id(): int
{
    $page_id = absint(get_option('flz_ags_parent_page_id', 0));
    if ($page_id <= 0) {
        return 0;
    }

    $page = get_post($page_id);
    if (!$page instanceof WP_Post || $page->post_type !== 'page' || in_array($page->post_status, array('trash', 'auto-draft'), true)) {
        return 0;
    }

    return $page_id;
}

/**
 * Sucht die Sammelseite „AGs“, falls noch keine Seite explizit eingestellt ist.
 */
function flz_ags_detect_detail_parent_page_id(): int
{
    foreach (array('unser-angebot/ags', 'ags') as $path) {
        $page = get_page_by_path($path, OBJECT, 'page');
        if ($page instanceof WP_Post) {
            return (int) $page->ID;
        }
    }

    $pages = get_posts(array(
        'post_type'      => 'page',
        'post_status'    => array('publish', 'draft', 'pending', 'private'),
        'posts_per_page' => 20,
        's'              => 'AGs',
    ));
    foreach ($pages as $page) {
        if (!$page instanceof WP_Post) {
            continue;
        }
        if (in_array($page->post_title, array('AGs', 'Arbeitsgemeinschaften'), true)) {
            return (int) $page->ID;
        }
    }

    return 0;
}

/**
 * Liefert die AG-Hauptseite, unter der Detailseiten angelegt und Demo-Seiten gelesen werden.
 */
function flz_ags_detail_parent_page_id(): int
{
    $configured_page_id = flz_ags_configured_detail_parent_page_id();
    if ($configured_page_id > 0) {
        return $configured_page_id;
    }

    return flz_ags_detect_detail_parent_page_id();
}

function flz_ags_page_status_label(string $status): string
{
    $labels = array(
        'publish' => 'veröffentlicht',
        'draft' => 'Entwurf',
        'pending' => 'ausstehend',
        'private' => 'privat',
        'future' => 'geplant',
    );

    return $labels[$status] ?? $status;
}

/**
 * Kompakte, im Backend gut lesbare Beschriftung für eine WordPress-Seite.
 */
function flz_ags_page_label(int $page_id): string
{
    $page = get_post($page_id);
    if (!$page instanceof WP_Post || $page->post_type !== 'page') {
        return 'Seite #' . $page_id;
    }

    $parts = array();
    $ancestors = array_reverse(get_post_ancestors($page_id));
    foreach ($ancestors as $ancestor_id) {
        $parts[] = get_the_title((int) $ancestor_id);
    }
    $parts[] = get_the_title($page_id);

    $path = implode(' › ', array_filter($parts));
    return $path . ' (' . flz_ags_page_status_label($page->post_status) . ')';
}

function flz_ags_demo_courses(): array
{
    $courses = array();
    foreach (flz_ags_demo_source_pages() as $index => $page) {
        $course = flz_ags_demo_course_from_page($page, $index);
        if (!empty($course)) {
            $courses[] = $course;
        }
    }

    return $courses;
}

/**
 * Liefert die vorhandenen AG-Seiten aus dem WordPress-Seitenbaum.
 *
 * Demo-Daten werden bewusst nicht mehr als harte Liste gepflegt. Die AG-Seiten
 * sind die fachliche Quelle; fehlen dort Zeiten, werden keine künstlichen
 * Demo-Slots erfunden.
 */
function flz_ags_demo_source_pages(): array
{
    $parent_id = flz_ags_detail_parent_page_id();
    if ($parent_id <= 0) {
        return array();
    }

    $pages = get_posts(array(
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'post_parent'    => $parent_id,
        'posts_per_page' => -1,
        'orderby'        => 'menu_order title',
        'order'          => 'ASC',
    ));

    return array_values(array_filter($pages, static function ($page): bool {
        return $page instanceof WP_Post;
    }));
}

function flz_ags_demo_course_from_page(WP_Post $page, int $index): array
{
    $plain = flz_ags_page_plain_text((string) $page->post_content);
    $allowed_grades = flz_ags_allowed_grades_from_demo_text(
        flz_ags_extract_labeled_value($plain, 'Jahrgang')
    );

    return array(
        'title' => sprintf('Demo-AG %02d', $index + 1),
        'short_description' => 'Synthetischer Datensatz für lokale Funktionsprüfungen.',
        'description' => 'Diese Demo enthält keine Namen, Bilder oder redaktionellen Freitexte der verknüpften Seite.',
        'category' => 'Demo',
        'leader_name' => '',
        'allowed_grades' => $allowed_grades,
        'only_grade_7' => $allowed_grades === '7' ? 1 : 0,
        'image_url' => '',
        'detail_page_id' => (int) $page->ID,
        'sort_order' => ($index + 1) * 10,
        'slots' => flz_ags_demo_slots_from_page_text($plain),
    );
}

function flz_ags_page_plain_text(string $content): string
{
    $content = str_replace(array('</td>', '</tr>', '</p>', '<br>', '<br/>', '<br />'), ' ', $content);
    $plain = wp_strip_all_tags($content);
    $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
    $plain = str_replace("\xc2\xa0", ' ', $plain);

    return trim((string) preg_replace('/\s+/u', ' ', $plain));
}

function flz_ags_extract_labeled_value(string $plain, string $label): string
{
    $labels = array(
        'Das soll dabei im Fokus stehen',
        'Ziel',
        'Beschreibung',
        'Ort',
        'Raum',
        'Anforderungen / Niveau',
        'Rhythmus',
        'Zeit',
        'Dauer',
        'Jahrgang',
        'Anzahl Teilnehmende',
        'Teilnahme',
    );
    $quoted = array_map(static function (string $item): string {
        return preg_quote($item, '/');
    }, $labels);

    $pattern = '/(?:^|\s)' . preg_quote($label, '/') . '\s*:\s*(.*?)(?=\s+(?:' . implode('|', $quoted) . ')\s*:|$)/ui';
    if (!preg_match($pattern, $plain, $matches)) {
        return '';
    }

    return trim((string) $matches[1]);
}

function flz_ags_allowed_grades_from_demo_text(string $value): string
{
    $value = strtoupper(str_replace(array('–', '—'), '-', $value));
    $grades = array();

    if (preg_match('/\b(7|8|9|10|11|12)\s*-\s*(7|8|9|10|11|12)\b/', $value, $range)) {
        $start = (int) $range[1];
        $end = (int) $range[2];
        if ($start <= $end) {
            for ($grade = $start; $grade <= $end; $grade++) {
                $grades[] = (string) $grade;
            }
        }
    }

    if (preg_match_all('/\b(?:7|8|9|10|11|12)\b/', $value, $matches)) {
        $grades = array_merge($grades, $matches[0]);
    }

    return flz_ags_sanitize_allowed_grades($grades);
}

function flz_ags_demo_slots_from_page_text(string $plain): array
{
    $time_text = flz_ags_extract_labeled_value($plain, 'Zeit');
    if ($time_text === '') {
        $time_text = $plain;
    }

    $pattern = '/(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag)\s+(\d{1,2})[:.](\d{2})\s*(?:–|—|-|bis)\s*(\d{1,2})[:.](\d{2})/ui';
    if (!preg_match_all($pattern, $time_text, $matches, PREG_SET_ORDER)) {
        return array();
    }

    $slots = array();
    $room = '';
    $max_participants = flz_ags_demo_max_participants($plain);
    foreach ($matches as $match) {
        $weekday = flz_ags_weekday_from_label((string) $match[1]);
        if ($weekday <= 0) {
            continue;
        }

        $slots[] = array(
            'weekday' => $weekday,
            'start_time' => sprintf('%02d:%02d', (int) $match[2], (int) $match[3]),
            'end_time' => sprintf('%02d:%02d', (int) $match[4], (int) $match[5]),
            'room' => $room,
            'max_participants' => $max_participants,
        );
    }

    return $slots;
}

function flz_ags_weekday_from_label(string $label): int
{
    $label = strtolower($label);
    foreach (flz_ags_weekdays() as $weekday => $weekday_label) {
        if ($label === strtolower($weekday_label)) {
            return (int) $weekday;
        }
    }

    return 0;
}

function flz_ags_demo_max_participants(string $plain): int
{
    $value = flz_ags_extract_labeled_value($plain, 'Anzahl Teilnehmende');
    if ($value === '' || !preg_match_all('/\d+/', $value, $matches)) {
        return 0;
    }

    return max(array_map('intval', $matches[0]));
}
