<?php

defined( 'ABSPATH' ) || exit;
// Alle POST-Pfade laufen durch assert_admin_permission() und check_admin_referer() im jeweiligen Handler; der Sniff erkennt die zentrale Nonce-Prüfung nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing
// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

trait FLZAGS_Csv_Trait
{
    public function handle_export_courses_csv(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_export_courses_csv');

        $school_year = isset($_GET['school_year'])
            ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year'])))
            : flzags_current_school_year();
        try {
            $courses = $this->get_courses($school_year, false);
            $rows = FLZAGS_Course_CSV::export_course_rows(
                $courses,
                static function (int $detail_page_id): string {
                    $path = get_page_uri($detail_page_id);
                    if (!is_string($path) || '' === trim($path)) {
                        throw new UnexpectedValueException('Eine verknüpfte AG-Detailseite besitzt keinen exportierbaren Seitenpfad.');
                    }
                    return $path;
                }
            );
            flzlib_db_objects_send_csv_download(
                FLZAGS_Course_CSV::course_header(),
                $rows,
                'flz-ags-' . sanitize_file_name($school_year) . '.csv'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Erstellen des AG-/Slot-CSV-Exports',
                'course-export',
                array('page' => 'flz-ags', 'school_year' => $school_year)
            );
        }
    }

    /** Streamt die Termine des gewählten Schuljahrs getrennt von den AG-Stammdaten. */
    public function handle_export_slots_csv(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_export_slots_csv');
        $school_year = isset($_GET['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year']))) : flzags_current_school_year();
        try {
            $courses = $this->get_courses($school_year, false);
            flzlib_db_objects_send_csv_download(
                FLZAGS_Course_CSV::slot_header(),
                FLZAGS_Course_CSV::export_slot_rows($courses, fn(int $course_id): array => $this->get_course_slots($course_id, true)),
                'flz-ag-termine-' . sanitize_file_name($school_year) . '.csv'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error($error, 'Erstellen des AG-Termin-CSV-Exports', 'slot-export', array('page' => 'flz-ags', 'school_year' => $school_year));
        }
    }

    /**
     * Importiert alle brauchbaren Teile einer versionierten AG-/Slot-CSV-Datei.
     */
    public function handle_import_courses_csv(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_import_courses_csv');

        $mode = $this->read_course_csv_post_mode();
        $school_year = $mode['school_year'];
        try {
            if ($mode['is_import']) {
                $this->stage_courses_csv_upload($mode);
            } else {
                $this->apply_staged_courses_csv($mode);
            }
        } catch (Throwable $error) {
            if ($error instanceof UnexpectedValueException || $error instanceof InvalidArgumentException) {
                set_transient($this->course_csv_notice_key(), $error->getMessage(), 5 * MINUTE_IN_SECONDS);
            }
            $this->redirect_admin_error(
                $error,
                'Prüfen oder Importieren der AG-/Slot-CSV-Datei',
                'course-import',
                array('page' => 'flz-ags', 'school_year' => $school_year)
            );
        }
    }

    /**
     * Liest und validiert die POST-Parameter des CSV-Imports.
     *
     * @return array{is_import: bool, school_year_mode: string, target_school_year: string, school_year: string}
     */
    private function read_course_csv_post_mode(): array
    {
        $is_import = isset($_POST['submit_csv']);
        $is_confirmation = isset($_POST['confirm_course_csv_import']);
        $school_year_mode = isset($_POST['school_year_mode'])
            ? sanitize_key(wp_unslash($_POST['school_year_mode']))
            : 'preserve';
        if (!in_array($school_year_mode, array('preserve', 'replace'), true)) {
            $school_year_mode = 'preserve';
        }
        $target_school_year = isset($_POST['target_school_year'])
            ? sanitize_text_field(wp_unslash($_POST['target_school_year']))
            : flzags_default_school_year();
        $school_year = isset($_POST['school_year'])
            ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['school_year'])))
            : flzags_current_school_year();
        if (!$is_import && !$is_confirmation) {
            wp_die(esc_html__('Ungültige CSV-Aktion.', 'flz-ags'));
        }
        return array(
            'is_import' => $is_import,
            'school_year_mode' => $school_year_mode,
            'target_school_year' => $target_school_year,
            'school_year' => $school_year,
        );
    }

    /**
     * Prüft eine hochgeladene CSV-Datei und legt den geprüften Stand staging-sicher ab.
     *
     * @param array{school_year_mode: string, target_school_year: string, school_year: string} $mode POST-Modus.
     */
    private function stage_courses_csv_upload(array $mode): void
    {
        $this->assert_course_csv_upload();
        $raw_csv = flzlib_db_objects_read_uploaded_csv('course-csv', 'Einlesen der AG-/Termin-CSV-Datei', false);
        $parsed = FLZAGS_Course_CSV::is_slot_csv($raw_csv)
            ? $this->slot_csv_import_data(FLZAGS_Course_CSV::parse_slot_csv($raw_csv))
            : FLZAGS_Course_CSV::parse_tolerant($raw_csv);
        if ('replace' === $mode['school_year_mode']) {
            $parsed = FLZAGS_Course_CSV::remap_school_year($parsed, $mode['target_school_year']);
        }
        $plan = $this->build_course_csv_import_plan($parsed['courses'], $parsed['warnings']);
        set_transient($this->course_csv_dry_run_report_key(), array(
            'courses_created' => (int) $plan['courses_created'],
            'courses_updated' => (int) $plan['courses_updated'],
            'slots_created' => (int) $plan['slots_created'],
            'slots_updated' => (int) $plan['slots_updated'],
            'warnings' => array_values(array_map('strval', (array) $plan['warnings'])),
        ), 15 * MINUTE_IN_SECONDS);
        $stage = array(
            'parsed' => $parsed,
            'school_year_mode' => $mode['school_year_mode'],
            'target_school_year' => $mode['target_school_year'],
            'school_year' => $mode['school_year'],
        );
        FlzlibCsvImportStage::store('flzags:courses', get_current_user_id(), $stage, hash('sha256', serialize($stage)), 15 * MINUTE_IN_SECONDS);
        flzags_safe_redirect(flzags_admin_url(array(
            'page' => 'flz-ags',
            'school_year' => 'replace' === $mode['school_year_mode'] ? $mode['target_school_year'] : $mode['school_year'],
            'csv_checked' => 1,
        )));
    }

    /**
     * Wendet einen zuvor geprüften und staging-gesicherten CSV-Stand in einer Transaktion an.
     *
     * @param array{school_year_mode: string, target_school_year: string, school_year: string} $mode POST-Modus.
     */
    private function apply_staged_courses_csv(array $mode): void
    {
        $stored_stage = FlzlibCsvImportStage::consume('flzags:courses', get_current_user_id());
        if (!is_array($stored_stage) || !isset($stored_stage['rows'], $stored_stage['proof']) || !is_array($stored_stage['rows'])) {
            throw new UnexpectedValueException('Der geprüfte CSV-Stand ist abgelaufen. Bitte prüfen Sie die Datei erneut.');
        }
        $stage = $stored_stage['rows'];
        if (!hash_equals((string) $stored_stage['proof'], hash('sha256', serialize($stage))) || !isset($stage['parsed']) || !is_array($stage['parsed'])) {
            throw new UnexpectedValueException('Der geprüfte CSV-Stand ist ungültig. Bitte prüfen Sie die Datei erneut.');
        }
        $parsed = $stage['parsed'];
        $school_year_mode = isset($stage['school_year_mode']) ? (string) $stage['school_year_mode'] : 'preserve';
        $target_school_year = isset($stage['target_school_year']) ? (string) $stage['target_school_year'] : flzags_default_school_year();
        $school_year = isset($stage['school_year']) ? (string) $stage['school_year'] : flzags_current_school_year();
        $plan = null;
        FLZAGS_Model::transaction(
            function () use ($parsed, &$plan): void {
                $plan = $this->build_course_csv_import_plan($parsed['courses'], $parsed['warnings']);
                $this->apply_course_csv_import_plan($plan);
            },
            'Importieren von AGs und Terminen aus CSV'
        );
        if (!is_array($plan)) {
            throw new RuntimeException('Der AG-CSV-Import konnte keinen Verarbeitungsbericht erstellen.');
        }
        $report = array(
            'courses_created' => (int) $plan['courses_created'],
            'courses_updated' => (int) $plan['courses_updated'],
            'slots_created' => (int) $plan['slots_created'],
            'slots_updated' => (int) $plan['slots_updated'],
            'warnings' => array_values(array_map('strval', (array) $plan['warnings'])),
            'school_year_note' => 'replace' === $school_year_mode
                ? 'Alle importierten AGs wurden dem Schuljahr ' . $target_school_year . ' zugeordnet.'
                : 'Die Schuljahre aus der CSV wurden beibehalten.',
        );
        set_transient($this->course_csv_report_key(), $report, 10 * MINUTE_IN_SECONDS);
        flzags_safe_redirect(flzags_admin_url(array(
            'page' => 'flz-ags',
            'school_year' => 'replace' === $school_year_mode ? $target_school_year : $school_year,
            'csv_imported' => 1,
        )));
    }

    /** @param array<string,array{school_year:string,title:string,slots:array<int,array<string,mixed>>}> $slot_items @return array{courses:array<string,array{course:array<string,mixed>,slots:array<int,array<string,mixed>>}>,warnings:array<int,string>} */
    private function slot_csv_import_data(array $slot_items): array
    {
        $courses = array();
        $warnings = array();
        foreach ($slot_items as $key => $item) {
            $found = null;
            foreach ($this->get_courses($item['school_year'], false) as $candidate) {
                if (FLZAGS_Course_CSV::course_key((string) $candidate->school_year, (string) $candidate->slug) === $key) {
                    $found = $candidate;
                    break;
                }
            }
            if (!$found) {
                $warnings[] = 'Termine für AG „' . $item['title'] . '“ wurden übersprungen: Die AG existiert im angegebenen Zeitraum nicht.';
                continue;
            }
            $detail_path = !empty($found->detail_page_id) ? (string) get_page_uri((int) $found->detail_page_id) : '';
            $courses[$key] = array('course' => array(
                'school_year' => (string) $found->school_year, 'title' => (string) $found->title, 'slug' => (string) $found->slug,
                'short_description' => (string) $found->short_description, 'description' => (string) $found->description,
                'image_url' => (string) $found->image_url, 'detail_page_path' => $detail_path, 'category' => (string) $found->category,
                'leader_name' => (string) $found->leader_name, 'allowed_grades' => (string) $found->allowed_grades,
                'only_grade_7' => (int) $found->only_grade_7, 'is_active' => (int) $found->is_active,
                'is_visible' => (int) $found->is_visible, 'registration_open' => (int) $found->registration_open, 'sort_order' => (int) $found->sort_order,
            ), 'slots' => $item['slots']);
        }
        if (empty($courses)) { throw new UnexpectedValueException('Die Termin-CSV enthält keine Termine für vorhandene AGs.'); }
        return array('courses' => $courses, 'warnings' => $warnings);
    }

    /**
     * @param array<string,array{course:array<string,mixed>,slots:array<int,array<string,mixed>>}> $courses
     * @return array<string,mixed>
     */
    private function build_course_csv_import_plan(array $courses, array $warnings = array()): array
    {
        list($existing_by_key, $ambiguous_course_keys) = $this->build_existing_course_index($courses);

        $plan = array(
            'items' => array(),
            'courses_created' => 0,
            'courses_updated' => 0,
            'slots_created' => 0,
            'slots_updated' => 0,
            'warnings' => $warnings,
        );

        foreach ($courses as $key => $item) {
            if (isset($ambiguous_course_keys[$key])) {
                $plan['warnings'][] = 'AG „' . $key . '“ wurde übersprungen: Im vorhandenen Bestand gibt es diesen Schlüssel mehrfach.';
                continue;
            }
            $course_data = $this->resolve_course_detail_page($item['course'], (string) $key, $plan['warnings']);

            $course_uuid = (string) ($course_data['record_uuid'] ?? '');
            $existing_course = '' !== $course_uuid ? FLZAGS_Course::get_by_fields(array('record_uuid' => $course_uuid)) : ($existing_by_key[$key] ?? null);
            if ('' !== $course_uuid && isset($existing_by_key[$key]) && (!$existing_course instanceof FLZAGS_Course || $existing_by_key[$key]->id !== $existing_course->id)) {
                throw new UnexpectedValueException('Die Datensatz-ID widerspricht einer vorhandenen AG mit demselben Schlüssel.');
            }
            list($existing_slots_by_key, $ambiguous_slot_keys) = $existing_course instanceof FLZAGS_Course
                ? $this->build_existing_slot_index((int) $existing_course->id)
                : array(array(), array());

            $slot_plans = $this->plan_course_slots($item['slots'], (string) $key, $existing_course, $existing_slots_by_key, $ambiguous_slot_keys, $plan);

            $existing_course instanceof FLZAGS_Course ? ++$plan['courses_updated'] : ++$plan['courses_created'];
            $plan['items'][] = array(
                'data' => $course_data,
                'existing' => $existing_course,
                'slots' => $slot_plans,
            );
        }

        return $plan;
    }

    /**
     * Indiziert vorhandene AGs der Import-Schuljahre nach CSV-Schlüssel; mehrdeutige Schlüssel werden markiert.
     *
     * @param array<string,array<string,mixed>> $courses Import-AGs.
     * @return array{0:array<string,object>,1:array<string,bool>}
     */
    private function build_existing_course_index(array $courses): array
    {
        $existing_by_key = array();
        $ambiguous = array();
        $years = array_values(array_unique(array_map(
            static fn(array $item): string => (string) $item['course']['school_year'],
            array_values($courses)
        )));
        foreach ($years as $year) {
            foreach ($this->get_courses($year, false) as $existing_course) {
                $key = FLZAGS_Course_CSV::course_key((string) $existing_course->school_year, (string) $existing_course->slug);
                if (isset($existing_by_key[$key])) {
                    unset($existing_by_key[$key]);
                    $ambiguous[$key] = true;
                    continue;
                }
                if (!isset($ambiguous[$key])) {
                    $existing_by_key[$key] = $existing_course;
                }
            }
        }

        return array($existing_by_key, $ambiguous);
    }

    /**
     * Löst die Detailseite einer Import-AG auf und setzt detail_page_id im Datensatz.
     *
     * @param array<string,mixed> $course_data Rohe AG-Daten aus der CSV.
     * @param array<int,string> $warnings Referenz auf die Plan-Warnungen.
     * @return array<string,mixed> AG-Daten mit aufgelöstem detail_page_id.
     */
    private function resolve_course_detail_page(array $course_data, string $key, array &$warnings): array
    {
        $detail_page_path = (string) $course_data['detail_page_path'];
        unset($course_data['detail_page_path']);
        $detail_page = '' !== $detail_page_path ? get_page_by_path($detail_page_path, OBJECT, 'page') : null;
        if ('' !== $detail_page_path && !$detail_page instanceof WP_Post) {
            $warnings[] = 'AG „' . $key . '“ wurde ohne Detailseite importiert: Der Seitenpfad „' . $detail_page_path . '“ wurde nicht gefunden.';
        }
        try {
            $detail_page_id = $detail_page instanceof WP_Post
                ? $this->validate_detail_page_id((int) $detail_page->ID)
                : 0;
        } catch (UnexpectedValueException $error) {
            $detail_page_id = 0;
            $warnings[] = 'AG „' . $key . '“ wurde ohne Detailseite importiert: Die gefundene Seite ist nicht verwendbar.';
        }
        if (!empty($course_data['registration_open']) && $detail_page_id > 0 && get_post_status($detail_page_id) !== 'publish') {
            $detail_page_id = 0;
            $warnings[] = 'AG „' . $key . '“ wurde ohne Detailseite importiert: Die gefundene Seite ist nicht veröffentlicht.';
        }
        $course_data['detail_page_id'] = $detail_page_id;

        return $course_data;
    }

    /**
     * Indiziert vorhandene Termine einer AG nach CSV-Schlüssel; mehrdeutige Schlüssel werden markiert.
     *
     * @return array{0:array<string,object>,1:array<string,bool>}
     */
    private function build_existing_slot_index(int $course_id): array
    {
        $by_key = array();
        $ambiguous = array();
        foreach ($this->get_course_slots($course_id, true) as $existing_slot) {
            $slot_key = $this->course_csv_slot_key($existing_slot);
            if (isset($by_key[$slot_key])) {
                unset($by_key[$slot_key]);
                $ambiguous[$slot_key] = true;
                continue;
            }
            if (!isset($ambiguous[$slot_key])) {
                $by_key[$slot_key] = $existing_slot;
            }
        }

        return array($by_key, $ambiguous);
    }

    /**
     * Plant die Termine einer Import-AG gegen den vorhandenen Bestand.
     *
     * @param array<int,mixed> $slots Import-Terminzeilen.
     * @param array<string,object> $existing_slots_by_key Vorhandene Termine nach Schlüssel.
     * @param array<string,bool> $ambiguous_slot_keys Mehrdeutige vorhandene Terminschlüssel.
     * @param array<string,mixed> $plan Referenz auf den Plan zum Zählen und Warnen.
     * @return array<int,array{data:mixed,existing:mixed}> Terminpläne.
     */
    private function plan_course_slots(array $slots, string $key, $existing_course, array $existing_slots_by_key, array $ambiguous_slot_keys, array &$plan): array
    {
        $slot_plans = array();
        foreach ($slots as $slot_data) {
            $slot_key = $this->course_csv_slot_key($slot_data);
            if (isset($ambiguous_slot_keys[$slot_key])) {
                $plan['warnings'][] = 'Ein Termin der AG „' . $key . '“ wurde übersprungen: Im vorhandenen Bestand gibt es Wochentag, Zeiten und Raum mehrfach.';
                continue;
            }
            $slot_uuid = (string) ($slot_data['record_uuid'] ?? '');
            $existing_slot = '' !== $slot_uuid ? FLZAGS_Slot::get_by_fields(array('record_uuid' => $slot_uuid)) : ($existing_slots_by_key[$slot_key] ?? null);
            if ($existing_slot instanceof FLZAGS_Slot && (!$existing_course instanceof FLZAGS_Course || (int) $existing_slot->course_id !== (int) $existing_course->id)) {
                throw new UnexpectedValueException('Die Datensatz-ID des Termins gehört zu einer anderen AG.');
            }
            if ('' !== $slot_uuid && isset($existing_slots_by_key[$slot_key]) && (!$existing_slot instanceof FLZAGS_Slot || $existing_slots_by_key[$slot_key]->id !== $existing_slot->id)) {
                throw new UnexpectedValueException('Die Datensatz-ID widerspricht einem vorhandenen AG-Termin.');
            }
            $slot_plans[] = array('data' => $slot_data, 'existing' => $existing_slot);
            $existing_slot instanceof FLZAGS_Slot ? ++$plan['slots_updated'] : ++$plan['slots_created'];
        }

        return $slot_plans;
    }

    /**
     * @param array<string,mixed> $plan
     */
    private function apply_course_csv_import_plan(array $plan): void
    {
        $now = current_time('mysql');
        foreach ($plan['items'] as $item) {
            $course = $item['existing'] instanceof FLZAGS_Course ? $item['existing'] : new FLZAGS_Course();
            foreach ($item['data'] as $property => $value) {
                $course->{$property} = $value;
            }
            $course->updated_at = $now;
            if ($course->created_at === null) {
                $course->created_at = $now;
            }
            $course->save();

            foreach ($item['slots'] as $slot_item) {
                $slot = $slot_item['existing'] instanceof FLZAGS_Slot ? $slot_item['existing'] : new FLZAGS_Slot();
                foreach ($slot_item['data'] as $property => $value) {
                    $slot->{$property} = $value;
                }
                $slot->course_id = (int) $course->id;
                $slot->school_year = (string) $course->school_year;
                $slot->updated_at = $now;
                if ($slot->created_at === null) {
                    $slot->created_at = $now;
                }
                $slot->save();
            }
        }
    }

    private function course_csv_slot_key($slot): string
    {
        $value = static function ($source, string $field) {
            return is_array($source) ? ($source[$field] ?? '') : ($source->{$field} ?? '');
        };
        return implode('|', array(
            (int) $value($slot, 'weekday'),
            (string) $value($slot, 'start_time'),
            (string) $value($slot, 'end_time'),
            strtolower((string) $value($slot, 'room')),
        ));
    }

    private function course_csv_notice_key(): string
    {
        return 'flzags_course_csv_notice_' . get_current_user_id();
    }

    private function assert_course_csv_upload(): void
    {
        // Nonce und Berechtigung wurden im aufrufenden Admin-Handler bereits geprüft.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP stellt Fehlercode und temporären Uploadpfad bereit; gelesen wird die Datei anschließend durch den zentralen CSV-Helper.
        $upload_error = isset($_FILES['course-csv']['error']) ? (int) $_FILES['course-csv']['error'] : UPLOAD_ERR_NO_FILE;
        if (UPLOAD_ERR_OK === $upload_error) {
            return;
        }

        $messages = array(
            UPLOAD_ERR_INI_SIZE => 'Die CSV-Datei ist größer als die serverseitig erlaubte Uploadgröße.',
            UPLOAD_ERR_FORM_SIZE => 'Die CSV-Datei ist größer als die im Formular erlaubte Uploadgröße.',
            UPLOAD_ERR_PARTIAL => 'Die CSV-Datei wurde nur teilweise hochgeladen. Bitte erneut versuchen.',
            UPLOAD_ERR_NO_FILE => 'Bitte zuerst eine CSV-Datei auswählen.',
            UPLOAD_ERR_NO_TMP_DIR => 'Der Server kann derzeit keine Uploads zwischenspeichern.',
            UPLOAD_ERR_CANT_WRITE => 'Der Server konnte die hochgeladene CSV-Datei nicht zwischenspeichern.',
            UPLOAD_ERR_EXTENSION => 'Der CSV-Upload wurde durch eine Servererweiterung abgebrochen.',
        );
        throw new UnexpectedValueException($messages[$upload_error] ?? 'Der CSV-Upload ist mit einem unbekannten Fehler fehlgeschlagen.');
    }

    private function course_csv_report_key(): string
    {
        return 'flzags_course_csv_report_' . get_current_user_id();
    }

    private function course_csv_dry_run_report_key(): string
    {
        return 'flzags_course_csv_dry_run_' . get_current_user_id();
    }

    public function handle_import_registrations_csv(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_import_registrations_csv');
        $school_year = isset($_POST['school_year'])
            ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['school_year'])))
            : flzags_current_school_year();
        $is_import = isset($_POST['submit_csv']);
        $is_confirmation = isset($_POST['confirm_registration_csv_import']);
        if (!$is_import && !$is_confirmation) {
            wp_die(esc_html__('Ungültige CSV-Aktion.', 'flz-ags'));
        }

        try {
            if ($is_import) {
                $this->assert_registration_csv_upload();
                $parsed = FLZAGS_Registration_CSV::parse_tolerant(
                    flzlib_db_objects_read_uploaded_csv(
                        'registration-csv',
                        'Einlesen des Anmeldungs-Backups',
                        false
                    )
                );
                $stage = array('parsed' => $parsed, 'school_year' => $school_year);
                set_transient($this->registration_csv_dry_run_report_key(), array(
                    'valid' => count((array) $parsed['registrations']),
                    'warnings' => array_values(array_map('strval', (array) $parsed['warnings'])),
                ), 15 * MINUTE_IN_SECONDS);
                FlzlibCsvImportStage::store('flzags:registrations', get_current_user_id(), $stage, hash('sha256', serialize($stage)), 15 * MINUTE_IN_SECONDS);
                flzags_safe_redirect(flzags_admin_url(array(
                    'page' => 'flz-ags-registrations',
                    'school_year' => $school_year,
                    'csv_checked' => 1,
                )));
            }
            $stored_stage = FlzlibCsvImportStage::consume('flzags:registrations', get_current_user_id());
            if (!is_array($stored_stage) || !isset($stored_stage['rows'], $stored_stage['proof']) || !is_array($stored_stage['rows'])) {
                throw new UnexpectedValueException('Der geprüfte CSV-Stand ist abgelaufen. Bitte prüfen Sie die Datei erneut.');
            }
            $stage = $stored_stage['rows'];
            if (!hash_equals((string) $stored_stage['proof'], hash('sha256', serialize($stage))) || !isset($stage['parsed']) || !is_array($stage['parsed'])) {
                throw new UnexpectedValueException('Der geprüfte CSV-Stand ist ungültig. Bitte prüfen Sie die Datei erneut.');
            }
            $parsed = $stage['parsed'];
            $school_year = isset($stage['school_year']) ? (string) $stage['school_year'] : $school_year;
            $report = FLZAGS_Model::transaction(
                fn(): array => $this->apply_registration_csv_import($parsed),
                'Importieren von AG-Anmeldungen aus CSV'
            );
            set_transient($this->registration_csv_report_key(), $report, 10 * MINUTE_IN_SECONDS);
            flzags_safe_redirect(flzags_admin_url(array(
                'page' => 'flz-ags-registrations',
                'school_year' => $school_year,
                'csv_imported' => 1,
            )));
        } catch (Throwable $error) {
            if ($error instanceof UnexpectedValueException || $error instanceof InvalidArgumentException) {
                set_transient($this->registration_csv_report_key(), array(
                    'created' => 0,
                    'updated' => 0,
                    'skipped' => 0,
                    'warnings' => array($error->getMessage()),
                    'error' => true,
                ), 10 * MINUTE_IN_SECONDS);
            }
            $this->redirect_admin_error(
                $error,
                'Importieren des Anmeldungs-Backups',
                'registration-import',
                array('page' => 'flz-ags-registrations', 'school_year' => $school_year)
            );
        }
    }

    /** @param array{registrations:array<int,array<string,mixed>>,warnings:array<int,string>} $parsed */
    private function apply_registration_csv_import(array $parsed): array
    {
        $report = array(
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'warnings' => array_values(array_map('strval', $parsed['warnings'])),
        );
        $now = current_time('mysql');

        foreach ($parsed['registrations'] as $data) {
            $this->import_registration_csv_row($data, $now, $report);
        }

        return $report;
    }

    /**
     * Importiert eine einzelne Anmeldungs-Zeile des Backup-CSV und aktualisiert den Bericht.
     *
     * @param array<string,mixed> $data Geparste Zeilendaten.
     * @param array<string,mixed> $report Referenz auf den Import-Bericht.
     */
    private function import_registration_csv_row(array $data, string $now, array &$report): void
    {
        $line = (int) $data['source_line'];
        try {
            $slot = $this->find_registration_course_slot($data, $line, $report);
            if (!$slot instanceof FLZAGS_Slot) {
                return; // bereits als übersprungen im Bericht vermerkt.
            }

            $record = $this->build_registration_record($data, $now);
            $record['course_id'] = (int) $slot->course_id;
            $record['slot_id'] = (int) $slot->id;
            $uuid = (string) ($data['record_uuid'] ?? '');
            $existing = $this->find_existing_registration($record, $uuid);
            if ('' !== $uuid) {
                $record['record_uuid'] = $uuid;
            }
            if (!$this->assert_registration_row_allowed($record, $existing, $slot, $line, $report)) {
                return;
            }

            $registration = $existing instanceof FLZAGS_Registration ? $existing : new FLZAGS_Registration();
            foreach ($record as $property => $value) {
                $registration->{$property} = $value;
            }
            $registration->save();
            $existing instanceof FLZAGS_Registration ? ++$report['updated'] : ++$report['created'];
        } catch (UnexpectedValueException $error) {
            ++$report['skipped'];
            $report['warnings'][] = 'Zeile ' . $line . ' wurde übersprungen: ' . $error->getMessage();
        }
    }

    /**
     * Sucht AG und Slot zu einer Import-Zeile; bei Fehlschlag wird die Zeile übersprungen.
     *
     * @param array<string,mixed> $data Geparste Zeilendaten.
     * @param array<string,mixed> $report Referenz auf den Import-Bericht.
     */
    private function find_registration_course_slot(array $data, int $line, array &$report)
    {
        $course = FLZAGS_Course::find_by_school_year_and_slug(
            (string) $data['school_year'],
            sanitize_title((string) $data['course_slug'])
        );
        if (!$course instanceof FLZAGS_Course) {
            ++$report['skipped'];
            $report['warnings'][] = 'Zeile ' . $line . ' wurde übersprungen: Die AG „' . $data['course_slug'] . '“ existiert in ' . $data['school_year'] . ' nicht.';
            return null;
        }
        $slot = FLZAGS_Slot::find_for_backup_reference(
            (int) $course->id,
            (string) $data['school_year'],
            (int) $data['slot_weekday'],
            (string) $data['slot_start_time'],
            (string) $data['slot_end_time'],
            sanitize_text_field((string) $data['slot_room'])
        );
        if (!$slot instanceof FLZAGS_Slot) {
            ++$report['skipped'];
            $report['warnings'][] = 'Zeile ' . $line . ' wurde übersprungen: Der zugehörige Termin der AG „' . $course->title . '“ wurde nicht gefunden.';
            return null;
        }

        $slot = $this->get_slot_with_course((int) $slot->id, true);
        if (!$slot instanceof FLZAGS_Slot) {
            throw new UnexpectedValueException('Der zugehörige AG-Slot wurde nicht gefunden.');
        }

        return $slot;
    }

    /**
     * Baut den Speicherdatensatz einer Import-Zeile aus den geparsten Feldern.
     *
     * @param array<string,mixed> $data Geparste Zeilendaten.
     * @return array<string,mixed>
     */
    private function build_registration_record(array $data, string $now): array
    {
        return array(
            'school_year' => (string) $data['school_year'],
            'class_name' => sanitize_text_field((string) $data['class_name']),
            'grade_key' => sanitize_key((string) $data['grade_key']),
            'student_first_name' => sanitize_text_field((string) $data['student_first_name']),
            'student_last_name' => sanitize_text_field((string) $data['student_last_name']),
            'student_email' => sanitize_email((string) $data['student_email']),
            'status' => sanitize_key((string) $data['status']),
            'withdrawn_at' => '' !== $data['withdrawn_at'] ? (string) $data['withdrawn_at'] : null,
            'withdrawn_reason' => sanitize_textarea_field((string) $data['withdrawn_reason']),
            'consent_privacy' => (int) $data['consent_privacy'],
            'created_at' => '' !== $data['created_at'] ? (string) $data['created_at'] : $now,
            'updated_at' => '' !== $data['updated_at'] ? (string) $data['updated_at'] : $now,
        );
    }

    /**
     * Findet vorhandene Anmeldung per Datensatz-ID oder Backup-Abgleich.
     *
     * @param array<string,mixed> $record Speicherdatensatz.
     * @return FLZAGS_Registration|null
     */
    private function find_existing_registration(array $record, string $uuid)
    {
        $existing = '' !== $uuid
            ? FLZAGS_Registration::get_by_fields(array('record_uuid' => $uuid))
            : FLZAGS_Registration::find_backup_match($record);
        if ('' !== $uuid) {
            $matched_by_data = FLZAGS_Registration::find_backup_match($record);
            if ($matched_by_data instanceof FLZAGS_Registration && (!$existing instanceof FLZAGS_Registration || $matched_by_data->id !== $existing->id)) {
                throw new RuntimeException('Die Datensatz-ID widerspricht einer vorhandenen Anmeldung.');
            }
        }

        return $existing;
    }

    /**
     * Prüft Duplikat- und Kapazitätsregeln einer Import-Zeile; false bedeutet „Zeile überspringen“.
     *
     * @param array<string,mixed> $record Speicherdatensatz.
     * @param array<string,mixed> $report Referenz auf den Import-Bericht.
     */
    private function assert_registration_row_allowed(array $record, $existing, $slot, int $line, array &$report): bool
    {
        if ('active' !== $record['status']) {
            return true;
        }
        $active = flzags_multiple_registrations_enabled()
            ? FLZAGS_Registration::find_active_for_student_in_course(
                $record['school_year'],
                (int) $record['course_id'],
                $record['class_name'],
                $record['student_first_name'],
                $record['student_last_name']
            )
            : FLZAGS_Registration::find_active_for_student(
                $record['school_year'],
                $record['class_name'],
                $record['student_first_name'],
                $record['student_last_name']
            );
        if ($active instanceof FLZAGS_Registration && (!$existing instanceof FLZAGS_Registration || $active->id !== $existing->id)) {
            ++$report['skipped'];
            $report['warnings'][] = 'Zeile ' . $line . ' wurde übersprungen: Für diese Schüler*in besteht bereits eine andere aktive Anmeldung im Schuljahr.';
            return false;
        }

        if (!$existing instanceof FLZAGS_Registration || 'active' !== $existing->status) {
            $this->assert_slot_capacity_available($slot);
        }

        return true;
    }

    private function assert_registration_csv_upload(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fehlercode und temporärer Uploadpfad stammen von PHP; der zentrale CSV-Helper liest die Datei.
        $upload_error = isset($_FILES['registration-csv']['error']) ? (int) $_FILES['registration-csv']['error'] : UPLOAD_ERR_NO_FILE;
        if (UPLOAD_ERR_OK === $upload_error) {
            return;
        }
        $messages = array(
            UPLOAD_ERR_INI_SIZE => 'Die Anmeldungs-CSV ist größer als die serverseitig erlaubte Uploadgröße.',
            UPLOAD_ERR_FORM_SIZE => 'Die Anmeldungs-CSV ist größer als die im Formular erlaubte Uploadgröße.',
            UPLOAD_ERR_PARTIAL => 'Die Anmeldungs-CSV wurde nur teilweise hochgeladen. Bitte erneut versuchen.',
            UPLOAD_ERR_NO_FILE => 'Bitte zuerst eine Anmeldungs-CSV auswählen.',
            UPLOAD_ERR_NO_TMP_DIR => 'Der Server kann derzeit keine Uploads zwischenspeichern.',
            UPLOAD_ERR_CANT_WRITE => 'Der Server konnte die hochgeladene CSV-Datei nicht zwischenspeichern.',
            UPLOAD_ERR_EXTENSION => 'Der CSV-Upload wurde durch eine Servererweiterung abgebrochen.',
        );
        throw new UnexpectedValueException($messages[$upload_error] ?? 'Der Anmeldungs-CSV-Upload ist mit einem unbekannten Fehler fehlgeschlagen.');
    }

    private function registration_csv_report_key(): string
    {
        return 'flzags_registration_csv_report_' . get_current_user_id();
    }

    private function registration_csv_dry_run_report_key(): string
    {
        return 'flzags_registration_csv_dry_run_' . get_current_user_id();
    }

    public function handle_export_csv(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_export_csv');

        $school_year = isset($_GET['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year']))) : flzags_current_school_year();

        try {
            $rows = FLZAGS_Registration::find_for_admin($school_year, 'all', true);
            flzlib_db_objects_send_csv_download(
                FLZAGS_Registration_CSV::header(),
                FLZAGS_Registration_CSV::export_rows($rows),
                'flz-ag-anmeldungen-backup-' . sanitize_file_name($school_year) . '.csv'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Erstellen des AG-CSV-Exports',
                'export',
                array('page' => 'flz-ags-registrations', 'school_year' => $school_year)
            );
        }
    }
}
