<?php

defined('ABSPATH') || exit;

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Liefert eine reproduzierbare, inhaltsabhängige Version für Plugin-Assets.
 */
function flzags_asset_version(string $relative_path): string
{
    $relative_path = ltrim(str_replace('\\', '/', $relative_path), '/');
    if ($relative_path === '' || str_contains($relative_path, '../')) {
        return FLZAGS_VERSION;
    }

    $file = FLZAGS_DIR . $relative_path;
    if (!is_file($file) || !is_readable($file)) {
        return FLZAGS_VERSION;
    }

    $hash = hash_file('sha256', $file);
    return is_string($hash) && $hash !== ''
        ? FLZAGS_VERSION . '-' . substr($hash, 0, 12)
        : FLZAGS_VERSION;
}

/**
 * Protokolliert technische Ursachen ohne sie an Besucher auszugeben.
 */
function flzags_log_error(Throwable $error, string $context): void
{
    flzlib_log_error($error, 'flz_ags', $context);
}

/**
 * Rendert eine fachliche Fehlermeldung als Frontend-Fehlerbox.
 */
function flzags_frontend_error_box(string $message): string
{
    return '<div class="flz-ags">' . flzags_notice($message, 'error') . '</div>';
}

/**
 * Liefert sichere Meldungen für bekannte Fehlercodes aus Weiterleitungen.
 */
function flzags_error_message(string $code): string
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
function flzags_safe_redirect(string $url): void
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
function flzags_render_template(string $template, array $vars = array()): void
{
    $template = trim(str_replace(array('..', '\\'), '', $template), '/');
    $file = FLZAGS_DIR . 'templates/' . $template . '.php';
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
function flzags_get_template(string $template, array $vars = array()): string
{
    ob_start();
    flzags_render_template($template, $vars);

    return (string) ob_get_clean();
}

function flzags_manage_capability(): string
{
    return (string) apply_filters('flzags_manage_capability', 'manage_options');
}

function flzags_view_assigned_courses_capability(): string
{
    return 'flzags_view_assigned_courses';
}

function flzags_view_all_registrations_capability(): string
{
    return 'flzags_view_all_registrations';
}

function flzags_leader_role_slug(): string
{
    return 'flzags_leader';
}

function flzags_administration_role_slug(): string
{
    return 'flzags_administration';
}

function flzags_multiple_registrations_enabled(): bool
{
    return (bool) get_option('flzags_multiple_registrations_enabled', 0);
}

/** Standardtext für den editierbaren Hinweis in jedem öffentlichen Anmeldeformular. */
function flzags_default_registration_form_notice(): string
{
    return 'Die Anmeldung für diese AG gilt nur für ein Schulhalbjahr. Wenn ihr im darauffolgenden Halbjahr wieder eine AG besuchen wollt, dann müsst ihr euch am Anfang des Halbjahres neu anmelden. Das gilt auch, wenn ihr in dieser AG bleiben wollt. Die nächste Anmeldemöglichkeit ist ab dem 31.01.2027 möglich.';
}

function flzags_registration_form_notice(): string
{
    $notice = get_option( 'flzags_registration_form_notice', '' );

    return is_string( $notice ) && trim( $notice ) !== ''
        ? $notice
        : flzags_default_registration_form_notice();
}

/**
 * Bestimmt das Backendziel nach dem Speichern einer AG.
 *
 * Schließen hat Vorrang, falls ein manipulierter Request mehrere Aktionen
 * gleichzeitig übermittelt.
 */
function flzags_course_save_redirect_args(int $course_id, bool $save_and_new, bool $save_and_close): array
{
    if ($save_and_close) {
        return array('page' => 'flz-ags', 'saved' => 1);
    }
    if ($save_and_new) {
        return array('page' => 'flz-ags', 'action' => 'new', 'saved' => 1);
    }

    return array('page' => 'flz-ags', 'action' => 'edit', 'course_id' => $course_id, 'saved' => 1);
}

function flzags_default_school_year(): string
{
    return flzags_default_school_year_for_date(current_datetime());
}

/** Der Modus beeinflusst ausschließlich neue Perioden; historische Jahreswerte bleiben gültig. */
function flzags_period_mode(): string
{
    return 'semester' === get_option('flzags_period_mode', 'school_year') ? 'semester' : 'school_year';
}

function flzags_default_period_for_date(DateTimeInterface $date, ?string $mode = null): string
{
    $school_year = flzags_default_school_year_for_date($date);
    if ('semester' !== ($mode ?? flzags_period_mode())) {
        return $school_year;
    }

    return $school_year . ((int) $date->format('n') >= 2 && (int) $date->format('n') <= 7 ? '-2' : '-1');
}

function flzags_current_period(): string
{
    $value = (string) get_option('flzags_current_school_year', '');
    return '' !== $value ? flzags_sanitize_period($value) : flzags_default_period_for_date(current_datetime());
}

function flzags_sanitize_period($value): string
{
    $value = preg_replace('/\s+/', '', sanitize_text_field((string) $value));
    if (preg_match('/^(\d{4})\/(\d{4})(?:-([12]))?$/', $value, $matches) && (int) $matches[2] === (int) $matches[1] + 1) {
        return $value;
    }

    return flzags_default_period_for_date(current_datetime());
}

/**
 * Bestimmt das Schuljahr am Berliner Sommerferienbeginn.
 *
 * Quelle der Stichtage 2025–2030: Langfristige Sommerferienregelung der
 * Kultusministerkonferenz, Beschluss vom 09.12.2021.
 * https://www.kmk.org/fileadmin/Dateien/pdf/Ferienkalender/Sommerferienregelung_2025-2030_2022-09-21.pdf
 */
function flzags_default_school_year_for_date(DateTimeInterface $date): string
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
function flzags_block_school_year_selection(): array
{
    $default = flzags_current_period();
    $school_years = array($default);

    if (class_exists('FLZAGS_Course')) {
        try {
            $school_years = array_merge($school_years, FLZAGS_Course::find_school_years());
        } catch (Throwable $error) {
            flzags_log_error($error, 'Laden der Schuljahre für Gutenberg-Blöcke');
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

function flzags_current_school_year(): string
{
    return flzags_current_period();
}

function flzags_sanitize_school_year($value): string
{
    return flzags_sanitize_period($value);
}

function flzags_registration_grade_7_exclusive_start(): string
{
    $value = (string) get_option('flzags_registration_grade_7_exclusive_start', '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
}

function flzags_registration_grade_7_exclusive_days(): int
{
    return flzlib_clamped_int_option('flzags_registration_grade_7_exclusive_days', 7, 1, 31);
}

function flzags_grade_7_exclusive_window_active(?DateTimeInterface $now = null): bool
{
    $start_value = flzags_registration_grade_7_exclusive_start();
    if ('' === $start_value) {
        return false;
    }
    $now = $now ?? current_datetime();
    $start = new DateTimeImmutable($start_value . ' 00:00:00', $now->getTimezone());
    $end = $start->modify('+' . flzags_registration_grade_7_exclusive_days() . ' days');
    return $now >= $start && $now < $end;
}

function flzags_default_classes(): array
{
    // Klassenliste für das Anmeldeformular: Schüler*innen wählen ihre echte
    // Klasse. AG-Zielgruppen werden separat über flzags_default_grades()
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

function flzags_default_grades(): array
{
    return array('7', '8', '9', '10', '11', '12');
}

function flzags_get_classes(): array
{
    $classes = get_option('flzags_classes', array());
    if (!is_array($classes) || empty($classes)) {
        return flzags_default_classes();
    }

    $classes = flzags_normalize_classes($classes);

    if (empty($classes) || flzags_classes_are_grade_only($classes)) {
        return flzags_default_classes();
    }

    return $classes;
}

function flzags_sanitize_classes_from_text(string $text): array
{
    $lines = preg_split('/[\r\n,;]+/', $text);
    $classes = array();

    foreach ((array) $lines as $line) {
        $line = flzags_normalize_class_name(sanitize_text_field($line));
        if ($line !== '') {
            $classes[] = $line;
        }
    }

    $classes = array_values(array_unique($classes));

    return flzags_classes_are_grade_only($classes) ? flzags_default_classes() : $classes;
}

function flzags_normalize_classes(array $classes): array
{
    $normalized = array();

    foreach ($classes as $class_name) {
        $class_name = flzags_normalize_class_name((string) $class_name);
        if ($class_name !== '') {
            $normalized[] = $class_name;
        }
    }

    return array_values(array_unique($normalized));
}

function flzags_classes_are_grade_only(array $classes): bool
{
    if (empty($classes)) {
        return false;
    }

    foreach ($classes as $class_name) {
        if (!in_array((string) $class_name, flzags_default_grades(), true)) {
            return false;
        }
    }

    return true;
}

function flzags_normalize_class_name(string $class_name): string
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

    if (in_array($class_name, flzags_default_grades(), true)) {
        return $class_name;
    }

    return '';
}

function flzags_class_label(string $class_name): string
{
    $class_name = flzags_normalize_class_name($class_name);

    return $class_name;
}

function flzags_class_options(): array
{
    $options = array();

    foreach (flzags_get_classes() as $class_name) {
        $options[$class_name] = flzags_class_label($class_name);
    }

    return $options;
}

function flzags_allowed_grades_label(string $allowed_grades): string
{
    $allowed_grades = flzags_sanitize_allowed_grades($allowed_grades);
    if ($allowed_grades === '') {
        return 'alle Jahrgänge';
    }

    return implode(
        ', ',
        array_map(
            'flzags_grade_label',
            explode(',', $allowed_grades)
        )
    );
}

function flzags_grade_label(string $grade_key): string
{
    $grade_key = flzags_extract_grade_key($grade_key);

    return $grade_key !== '' ? 'Klasse ' . $grade_key : '';
}

function flzags_grade_options(): array
{
    $options = array();

    foreach (flzags_default_grades() as $grade_key) {
        $options[$grade_key] = flzags_grade_label($grade_key);
    }

    return $options;
}

function flzags_extract_grade_key(string $class_name): string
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

function flzags_is_valid_class(string $class_name): bool
{
    return in_array(flzags_normalize_class_name($class_name), flzags_get_classes(), true);
}

function flzags_sanitize_allowed_grades($value): string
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
        $grade_key = flzags_extract_grade_key($item);
        if (in_array($grade_key, flzags_default_grades(), true)) {
            $allowed[] = $grade_key;
        }
    }

    return implode(',', array_values(array_unique($allowed)));
}

function flzags_grade_is_allowed(string $class_name, string $allowed_grades, bool $only_grade_7): bool
{
    $grade_key = flzags_extract_grade_key($class_name);

    if ($only_grade_7 && $grade_key !== '7') {
        return false;
    }

    $allowed_grades = flzags_sanitize_allowed_grades($allowed_grades);
    if ($allowed_grades === '') {
        return true;
    }

    $allowed = array_map('trim', explode(',', $allowed_grades));
    return in_array($grade_key, $allowed, true);
}

function flzags_weekdays(): array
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

function flzags_weekday_label($weekday): string
{
    $weekdays = flzags_weekdays();
    $weekday = (int) $weekday;
    return $weekdays[$weekday] ?? '';
}

function flzags_status_labels(): array
{
    return array(
		'active' => 'aktiv',
        'withdrawn' => 'widerrufen',
        'cancelled' => 'abgesagt',
        'waitlist' => 'Warteliste',
    );
}

function flzags_status_label(string $status): string
{
    $labels = flzags_status_labels();
    return $labels[$status] ?? $status;
}

function flzags_registration_retention_months(): int
{
    return flzlib_clamped_int_option('flzags_registration_retention_months', 24, 1, 120);
}

function flzags_unconfirmed_registration_release_hours(): int
{
    return flzlib_clamped_int_option('flzags_unconfirmed_registration_release_hours', 48, 1, 720);
}

function flzags_unconfirmed_registration_warning_hours(): int
{
    return max(0, min(flzags_unconfirmed_registration_release_hours() - 1, absint(get_option('flzags_unconfirmed_registration_warning_hours', 24))));
}

/**
 * Das ursprüngliche Anmeldedatum ist die alleinige Fristbasis; Statusänderungen
 * verlängern die Speicherung personenbezogener Daten nicht.
 */
function flzags_registration_retention_cutoff(): string
{
    return current_datetime()
        ->modify('-' . flzags_registration_retention_months() . ' months')
        ->format('Y-m-d H:i:s');
}

function flzags_format_time(?string $time): string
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

function flzags_admin_url(array $args = array()): string
{
    return add_query_arg($args, admin_url('admin.php'));
}

function flzags_notice(string $message, string $type = 'success'): string
{
    if (function_exists( 'flzlib_ui' )) {
        return flzlib_ui()->notice($message, $type);
    }

    $class = $type === 'error' ? 'notice notice-error' : 'notice notice-success';
    return '<div class="' . esc_attr($class) . '"><p>' . esc_html($message) . '</p></div>';
}

function flzags_course_image_url($image_url): string
{
    $image_url = trim((string) $image_url);
    if ($image_url !== '') {
        return esc_url($image_url);
    }

    return esc_url(FLZAGS_URL . 'assets/img/default-course.svg');
}

/**
 * Ermittelt die WordPress-Seite, die als öffentliche AG-Detailseite dient.
 */
function flzags_course_detail_page_id(object $course): int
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
function flzags_course_detail_url(object $course): string
{
    $detail_page_id = flzags_course_detail_page_id($course);
    if ($detail_page_id <= 0) {
        return '';
    }

    $permalink = get_permalink($detail_page_id);
    return is_string($permalink) ? $permalink : '';
}

/**
 * Liefert die explizit eingestellte AG-Hauptseite.
 */
function flzags_configured_detail_parent_page_id(): int
{
    $page_id = absint(get_option('flzags_parent_page_id', 0));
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
function flzags_detect_detail_parent_page_id(): int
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
function flzags_detail_parent_page_id(): int
{
    $configured_page_id = flzags_configured_detail_parent_page_id();
    if ($configured_page_id > 0) {
        return $configured_page_id;
    }

    return flzags_detect_detail_parent_page_id();
}

function flzags_page_status_label(string $status): string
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
function flzags_page_label(int $page_id): string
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
    return $path . ' (' . flzags_page_status_label($page->post_status) . ')';
}

function flzags_demo_courses(): array
{
    $courses = array();
    foreach (flzags_demo_source_pages() as $index => $page) {
        $course = flzags_demo_course_from_page($page, $index);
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
function flzags_demo_source_pages(): array
{
    $parent_id = flzags_detail_parent_page_id();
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

function flzags_demo_course_from_page(WP_Post $page, int $index): array
{
    $plain = flzags_page_plain_text((string) $page->post_content);
    $allowed_grades = flzags_allowed_grades_from_demo_text(
        flzags_extract_labeled_value($plain, 'Jahrgang')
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
        'slots' => flzags_demo_slots_from_page_text($plain),
    );
}

function flzags_page_plain_text(string $content): string
{
    $content = str_replace(array('</td>', '</tr>', '</p>', '<br>', '<br/>', '<br />'), ' ', $content);
    $plain = wp_strip_all_tags($content);
    $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
    $plain = str_replace("\xc2\xa0", ' ', $plain);

    return trim((string) preg_replace('/\s+/u', ' ', $plain));
}

function flzags_extract_labeled_value(string $plain, string $label): string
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

function flzags_allowed_grades_from_demo_text(string $value): string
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

    return flzags_sanitize_allowed_grades($grades);
}

function flzags_demo_slots_from_page_text(string $plain): array
{
    $time_text = flzags_extract_labeled_value($plain, 'Zeit');
    if ($time_text === '') {
        $time_text = $plain;
    }

    $pattern = '/(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag)\s+(\d{1,2})[:.](\d{2})\s*(?:–|—|-|bis)\s*(\d{1,2})[:.](\d{2})/ui';
    if (!preg_match_all($pattern, $time_text, $matches, PREG_SET_ORDER)) {
        return array();
    }

    $slots = array();
    $room = '';
    $max_participants = flzags_demo_max_participants($plain);
    foreach ($matches as $match) {
        $weekday = flzags_weekday_from_label((string) $match[1]);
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

function flzags_weekday_from_label(string $label): int
{
    $label = strtolower($label);
    foreach (flzags_weekdays() as $weekday => $weekday_label) {
        if ($label === strtolower($weekday_label)) {
            return (int) $weekday;
        }
    }

    return 0;
}

function flzags_demo_max_participants(string $plain): int
{
    $value = flzags_extract_labeled_value($plain, 'Anzahl Teilnehmende');
    if ($value === '' || !preg_match_all('/\d+/', $value, $matches)) {
        return 0;
    }

    return max(array_map('intval', $matches[0]));
}

/**
 * Zählt aktive Anmeldungen für einen Slot.
 */
function flzags_count_reserved_registrations(int $slot_id): int
{
    return FLZAGS_Registration::count_reserved_for_slot($slot_id);
}

/**
 * Verweigert eine weitere aktive Anmeldung, wenn der bereits gesperrte Slot voll ist.
 *
 * Der Aufrufer muss den Slot innerhalb einer Transaktion mit FOR UPDATE geladen haben,
 * damit Zählung und anschließendes Speichern nicht konkurrieren können.
 */
function flzags_assert_slot_capacity_available(object $slot): void
{
    $max_participants = (int) ($slot->max_participants ?? 0);
    if ($max_participants <= 0) {
        return;
    }

    $taken = flzags_count_reserved_registrations((int) $slot->id);
    if ($taken >= $max_participants) {
        throw new UnexpectedValueException('Dieser AG-Slot ist inzwischen ausgebucht.');
    }
}

/**
 * Liefert die öffentlichen Slots eines Schuljahres.
 *
 * @return object[]
 */
function flzags_get_public_slots(string $school_year): array
{
    return FLZAGS_Slot::find_public_for_school_year($school_year);
}

function flzags_assert_admin_permission(): void
{
    if (!current_user_can(flzags_manage_capability())) {
        wp_die(esc_html__('Keine Berechtigung.', 'flz-ags'));
    }
}

function flzags_assert_ajax_permission(): void
{
    if (!current_user_can(flzags_manage_capability())) {
        wp_send_json_error(array('message' => 'Keine Berechtigung.'), 403);
    }
}

function flzags_is_manager(): bool
{
    return current_user_can(flzags_manage_capability());
}

function flzags_can_view_all_registrations(): bool
{
    return flzags_is_manager() || current_user_can(flzags_view_all_registrations_capability());
}

function flzags_assert_registration_read_permission(): void
{
    if (!flzags_can_view_all_registrations() && !current_user_can(flzags_view_assigned_courses_capability())) {
        wp_die(esc_html__('Keine Berechtigung.', 'flz-ags'));
    }
}

/**
 * Loggt einen Fehler und leitet mit einem fachlichen Fehlercode zurück in den Admin-Bereich.
 */
function flzags_redirect_admin_error(Throwable $error, string $context, string $code, array $args): void
{
    flzags_log_error($error, $context);
    $args['flzags_error'] = $code;
    flzags_safe_redirect(flzags_admin_url($args));
}

function flzags_course_csv_notice_key(): string
{
    return 'flzags_course_csv_notice_' . get_current_user_id();
}

function flzags_course_csv_report_key(): string
{
    return 'flzags_course_csv_report_' . get_current_user_id();
}

function flzags_course_csv_dry_run_report_key(): string
{
    return 'flzags_course_csv_dry_run_' . get_current_user_id();
}

function flzags_registration_csv_report_key(): string
{
    return 'flzags_registration_csv_report_' . get_current_user_id();
}

function flzags_registration_csv_dry_run_report_key(): string
{
    return 'flzags_registration_csv_dry_run_' . get_current_user_id();
}
