<?php

defined('ABSPATH') || exit;

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Erstellt die modellbasierten AG-Tabellen.
 *
 * Die Tabellenstruktur liegt ausschließlich in den Modellklassen. Diese Datei
 * koordiniert nur Aktivierung und Versionswechsel des Plugins.
 */
function flzags_create_model_tables(): void
{
    FLZAGS_Course::create_table();
    FLZAGS_Slot::create_table();
    FLZAGS_Registration::create_table();
}

/**
 * Aktiviert das AG-Plugin und legt fehlende Standardoptionen an.
 */
function flzags_activate(): void
{
    flzags_maybe_upgrade();
    flzags_create_leader_role();
    flzags_create_administration_role();
    add_option('flzags_current_school_year', flzags_default_school_year());
    add_option('flzags_classes', flzags_default_classes());
    add_option('flzags_parent_page_id', flzags_detect_detail_parent_page_id());
    add_option('flzags_registration_retention_enabled', 0);
    add_option('flzags_registration_retention_months', 24);
    add_option('flzags_unconfirmed_registration_release_enabled', 0);
    add_option('flzags_unconfirmed_registration_release_hours', 48);
    add_option('flzags_unconfirmed_registration_warning_hours', 24);
    add_option('flzags_period_mode', 'school_year');
    add_option('flzags_registration_grade_7_exclusive_start', '');
    add_option('flzags_registration_grade_7_exclusive_days', 7);
    if ((bool) get_option('flzags_registration_retention_enabled', 0)) {
        flzags_schedule_registration_cleanup();
    }
    if ((bool) get_option('flzags_unconfirmed_registration_release_enabled', 0)) {
        flzags_schedule_unconfirmed_registration_release();
    }
}

/**
 * Führt kleine Upgrade-Schritte ohne eigene SQL-Schicht aus.
 */
function flzags_maybe_upgrade(): void
{
    flzags_migrate_legacy_prefix();
    $installed = (string) get_option('flzags_db_version', '');
    if (version_compare($installed, FLZAGS_DB_VERSION, '>=')) {
        return;
    }

    if (flzags_registration_table_exists()) {
        if (version_compare($installed, '2.0.0', '<')) {
            flzags_upgrade_registration_identity_v2();
        }
    }
    if (version_compare($installed, '2.4.0', '<')) {
        flzags_upgrade_record_uuids();
    }
    flzags_create_model_tables();
    if (version_compare($installed, '2.4.0', '<')) {
        flzags_upgrade_record_uuids();
    }

    if (version_compare($installed, '2.1.0', '<')) {
        flzags_upgrade_leader_assignment_and_multiple_registrations_v21();
    }

    if (get_option('flzags_current_school_year', '') === '') {
        add_option('flzags_current_school_year', flzags_default_school_year());
    }

    $classes = get_option('flzags_classes', array());
    $classes = is_array($classes) ? flzags_normalize_classes($classes) : array();
    if (flzags_classes_are_grade_only($classes)) {
        $classes = flzags_default_classes();
    }
    update_option('flzags_classes', !empty($classes) ? $classes : flzags_default_classes(), false);

    if (get_option('flzags_parent_page_id', null) === null) {
        add_option('flzags_parent_page_id', flzags_detect_detail_parent_page_id());
    }

    add_option('flzags_registration_retention_enabled', 0);
    add_option('flzags_registration_retention_months', 24);
    add_option('flzags_unconfirmed_registration_release_enabled', 0);
    add_option('flzags_unconfirmed_registration_release_hours', 48);
    add_option('flzags_unconfirmed_registration_warning_hours', 24);
    add_option('flzags_multiple_registrations_enabled', 0);
    add_option('flzags_registration_form_notice', '');
    flzags_create_leader_role();
    flzags_create_administration_role();
    add_option('flzags_period_mode', 'school_year');
    add_option('flzags_registration_grade_7_exclusive_start', '');
    add_option('flzags_registration_grade_7_exclusive_days', 7);
    if ((bool) get_option('flzags_registration_retention_enabled', 0)) {
        flzags_schedule_registration_cleanup();
    }
    if ((bool) get_option('flzags_unconfirmed_registration_release_enabled', 0)) {
        flzags_schedule_unconfirmed_registration_release();
    }

    // Frühere lokale Fallback-Mails enthielten Formularwerte dauerhaft.
    // Seit 0.6.0 bleibt nur noch ein kurzlebiger, datensparsamer Transient.
    delete_option('flzags_mock_confirmation_mails');

    update_option('flzags_db_version', FLZAGS_DB_VERSION, false);
}

function flzags_upgrade_record_uuids(): void
{
    global $wpdb;
    foreach (array('flzags_courses', 'flzags_slots', 'flzags_registrations') as $suffix) {
        $table = esc_sql( $wpdb->prefix . $suffix );
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) { throw new RuntimeException('Ungültiger Tabellenname.'); }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
        if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) { continue; }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
        if (null === $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'record_uuid')) && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD record_uuid char(36) NULL', $table))) { throw new RuntimeException('Die Datensatz-ID konnte nicht ergänzt werden.'); }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id FROM %i WHERE record_uuid IS NULL OR record_uuid = '' ORDER BY id ASC", $table));
        if (!is_array($rows)) { throw new RuntimeException('Datensätze für die UUID-Migration konnten nicht gelesen werden.'); }
        foreach ($rows as $row) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
            if (false === $wpdb->query($wpdb->prepare("UPDATE %i SET record_uuid = %s WHERE id = %d AND (record_uuid IS NULL OR record_uuid = '')", $table, wp_generate_uuid4(), (int) $row->id))) { throw new RuntimeException('Eine Datensatz-ID konnte nicht gespeichert werden.'); }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
        if (null === $wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'record_uuid')) && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD UNIQUE KEY record_uuid (record_uuid)', $table))) { throw new RuntimeException('Der UUID-Index konnte nicht angelegt werden.'); }
    }
}

function flzags_create_leader_role(): void
{
    $role = get_role(flzags_leader_role_slug());
    if (!$role instanceof WP_Role) {
        add_role(
            flzags_leader_role_slug(),
            'AG-Leiter',
            array('read' => true, flzags_view_assigned_courses_capability() => true)
        );
        return;
    }
    $role->add_cap('read');
    $role->add_cap(flzags_view_assigned_courses_capability());
}

function flzags_create_administration_role(): void
{
    $role = get_role(flzags_administration_role_slug());
    if (!$role instanceof WP_Role) {
        add_role(
            flzags_administration_role_slug(),
            'AG-Verwaltung',
            array('read' => true, flzags_view_all_registrations_capability() => true)
        );
        return;
    }
    $role->add_cap('read');
    $role->add_cap(flzags_view_all_registrations_capability());
}

function flzags_upgrade_leader_assignment_and_multiple_registrations_v21(): void
{
    global $wpdb;

    $course_table = esc_sql( $wpdb->prefix . 'flzags_courses' );
    $registration_table = esc_sql( $wpdb->prefix . 'flzags_registrations' );

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Feste Plugin-Tabellennamen mit WordPress-Präfix.
    if (null === $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $course_table LIKE %s", 'leader_user_id'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $course_table ADD leader_user_id bigint(20) unsigned NULL AFTER leader_name")) {
            throw new RuntimeException('Der AG-Tabelle konnte keine WordPress-Leitungszuordnung hinzugefügt werden.');
        }
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Indexname wird gebunden.
    if (null === $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM $course_table WHERE Key_name = %s", 'leader_user_id'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $course_table ADD KEY leader_user_id (leader_user_id)")) {
            throw new RuntimeException('Der Index für die AG-Leitungszuordnung konnte nicht eingerichtet werden.');
        }
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Indexname wird gebunden.
    if (null !== $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM $registration_table WHERE Key_name = %s", 'active_student_key'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $registration_table DROP INDEX active_student_key")) {
            throw new RuntimeException('Die bisherige globale AG-Anmeldungseindeutigkeit konnte nicht umgestellt werden.');
        }
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Indexname wird gebunden.
    if (null === $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM $registration_table WHERE Key_name = %s", 'active_student_course_key'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $registration_table ADD UNIQUE KEY active_student_course_key (active_student_key, course_id)")) {
            throw new RuntimeException('Die Eindeutigkeit je AG konnte nicht eingerichtet werden.');
        }
    }
}

function flzags_registration_table_exists(): bool
{
    global $wpdb;

    $table = esc_sql( $wpdb->prefix . 'flzags_registrations' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
    return $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
}

/**
 * Ergänzt die globale aktive Schüler-Eindeutigkeit additiv und idempotent.
 */
function flzags_upgrade_registration_identity_v2(): void
{
    global $wpdb;

    $table = esc_sql( $wpdb->prefix . 'flzags_registrations' );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Nutzwert wird gebunden.
    if (null === $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s", 'student_key'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $table ADD student_key char(64) NULL AFTER updated_at")) {
            throw new RuntimeException('Der AG-Anmeldetabelle konnte kein Schüler-Schlüssel hinzugefügt werden.');
        }
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Nutzwert wird gebunden.
    if (null === $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s", 'active_student_key'))) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $table ADD active_student_key char(64) NULL AFTER student_key")) {
            throw new RuntimeException('Der AG-Anmeldetabelle konnte kein Aktivschlüssel hinzugefügt werden.');
        }
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
    $rows = $wpdb->get_results("SELECT id, school_year, class_name, student_first_name, student_last_name, status FROM $table ORDER BY id ASC");
    if (!is_array($rows)) {
        throw new RuntimeException('Die AG-Anmeldungen konnten für das Schema-Upgrade nicht gelesen werden.');
    }

    $active = array();
    foreach ($rows as $row) {
        $key = flzags_registration_student_key(
            (string) $row->school_year,
            (string) $row->class_name,
            (string) $row->student_first_name,
            (string) $row->student_last_name
        );
        $active_key = 'active' === (string) $row->status ? $key : null;
        if (null !== $active_key && isset($active[$active_key])) {
            throw new RuntimeException('Der AG-Bestand enthält mehrere aktive Anmeldungen derselben Schüler*in im selben Schuljahr.');
        }
        if (null !== $active_key) {
            $active[$active_key] = true;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Interner, vorbereiteter Datenbankzugriff; Tabellennamen validiert, Werte per prepare() gebunden.
        if (false === $wpdb->update(
            $table,
            array('student_key' => $key, 'active_student_key' => $active_key),
            array('id' => (int) $row->id)
        )) {
            throw new RuntimeException('Ein AG-Anmeldungsschlüssel konnte nicht gespeichert werden.');
        }
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
    if (false === $wpdb->query("ALTER TABLE $table MODIFY student_key char(64) NOT NULL")) {
        throw new RuntimeException('Der AG-Schüler-Schlüssel konnte nicht verpflichtend gesetzt werden.');
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix; der Nutzwert wird gebunden.
    $index = $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM $table WHERE Key_name = %s", 'active_student_key'));
    if (null === $index) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Fester Plugin-Tabellenname mit WordPress-Präfix.
        if (false === $wpdb->query("ALTER TABLE $table ADD UNIQUE KEY active_student_key (active_student_key)")) {
            throw new RuntimeException('Die globale Eindeutigkeit aktiver AG-Anmeldungen konnte nicht eingerichtet werden.');
        }
    }
}

function flzags_schedule_registration_cleanup(): void
{
    if (!wp_next_scheduled('flzags_daily_registration_cleanup')) {
        $scheduled = wp_schedule_event(
            time() + HOUR_IN_SECONDS,
            'daily',
            'flzags_daily_registration_cleanup',
            array(),
            true
        );
        if (is_wp_error($scheduled) || false === $scheduled) {
            throw new RuntimeException('Der tägliche Löschtermin konnte nicht eingerichtet werden.');
        }
    }
}

function flzags_unschedule_registration_cleanup(): void
{
    $cleared = wp_clear_scheduled_hook('flzags_daily_registration_cleanup', array(), true);
    if (is_wp_error($cleared) || false === $cleared) {
        throw new RuntimeException('Der tägliche Löschtermin konnte nicht entfernt werden.');
    }
}

function flzags_schedule_unconfirmed_registration_release(): void
{
    if (!wp_next_scheduled('flzags_hourly_unconfirmed_registration_release')) {
        $scheduled = wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'flzags_hourly_unconfirmed_registration_release', array(), true);
        if (is_wp_error($scheduled) || false === $scheduled) {
            throw new RuntimeException('Der stündliche Freigabetermin konnte nicht eingerichtet werden.');
        }
    }
}

function flzags_unschedule_unconfirmed_registration_release(): void
{
    $cleared = wp_clear_scheduled_hook('flzags_hourly_unconfirmed_registration_release', array(), true);
    if (is_wp_error($cleared) || false === $cleared) {
        throw new RuntimeException('Der stündliche Freigabetermin konnte nicht entfernt werden.');
    }
}

/** Deaktivierung beendet nur den Cron-Termin und löscht keine Fachdaten. */
function flzags_deactivate(): void
{
    try {
        flzags_unschedule_registration_cleanup();
        flzags_unschedule_unconfirmed_registration_release();
    } catch (Throwable $error) {
        if (class_exists('flzlib_db_objects\\FlzlibDbObjectsException')) {
            flzags_log_error($error, 'Entfernen des AG-Löschtermins bei Deaktivierung');
        } else {
            wp_trigger_error( 'flzags_deactivate', '[flz_ags] Der tägliche Löschtermin konnte bei der Deaktivierung nicht entfernt werden.', E_USER_WARNING );
        }
    }
}

/**
 * Benennt einmalig und idempotent die persistenten Artefakte des alten
 * Präfixes flz_ags_ auf flzags_ um (Optionen, Cron-Hooks, Tabellen, Rollen).
 * Die Logik liegt zentral in flz_db_objects (FlzlibPrefixMigration).
 */
function flzags_migrate_legacy_prefix(): void
{
    if (!class_exists('FlzlibPrefixMigration')) {
        return;
    }
    (new FlzlibPrefixMigration('flz_ags_', 'flzags_', 'flzags_legacy_prefix_migrated'))
        ->run(array(FlzlibPrefixMigration::SECTION_OPTIONS, FlzlibPrefixMigration::SECTION_CRON, FlzlibPrefixMigration::SECTION_TABLES, FlzlibPrefixMigration::SECTION_ROLES));
}
