<?php

defined( 'ABSPATH' ) || exit;
// Alle POST-Pfade laufen durch assert_admin_permission() und check_admin_referer() im jeweiligen Handler; der Sniff erkennt die zentrale Nonce-Prüfung nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing
// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

trait FLZAGS_Backend_Trait
{
    public function ajax_search_detail_pages(): void
    {
        $this->assert_ajax_permission();
        check_ajax_referer('flzags_detail_page', 'nonce');

        $term = isset($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';
        if (strlen($term) < 2) {
            wp_send_json_success(array('pages' => array()));
        }

        try {
            $pages = get_posts(array(
                'post_type'      => 'page',
                'post_status'    => array('publish', 'draft', 'pending', 'private'),
                'posts_per_page' => 10,
                'orderby'        => 'title',
                'order'          => 'ASC',
                's'              => $term,
            ));

            $payload = array();
            foreach ($pages as $page) {
                if ($page instanceof WP_Post) {
                    $payload[] = $this->build_page_payload((int) $page->ID);
                }
            }

            wp_send_json_success(array('pages' => $payload));
        } catch (Throwable $error) {
            flzags_log_error($error, 'Suchen einer AG-Detailseite');
            wp_send_json_error(array('message' => 'Die Seitensuche konnte nicht ausgeführt werden.'), 500);
        }
    }

    public function ajax_create_detail_page(): void
    {
        $this->assert_ajax_permission();
        check_ajax_referer('flzags_detail_page', 'nonce');

        if (!current_user_can('publish_pages')) {
            wp_send_json_error(array('message' => 'Keine Berechtigung zum Anlegen veröffentlichter Seiten.'), 403);
        }

        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        if ($title === '') {
            wp_send_json_error(array('message' => 'Bitte zuerst einen AG-Titel eintragen.'), 400);
        }

        try {
            $parent_id = flzags_detail_parent_page_id();
            if ($parent_id <= 0) {
                wp_send_json_error(array('message' => 'Die AG-Hauptseite wurde nicht gefunden. Bitte zuerst unter „FLZ AGs → Einstellungen“ auswählen.'), 400);
            }

            $page_id = wp_insert_post(
                wp_slash(array(
                    'post_title' => $title,
                    'post_name' => sanitize_title($title),
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'post_parent' => $parent_id,
                    'post_content' => '<p>Informationen zu dieser AG werden hier ergänzt.</p>',
                    'comment_status' => 'closed',
                    'ping_status' => 'closed',
                )),
                true
            );

            if (is_wp_error($page_id)) {
                wp_send_json_error(array('message' => $page_id->get_error_message()), 500);
            }

            wp_send_json_success(array('page' => $this->build_page_payload((int) $page_id)));
        } catch (Throwable $error) {
            flzags_log_error($error, 'Anlegen einer AG-Detailseite');
            wp_send_json_error(array('message' => 'Die Detailseite konnte nicht angelegt werden.'), 500);
        }
    }

    /**
     * Protokolliert einen technischen Fehler und leitet mit sicherem Fehlercode
     * auf eine interne Administrationsseite zurück.
     */
    public function render_admin_courses_page(): void
    {
        $this->assert_admin_permission();

        $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
        $course_id = isset($_GET['course_id']) ? absint($_GET['course_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
        $csv_report = null;

        $flzags_page_title = 'FLZ AGs';
        $flzags_notices = array();

        if (isset($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice('AG gespeichert.'));
        }
        if (isset($_GET['quick_saved'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice('AG per Schnellbearbeitung gespeichert.'));
        }
        if (isset($_GET['demo'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $count = absint($_GET['demo']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice($count . ' Demo-AGs wurden angelegt. Bereits vorhandene Demo-AGs wurden übersprungen.'));
        }
        if (isset($_GET['csv_imported'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $stored_report = get_transient($this->course_csv_report_key());
            if (is_array($stored_report)) {
                $csv_report = $stored_report;
                $notice_type = empty($csv_report['warnings']) ? 'success' : 'warning';
                $flzags_notices[] = wp_kses_post(flzags_notice(sprintf(
                    'CSV-Import abgeschlossen: %d AGs neu, %d AGs aktualisiert, %d Termine neu und %d Termine aktualisiert. %d Hinweise wurden protokolliert. %s',
                    (int) ($csv_report['courses_created'] ?? 0),
                    (int) ($csv_report['courses_updated'] ?? 0),
                    (int) ($csv_report['slots_created'] ?? 0),
                    (int) ($csv_report['slots_updated'] ?? 0),
                    count((array) ($csv_report['warnings'] ?? array())),
                    (string) ($csv_report['school_year_note'] ?? '')
                ), $notice_type));
            } else {
                $flzags_notices[] = wp_kses_post(flzags_notice('Der AG-CSV-Import wurde verarbeitet.'));
            }
            delete_transient($this->course_csv_report_key());
        }
        if (isset($_GET['csv_checked']) && FlzlibCsvImportStage::exists('flzags:courses', get_current_user_id())) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $dry_run_report = get_transient($this->course_csv_dry_run_report_key());
            if (is_array($dry_run_report)) {
                $flzags_notices[] = wp_kses_post(flzags_notice(sprintf(
                    'AG-CSV geprüft: %d AGs neu, %d AGs aktualisiert, %d Termine neu, %d Termine aktualisiert und %d Hinweise. Bitte bestätigen Sie jetzt den Import; eine erneute Dateiauswahl ist nicht nötig.',
                    (int) ($dry_run_report['courses_created'] ?? 0),
                    (int) ($dry_run_report['courses_updated'] ?? 0),
                    (int) ($dry_run_report['slots_created'] ?? 0),
                    (int) ($dry_run_report['slots_updated'] ?? 0),
                    count((array) ($dry_run_report['warnings'] ?? array()))
                ), empty($dry_run_report['warnings']) ? 'success' : 'warning'));
                delete_transient($this->course_csv_dry_run_report_key());
            } else {
                $flzags_notices[] = wp_kses_post(flzags_notice('Die AG-CSV wurde geprüft. Bitte bestätigen Sie jetzt den Import; eine erneute Dateiauswahl ist nicht nötig.', 'success'));
            }
        }
        if (isset($_GET['flzags_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $error_code = sanitize_key(wp_unslash($_GET['flzags_error'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $error_message = flzags_error_message($error_code);
            if ('course-import' === $error_code) {
                $csv_error = get_transient($this->course_csv_notice_key());
                if (is_string($csv_error) && '' !== trim($csv_error)) {
                    $error_message = $csv_error;
                }
                delete_transient($this->course_csv_notice_key());
            }
            $flzags_notices[] = wp_kses_post(flzags_notice($error_message, 'error'));
        }

        include dirname(__DIR__) . '/templates/admin-page-open.php';
        try {
            if ($action === 'new' || ($action === 'edit' && $course_id > 0)) {
                $this->render_course_form($course_id);
            } else {
                $this->render_course_list($csv_report);
            }
        } catch (Throwable $error) {
            flzags_log_error($error, 'Anzeigen der AG-Verwaltung');
            echo wp_kses_post(
                flzags_notice('Die AG-Daten konnten nicht geladen werden. Details stehen im Serverprotokoll.', 'error')
            );
        }

        include dirname(__DIR__) . '/templates/admin-page-close.php';
    }

    private function get_course(int $course_id): ?object
    {
        return FLZAGS_Course::get_by_id($course_id);
    }

    private function get_courses(string $school_year, bool $public_only = false): array
    {
        return FLZAGS_Course::find_for_school_year($school_year, $public_only);
    }

    private function get_course_slots(int $course_id, bool $include_inactive = true): array
    {
        return FLZAGS_Slot::find_for_course($course_id, $include_inactive);
    }

    private function get_slot_with_course(int $slot_id, bool $for_update = false): ?object
    {
        return FLZAGS_Slot::find_with_course($slot_id, $for_update);
    }

    private function validate_detail_page_id(int $detail_page_id): int
    {
        if ($detail_page_id <= 0) {
            return 0;
        }

        $page = get_post($detail_page_id);
        if (!$page instanceof WP_Post || $page->post_type !== 'page' || in_array($page->post_status, array('trash', 'auto-draft'), true)) {
            throw new UnexpectedValueException('Die ausgewählte AG-Detailseite wurde nicht gefunden oder ist nicht verwendbar.');
        }

        return $detail_page_id;
    }

    private function get_public_course_by_id(int $course_id, string $school_year): ?FLZAGS_Course
    {
        $course = $course_id > 0 ? FLZAGS_Course::get_by_id($course_id) : null;
        if (
            !$course instanceof FLZAGS_Course
            || $course->school_year !== $school_year
            || empty($course->is_active)
            || empty($course->is_visible)
        ) {
            return null;
        }

        return $course;
    }

    private function get_public_course_for_detail_page(int $page_id, string $school_year): ?FLZAGS_Course
    {
        if ($page_id <= 0) {
            return null;
        }

        $course = FLZAGS_Course::find_public_by_detail_page_id($page_id, $school_year);
        if ($course instanceof FLZAGS_Course) {
            return $course;
        }

        return null;
    }

    private function is_registration_post_for_course(int $course_id): bool
    {
        $request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ('post' !== $request_method) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Hier wird nur entschieden, ob das bereits gerenderte Panel nach einem POST offen angezeigt wird. Die Verarbeitung prüft die Nonce in handle_frontend_registration().
        $posted_course_id = isset($_POST['flzags_course_id']) ? absint(wp_unslash($_POST['flzags_course_id'])) : 0;

        return $course_id > 0 && $posted_course_id === $course_id;
    }

    private function build_page_payload(int $page_id): array
    {
        $page = get_post($page_id);
        if (!$page instanceof WP_Post || $page->post_type !== 'page') {
            throw new UnexpectedValueException('Die WordPress-Seite wurde nicht gefunden.');
        }

        $permalink = get_permalink($page_id);
        $edit_url = get_edit_post_link($page_id, '');

        return array(
            'id' => $page_id,
            'title' => get_the_title($page_id),
            'label' => flzags_page_label($page_id),
            'status' => flzags_page_status_label($page->post_status),
            'url' => is_string($permalink) ? $permalink : '',
            'editUrl' => is_string($edit_url) ? $edit_url : '',
        );
    }

    private function render_course_list(?array $csv_report = null): void
    {
        $school_year = isset($_GET['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year']))) : flzags_current_school_year(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
        $courses = $this->get_courses($school_year, false);
        $target_school_year = flzags_default_school_year();
        $school_year_options = flzags_block_school_year_selection()['options'];
        $school_year_options[$school_year] = $school_year;
        $school_year_options[$target_school_year] = $target_school_year;
        if (preg_match('/^(\d{4})\/(\d{4})$/', $target_school_year, $matches)) {
            for ($offset = 1; $offset <= 3; ++$offset) {
                $future_school_year = ((int) $matches[1] + $offset) . '/' . ((int) $matches[2] + $offset);
                $school_year_options[$future_school_year] = $future_school_year;
            }
        }
        krsort($school_year_options, SORT_STRING);
        flzags_render_backend_template('course-list', array(
            'school_year' => $school_year,
            'courses' => $courses,
            'csv_report' => $csv_report,
            'target_school_year' => $target_school_year,
            'school_year_options' => $school_year_options,
            'course_csv_stage_ready' => FlzlibCsvImportStage::exists('flzags:courses', get_current_user_id()),
        ));
    }

    private function render_course_form(int $course_id): void
    {
        $course = $course_id > 0 ? $this->get_course($course_id) : null;
        $slots = $course ? $this->get_course_slots((int) $course->id, true) : array();
        flzags_render_backend_template('course-form', array(
            'course_id' => $course_id,
            'course' => $course,
            'slots' => $slots,
        ));
    }

    public function handle_save_course(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_save_course');

        $now = current_time('mysql');
        $course_id = isset($_POST['course_id']) ? absint($_POST['course_id']) : 0;
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $save_and_new = isset($_POST['save_and_new']);
        $save_and_close = isset($_POST['save_and_close']);

        if ($title === '') {
            wp_die(esc_html__('Der Titel ist erforderlich.', 'flz-ags'));
        }

        $school_year = isset($_POST['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['school_year']))) : flzags_current_school_year();
        $registration_open = isset($_POST['registration_open']) ? 1 : 0;
        $detail_page_id = isset($_POST['detail_page_id']) ? absint($_POST['detail_page_id']) : 0;
        $slots = $this->read_course_slots_post();

        try {
            $detail_page_id = $this->validate_detail_page_id($detail_page_id);
            if ($registration_open && $detail_page_id > 0 && get_post_status($detail_page_id) !== 'publish') {
                throw new UnexpectedValueException('Für eine geöffnete AG-Anmeldung muss die Detailseite veröffentlicht sein.');
            }

            $data = $this->build_course_data($school_year, $title, $detail_page_id, $registration_open, $now);

            if ($data['leader_user_id'] > 0 && !user_can($data['leader_user_id'], flzags_view_assigned_courses_capability())) {
                throw new UnexpectedValueException('Die ausgewählte AG-Leitung besitzt nicht die Rolle AG-Leiter.');
            }

            $course_id = FLZAGS_Model::transaction(
                fn() => $this->persist_course_with_slots($course_id, $data, $slots, $school_year, $now),
                'Speichern einer AG mit ihren Terminen'
            );
        } catch (Throwable $error) {
            $error_code = 'save-course';
            if ($error instanceof UnexpectedValueException && strpos($error->getMessage(), 'Detailseite') !== false) {
                $error_code = 'save-course-detail-page';
            }
            $this->redirect_admin_error(
                $error,
                'Speichern einer AG',
                $error_code,
                array('page' => 'flz-ags', 'action' => $course_id > 0 ? 'edit' : 'new', 'course_id' => $course_id)
            );
        }

        $redirect_args = flzags_course_save_redirect_args($course_id, $save_and_new, $save_and_close);

        flzags_safe_redirect(flzags_admin_url($redirect_args));
    }

    /**
     * Liest die serverseitig sanitizten AG-Termine aus dem POST.
     *
     * @return array<int,mixed>
     */
    private function read_course_slots_post(): array
    {
        if (!isset($_POST['slots']) || !is_array($_POST['slots'])) {
            return array();
        }

        return map_deep(wp_unslash($_POST['slots']), 'sanitize_text_field');
    }

    /**
     * Baut das Speicherdaten-Array einer AG aus den validierten POST-Feldern.
     *
     * @return array<string,mixed>
     */
    private function build_course_data(string $school_year, string $title, int $detail_page_id, int $registration_open, string $now): array
    {
        return array(
            'school_year' => $school_year,
            'title' => $title,
            'slug' => sanitize_title($title),
            'short_description' => isset($_POST['short_description']) ? sanitize_textarea_field(wp_unslash($_POST['short_description'])) : '',
            'description' => isset($_POST['description']) ? wp_kses_post(wp_unslash($_POST['description'])) : '',
            'image_url' => isset($_POST['image_url']) ? esc_url_raw(wp_unslash($_POST['image_url'])) : '',
            'detail_page_id' => $detail_page_id,
            'category' => isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '',
            'leader_name' => isset($_POST['leader_name']) ? sanitize_text_field(wp_unslash($_POST['leader_name'])) : '',
            'leader_user_id' => isset($_POST['leader_user_id']) ? absint($_POST['leader_user_id']) : 0,
            'allowed_grades' => isset($_POST['allowed_grades']) ? flzags_sanitize_allowed_grades(sanitize_text_field(wp_unslash($_POST['allowed_grades']))) : '',
            'only_grade_7' => isset($_POST['only_grade_7']) ? 1 : 0,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'is_visible' => isset($_POST['is_visible']) ? 1 : 0,
            'registration_open' => $registration_open,
            'sort_order' => isset($_POST['sort_order']) ? intval($_POST['sort_order']) : 0,
            'updated_at' => $now,
        );
    }

    /**
     * Speichert die AG und ihre Termine atomar in einer Transaktion.
     *
     * @param array<string,mixed> $data AG-Felder aus build_course_data().
     * @param array<int,mixed> $slots Termin-Zeilen aus read_course_slots_post().
     */
    private function persist_course_with_slots(int $course_id, array $data, array $slots, string $school_year, string $now): int
    {
        $course = $course_id > 0 ? FLZAGS_Course::get_by_id($course_id) : new FLZAGS_Course();
        if (!$course instanceof FLZAGS_Course) {
            throw new UnexpectedValueException('Die zu aktualisierende AG wurde nicht gefunden.');
        }

        foreach ($data as $property => $value) {
            $course->{$property} = $value;
        }
        if ($course->created_at === null) {
            $course->created_at = $now;
        }
        $course->save();
        $saved_course_id = (int) $course->id;

        foreach ($slots as $index => $slot_data) {
            $this->save_course_slot($slot_data, $index, $saved_course_id, $school_year, $now);
        }

        return $saved_course_id;
    }

    /**
     * Speichert einen einzelnen AG-Termin der bearbeiteten AG.
     *
     * @param mixed $slot_data Termin-Zeile aus dem POST.
     */
    private function save_course_slot($slot_data, int $index, int $saved_course_id, string $school_year, string $now): void
    {
        if (!is_array($slot_data)) {
            throw new UnexpectedValueException('AG-Termin ' . ($index + 1) . ' hat ein ungültiges Datenformat.');
        }

        $slot_id = isset($slot_data['id']) ? absint($slot_data['id']) : 0;
        $weekday = isset($slot_data['weekday']) ? absint($slot_data['weekday']) : 0;
        $start_time = isset($slot_data['start_time']) ? sanitize_text_field($slot_data['start_time']) : '';
        $end_time = isset($slot_data['end_time']) ? sanitize_text_field($slot_data['end_time']) : '';
        $room = isset($slot_data['room']) ? sanitize_text_field($slot_data['room']) : '';
        $has_values = $weekday > 0 || $start_time !== '' || $end_time !== '' || $room !== '';

        if (!$has_values && $slot_id === 0) {
            return;
        }

        $slot = $slot_id > 0
            ? FLZAGS_Slot::get_by_fields(array('id' => $slot_id, 'course_id' => $saved_course_id))
            : new FLZAGS_Slot();
        if (!$slot instanceof FLZAGS_Slot) {
            throw new UnexpectedValueException('AG-Termin ' . ($index + 1) . ' gehört nicht zur bearbeiteten AG.');
        }

        if (!$has_values) {
            $slot->is_active = 0;
            $slot->updated_at = $now;
            $slot->save();
            return;
        }

        if (
            $weekday < 1 || $weekday > 7
            || !preg_match('/^\d{2}:\d{2}$/', $start_time)
            || !preg_match('/^\d{2}:\d{2}$/', $end_time)
        ) {
            throw new UnexpectedValueException('AG-Termin ' . ($index + 1) . ' enthält ungültige Zeitangaben.');
        }

        $slot->course_id = $saved_course_id;
        $slot->school_year = $school_year;
        $slot->weekday = $weekday;
        $slot->start_time = $start_time . ':00';
        $slot->end_time = $end_time . ':00';
        $slot->room = $room;
        $slot->max_participants = isset($slot_data['max_participants'])
            ? max(0, intval($slot_data['max_participants']))
            : 0;
        $slot->is_active = isset($slot_data['is_active']) ? 1 : 0;
        $slot->sort_order = isset($slot_data['sort_order']) ? intval($slot_data['sort_order']) : 0;
        $slot->updated_at = $now;
        if ($slot->created_at === null) {
            $slot->created_at = $now;
        }
        $slot->save();
    }

    /**
     * Speichert die bewusst begrenzte Feldauswahl der AG-Listenzeile.
     */
    public function handle_quick_edit_course(): void
    {
        $this->assert_admin_permission();

        $course_id = isset($_POST['course_id']) ? absint(wp_unslash($_POST['course_id'])) : 0;
        check_admin_referer('flzags_quick_edit_course_' . $course_id);

        $school_year = isset($_POST['school_year_return'])
            ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['school_year_return'])))
            : flzags_current_school_year();

        try {
            $course = $course_id > 0 ? FLZAGS_Course::get_by_id($course_id) : null;
            if (!$course instanceof FLZAGS_Course) {
                throw new UnexpectedValueException('Die zu aktualisierende AG wurde nicht gefunden.');
            }

            $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
            if ($title === '') {
                throw new UnexpectedValueException('Der Titel ist erforderlich.');
            }

            $course->title = $title;
            $course->slug = sanitize_title($title);
            $course->short_description = isset($_POST['short_description']) ? sanitize_textarea_field(wp_unslash($_POST['short_description'])) : '';
            $course->category = isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '';
            $course->leader_name = isset($_POST['leader_name']) ? sanitize_text_field(wp_unslash($_POST['leader_name'])) : '';
            $course->allowed_grades = isset($_POST['allowed_grades'])
                ? flzags_sanitize_allowed_grades(sanitize_text_field(wp_unslash($_POST['allowed_grades'])))
                : '';
            $course->only_grade_7 = isset($_POST['only_grade_7']) ? 1 : 0;
            $course->is_active = isset($_POST['is_active']) ? 1 : 0;
            $course->is_visible = isset($_POST['is_visible']) ? 1 : 0;
            $registration_open = isset($_POST['registration_open']) ? 1 : 0;
            if ($registration_open && (int) $course->detail_page_id > 0 && get_post_status((int) $course->detail_page_id) !== 'publish') {
                throw new UnexpectedValueException('Für eine geöffnete AG-Anmeldung muss die Detailseite veröffentlicht sein.');
            }
            $course->registration_open = $registration_open;
            $course->sort_order = isset($_POST['sort_order']) ? intval(wp_unslash($_POST['sort_order'])) : 0;
            $course->updated_at = current_time('mysql');
            $course->save();
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Schnellbearbeitung einer AG',
                'quick-edit-course',
                array('page' => 'flz-ags', 'school_year' => $school_year)
            );
        }

        flzags_safe_redirect(flzags_admin_url(array(
            'page' => 'flz-ags',
            'school_year' => $school_year,
            'quick_saved' => 1,
        )));
    }

    public function render_admin_settings_page(): void
    {
        $this->assert_admin_permission();
        $parent_page_id = flzags_detail_parent_page_id();
        $configured_parent_page_id = flzags_configured_detail_parent_page_id();
        $parent_hint = $parent_page_id > 0
            ? flzags_page_label($parent_page_id)
            : 'Noch keine AG-Hauptseite ausgewählt oder automatisch gefunden.';

        $flzags_page_title = 'FLZ AGs – Einstellungen';
        $flzags_notices = array();
        if (isset($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice('Einstellungen gespeichert.'));
        }
        if (isset($_GET['deleted'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $deleted = absint(wp_unslash($_GET['deleted'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice($deleted . ' alte Anmeldung(en) wurden dauerhaft gelöscht.'));
        }
        if (isset($_GET['flzags_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $error_code = sanitize_key(wp_unslash($_GET['flzags_error'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice(flzags_error_message($error_code), 'error'));
        }

        include dirname(__DIR__) . '/templates/admin-page-open.php';
        flzags_render_backend_template('settings', array(
            'parent_page_id' => $parent_page_id,
            'configured_parent_page_id' => $configured_parent_page_id,
            'parent_hint' => $parent_hint,
            'registration_retention_enabled' => (bool) get_option('flzags_registration_retention_enabled', 0),
            'registration_retention_months' => flzags_registration_retention_months(),
            'unconfirmed_registration_release_enabled' => (bool) get_option('flzags_unconfirmed_registration_release_enabled', 0),
            'unconfirmed_registration_release_hours' => flzags_unconfirmed_registration_release_hours(),
            'unconfirmed_registration_warning_hours' => flzags_unconfirmed_registration_warning_hours(),
            'mock_mail_capture_exists' => false !== get_transient('flzags_mock_confirmation_mail_last'),
        ));
        include dirname(__DIR__) . '/templates/admin-page-close.php';
    }

    public function handle_save_settings(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_save_settings');

        $period_mode = isset($_POST['period_mode']) && 'semester' === sanitize_key(wp_unslash($_POST['period_mode'])) ? 'semester' : 'school_year';
        $school_year = isset($_POST['current_school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['current_school_year']))) : flzags_default_school_year();
        if ('semester' === $period_mode && preg_match('/-([12])$/', $school_year) !== 1) {
            $school_year = flzags_default_period_for_date(current_datetime(), $period_mode);
        }
        $classes_text = isset($_POST['classes_text']) ? sanitize_textarea_field(wp_unslash($_POST['classes_text'])) : '';
        $classes = isset($_POST['reset_classes']) ? flzags_default_classes() : flzags_sanitize_classes_from_text($classes_text);
        $parent_page_id = isset($_POST['parent_page_id']) ? absint(wp_unslash($_POST['parent_page_id'])) : 0;
        $retention_enabled = isset($_POST['registration_retention_enabled']) ? 1 : 0;
        $retention_months = isset($_POST['registration_retention_months'])
            ? max(1, min(120, absint(wp_unslash($_POST['registration_retention_months']))))
            : 24;
        $unconfirmed_release_enabled = isset($_POST['unconfirmed_registration_release_enabled']) ? 1 : 0;
        $unconfirmed_release_hours = isset($_POST['unconfirmed_registration_release_hours']) ? max(1, min(720, absint(wp_unslash($_POST['unconfirmed_registration_release_hours'])))) : 48;
        $unconfirmed_warning_hours = isset($_POST['unconfirmed_registration_warning_hours']) ? max(0, min($unconfirmed_release_hours - 1, absint(wp_unslash($_POST['unconfirmed_registration_warning_hours'])))) : 24;
        $multiple_registrations_enabled = isset($_POST['multiple_registrations_enabled']) ? 1 : 0;
        $grade_7_exclusive_start = isset($_POST['registration_grade_7_exclusive_start'])
            ? sanitize_text_field(wp_unslash($_POST['registration_grade_7_exclusive_start']))
            : '';
        $grade_7_exclusive_start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $grade_7_exclusive_start) === 1 ? $grade_7_exclusive_start : '';
        $grade_7_exclusive_days = isset($_POST['registration_grade_7_exclusive_days'])
            ? max(1, min(31, absint(wp_unslash($_POST['registration_grade_7_exclusive_days']))))
            : 7;
        $registration_form_notice = isset($_POST['registration_form_notice'])
            ? wp_kses_post(wp_unslash($_POST['registration_form_notice']))
            : '';

        try {
            if ($parent_page_id > 0) {
                $parent_page_id = $this->validate_detail_page_id($parent_page_id);
            }

            $retention_enabled ? flzags_schedule_registration_cleanup() : flzags_unschedule_registration_cleanup();
            $unconfirmed_release_enabled ? flzags_schedule_unconfirmed_registration_release() : flzags_unschedule_unconfirmed_registration_release();
            update_option('flzags_current_school_year', $school_year, false);
            update_option('flzags_classes', !empty($classes) ? $classes : flzags_default_classes(), false);
            update_option('flzags_parent_page_id', $parent_page_id, false);
            update_option('flzags_registration_retention_months', $retention_months, false);
            update_option('flzags_registration_retention_enabled', $retention_enabled, false);
            update_option('flzags_unconfirmed_registration_release_enabled', $unconfirmed_release_enabled, false);
            update_option('flzags_unconfirmed_registration_release_hours', $unconfirmed_release_hours, false);
            update_option('flzags_unconfirmed_registration_warning_hours', $unconfirmed_warning_hours, false);
            update_option('flzags_multiple_registrations_enabled', $multiple_registrations_enabled, false);
            update_option('flzags_period_mode', $period_mode, false);
            update_option('flzags_registration_grade_7_exclusive_start', $grade_7_exclusive_start, false);
            update_option('flzags_registration_grade_7_exclusive_days', $grade_7_exclusive_days, false);
            update_option('flzags_registration_form_notice', $registration_form_notice, false);
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Speichern der AG-Einstellungen',
                'save-settings',
                array('page' => 'flz-ags-settings')
            );
        }

        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-settings', 'saved' => 1)));
    }

    public function handle_clear_mock_mail_capture(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_clear_mock_mail_capture');
        delete_transient('flzags_mock_confirmation_mail_last');
        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-settings', 'mail_capture_cleared' => 1)));
    }

    public function render_admin_demo_page(): void
    {
        $this->assert_admin_permission();
        $school_year = isset($_GET['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year']))) : flzags_current_school_year(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
        $demo = flzags_demo_courses();

        $flzags_page_title = 'FLZ AGs – Demo-Setup';
        $flzags_notices = array();
        if (isset($_GET['flzags_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $error_code = sanitize_key(wp_unslash($_GET['flzags_error'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $flzags_notices[] = wp_kses_post(flzags_notice(flzags_error_message($error_code), 'error'));
        }
        include dirname(__DIR__) . '/templates/admin-page-open.php';
        flzags_render_backend_template('demo', array(
            'school_year' => $school_year,
            'demo' => $demo,
        ));
        include dirname(__DIR__) . '/templates/admin-page-close.php';
    }

    public function handle_install_demo(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_install_demo');

        $school_year = isset($_POST['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_POST['school_year']))) : flzags_current_school_year();
        $now = current_time('mysql');
        try {
            $inserted = FLZAGS_Model::transaction(
                static function () use ($school_year, $now): int {
                    $inserted_count = 0;
                    foreach (flzags_demo_courses() as $course_data) {
                        $slug = sanitize_title($course_data['title']);
                        $exists = FLZAGS_Course::count_by(array('school_year' => $school_year, 'slug' => $slug));
                        if ($exists > 0) {
                            continue;
                        }

                        $course = new FLZAGS_Course(array(
                            'school_year' => $school_year,
                            'title' => sanitize_text_field($course_data['title']),
                            'slug' => $slug,
                            'short_description' => sanitize_textarea_field($course_data['short_description']),
                            'description' => wp_kses_post($course_data['description']),
                            'image_url' => esc_url_raw($course_data['image_url']),
                            'detail_page_id' => absint($course_data['detail_page_id']),
                            'category' => sanitize_text_field($course_data['category']),
                            'leader_name' => sanitize_text_field($course_data['leader_name']),
                            'allowed_grades' => flzags_sanitize_allowed_grades($course_data['allowed_grades']),
                            'only_grade_7' => !empty($course_data['only_grade_7']) ? 1 : 0,
                            'is_active' => 1,
                            'is_visible' => 1,
                            'registration_open' => 1,
                            'sort_order' => intval($course_data['sort_order']),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ));
                        $course->save();

                        foreach ($course_data['slots'] as $index => $slot_data) {
                            $slot = new FLZAGS_Slot(array(
                                'course_id' => (int) $course->id,
                                'school_year' => $school_year,
                                'weekday' => absint($slot_data['weekday']),
                                'start_time' => sanitize_text_field($slot_data['start_time']) . ':00',
                                'end_time' => sanitize_text_field($slot_data['end_time']) . ':00',
                                'room' => sanitize_text_field($slot_data['room']),
                                'max_participants' => max(0, intval($slot_data['max_participants'])),
                                'is_active' => 1,
                                'sort_order' => $index,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ));
                            $slot->save();
                        }
                        $inserted_count++;
                    }

                    return $inserted_count;
                },
                'Anlegen der Demo-AGs'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Anlegen der Demo-AGs',
                'install-demo',
                array('page' => 'flz-ags-demo', 'school_year' => $school_year)
            );
        }

        flzags_safe_redirect(
            flzags_admin_url(array('page' => 'flz-ags', 'school_year' => $school_year, 'demo' => $inserted))
        );
    }

    public function render_admin_registrations_page(): void
    {
        $this->assert_registration_read_permission();

        $school_year = isset($_GET['school_year']) ? flzags_sanitize_school_year(sanitize_text_field(wp_unslash($_GET['school_year']))) : flzags_current_school_year(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.

        $registrations = array();
        $slots = array();
        $courses = array();
        $load_failed = false;
        include dirname(__DIR__) . '/templates/admin-page-open.php';
        try {
            if ($this->can_view_all_registrations()) {
                $registrations = FLZAGS_Registration::find_for_admin($school_year, 'all');
                if ($this->is_manager()) {
                    $slots = $this->get_public_slots($school_year);
                }
            } else {
                $registrations = FLZAGS_Registration::find_for_leader($school_year, get_current_user_id());
                $courses = FLZAGS_Course::find_for_leader($school_year, get_current_user_id());
            }
        } catch (Throwable $error) {
            $load_failed = true;
            flzags_log_error($error, 'Laden der AG-Anmeldungen im Backend');
        }

        $flzags_page_title = $this->can_view_all_registrations() ? 'AG-Anmeldungen' : 'Meine AG-Anmeldungen';
        $flzags_notices = array();
        if (isset($_GET['updated'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            echo wp_kses_post(flzags_notice('Anmeldung aktualisiert.'));
        }
        $csv_report = $this->is_manager() ? get_transient($this->registration_csv_report_key()) : null;
        if ($this->is_manager() && is_array($csv_report)) {
            delete_transient($this->registration_csv_report_key());
        } else {
            $csv_report = null;
        }
        if (isset($_GET['flzags_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $error_code = sanitize_key(wp_unslash($_GET['flzags_error'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            echo wp_kses_post(flzags_notice(flzags_error_message($error_code), 'error'));
        }
        if (isset($_GET['csv_checked']) && $this->is_manager() && FlzlibCsvImportStage::exists('flzags:registrations', get_current_user_id())) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            $dry_run_report = get_transient($this->registration_csv_dry_run_report_key());
            if (is_array($dry_run_report)) {
                echo wp_kses_post(flzags_notice(sprintf(
                    'Anmeldungs-CSV geprüft: %d Datensätze sind verarbeitbar, %d Hinweise wurden gefunden. Bitte bestätigen Sie jetzt den Import; eine erneute Dateiauswahl ist nicht nötig.',
                    (int) ($dry_run_report['valid'] ?? 0),
                    count((array) ($dry_run_report['warnings'] ?? array()))
                ), empty($dry_run_report['warnings']) ? 'success' : 'warning'));
                delete_transient($this->registration_csv_dry_run_report_key());
            } else {
                echo wp_kses_post(flzags_notice('Die Anmeldungs-CSV wurde geprüft. Bitte bestätigen Sie jetzt den Import; eine erneute Dateiauswahl ist nicht nötig.', 'success'));
            }
        }
        if ($load_failed) {
            echo wp_kses_post(
                flzags_notice('Die Anmeldungen konnten nicht geladen werden. Details stehen im Serverprotokoll.', 'error')
            );
        }

        flzags_render_backend_template($this->is_manager() ? 'registrations' : ($this->can_view_all_registrations() ? 'all-registrations-readonly' : 'leader-registrations'), array(
            'school_year' => $school_year,
            'registrations' => $registrations,
            'slots' => $slots,
            'courses' => $courses,
            'csv_report' => $csv_report,
            'registration_csv_stage_ready' => $this->is_manager() && FlzlibCsvImportStage::exists('flzags:registrations', get_current_user_id()),
        ));
        include dirname(__DIR__) . '/templates/admin-page-close.php';
    }

    public function handle_update_registration(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_update_registration');

        $registration_id = isset($_POST['registration_id']) ? absint($_POST['registration_id']) : 0;
        $new_status = isset($_POST['new_status']) ? sanitize_key(wp_unslash($_POST['new_status'])) : '';
        $target_course_id = isset($_POST['course_id']) ? absint($_POST['course_id']) : 0;
        $target_slot_id = isset($_POST['slot_id']) ? absint($_POST['slot_id']) : 0;
        $input = array(
            'class_name' => isset($_POST['class_name'])
                ? flzags_normalize_class_name(sanitize_text_field(wp_unslash($_POST['class_name'])))
                : '',
            'first_name' => isset($_POST['student_first_name']) ? sanitize_text_field(wp_unslash($_POST['student_first_name'])) : '',
            'last_name' => isset($_POST['student_last_name']) ? sanitize_text_field(wp_unslash($_POST['student_last_name'])) : '',
            'student_email' => isset($_POST['student_email']) ? sanitize_email(wp_unslash($_POST['student_email'])) : '',
        );

        if (
            $registration_id <= 0
            || $target_course_id <= 0
            || $target_slot_id <= 0
            || !array_key_exists($new_status, flzags_status_labels())
            || !flzags_is_valid_class($input['class_name'])
            || $input['first_name'] === ''
            || $input['last_name'] === ''
            || !is_email($input['student_email'])
        ) {
            wp_die(esc_html__('Ungültige Anfrage.', 'flz-ags'));
        }

        try {
            FLZAGS_Model::transaction(
                fn() => $this->apply_registration_update($registration_id, $new_status, $target_course_id, $target_slot_id, $input),
                'Aktualisieren des Status einer AG-Anmeldung'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Aktualisieren einer AG-Anmeldung',
                'update-registration',
                array('page' => 'flz-ags-registrations')
            );
        }

        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-registrations', 'updated' => 1)));
    }

    /**
     * Wendet die Status-/Slot-/Personenänderung einer Anmeldung innerhalb der Transaktion an.
     *
     * @param array<string,string> $input Validierte Personenfelder.
     */
    private function apply_registration_update(int $registration_id, string $new_status, int $target_course_id, int $target_slot_id, array $input): void
    {
        $registration = FLZAGS_Registration::get_by_id($registration_id);
        if (!$registration instanceof FLZAGS_Registration) {
            throw new UnexpectedValueException('Die zu aktualisierende AG-Anmeldung wurde nicht gefunden.');
        }

        $slot = $this->get_slot_with_course($target_slot_id, true);
        $this->assert_registration_slot_assignable($registration, $slot, $target_course_id, $input['class_name']);

        if ('active' === $new_status) {
            $this->assert_no_conflicting_active_registration($registration, $slot, $input);
            if ('active' !== $registration->status || (int) $slot->id !== (int) $registration->slot_id) {
                $this->assert_slot_capacity_available($slot);
            }
        }

        $registration->course_id = (int) $slot->course_id;
        $registration->slot_id = (int) $slot->id;
        $registration->class_name = $input['class_name'];
        $registration->grade_key = flzags_extract_grade_key($input['class_name']);
        $registration->student_first_name = $input['first_name'];
        $registration->student_last_name = $input['last_name'];
        $registration->student_email = $input['student_email'];
        $registration->status = $new_status;
        $registration->updated_at = current_time('mysql');
        if ($new_status === 'withdrawn') {
            $registration->withdrawn_at = current_time('mysql');
        } else {
            $registration->withdrawn_at = null;
            $registration->withdrawn_reason = null;
        }
        $registration->save();
    }

    /**
     * Prüft, ob der Zielslot zur Anmeldung und zur Klasse passt.
     *
     * @param object $slot Slot mit Kursdaten aus get_slot_with_course().
     */
    private function assert_registration_slot_assignable(FLZAGS_Registration $registration, $slot, int $target_course_id, string $class_name): void
    {
        if (
            !$slot
            || (int) $slot->course_id !== $target_course_id
            || $slot->school_year !== $registration->school_year
            || empty($slot->is_active)
            || empty($slot->course_active)
        ) {
            throw new UnexpectedValueException('Der gewählte AG-Slot ist nicht verfügbar.');
        }
        if (!flzags_grade_is_allowed($class_name, (string) $slot->allowed_grades, !empty($slot->only_grade_7))) {
            throw new UnexpectedValueException('Der gewählte AG-Slot ist für die angegebene Klasse nicht freigegeben.');
        }
    }

    /**
     * Prüft bei Aktivierung, dass keine andere aktive Anmeldung derselben Person existiert.
     *
     * @param array<string,string> $input Validierte Personenfelder.
     * @param object $slot Zielslot mit Kursdaten.
     */
    private function assert_no_conflicting_active_registration(FLZAGS_Registration $registration, $slot, array $input): void
    {
        $active = flzags_multiple_registrations_enabled()
            ? FLZAGS_Registration::find_active_for_student_in_course(
                (string) $registration->school_year,
                (int) $slot->course_id,
                $input['class_name'],
                $input['first_name'],
                $input['last_name']
            )
            : FLZAGS_Registration::find_active_for_student(
                (string) $registration->school_year,
                $input['class_name'],
                $input['first_name'],
                $input['last_name']
            );
        if ($active instanceof FLZAGS_Registration && $active->id !== $registration->id) {
            throw new UnexpectedValueException('Für diese Schüler*in existiert in diesem Schuljahr bereits eine andere aktive AG-Anmeldung.');
        }
    }

    public function handle_confirm_registration(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_confirm_registration');
        $registration_id = isset($_POST['registration_id']) ? absint(wp_unslash($_POST['registration_id'])) : 0;
        if ($registration_id <= 0) {
            wp_die(esc_html__('Ungültige Anfrage.', 'flz-ags'));
        }
        try {
            FLZAGS_Model::transaction(function () use ($registration_id): void {
                $registration = FLZAGS_Registration::get_by_id($registration_id);
                if (!$registration instanceof FLZAGS_Registration || 'active' !== $registration->status || !empty($registration->is_confirmed)) {
                    throw new UnexpectedValueException('Die zu bestätigende Anmeldung wurde nicht gefunden.');
                }
                $registration->is_confirmed = 1;
                $registration->activation_token = null;
                $registration->activation_expires_at = null;
                $registration->activation_warning_sent_at = null;
                $registration->updated_at = current_time('mysql');
                $registration->save();
            }, 'Manuelles Bestätigen einer AG-Anmeldung');
        } catch (Throwable $error) {
            $this->redirect_admin_error($error, 'Manuelles Bestätigen einer AG-Anmeldung', 'confirm-registration', array('page' => 'flz-ags-registrations'));
        }
        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-registrations', 'updated' => 1)));
    }

    public function handle_bulk_registration(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_bulk_registration');
        $action = isset($_POST['registration_bulk_action']) ? sanitize_key(wp_unslash($_POST['registration_bulk_action'])) : '';
        $ids = isset($_POST['registration_bulk_ids']) && is_array($_POST['registration_bulk_ids']) ? array_unique(array_map('absint', wp_unslash($_POST['registration_bulk_ids']))) : array();
        try {
            FLZAGS_Model::transaction(function () use ($action, $ids): void {
                foreach (array_filter($ids) as $registration_id) {
                    $registration = FLZAGS_Registration::get_by_id($registration_id);
                    if (!$registration instanceof FLZAGS_Registration || !empty($registration->is_confirmed)) {
                        continue;
                    }
                    if ('confirm' === $action) {
                        $registration->is_confirmed = 1;
                        $registration->activation_token = null;
                        $registration->activation_expires_at = null;
                        $registration->activation_warning_sent_at = null;
                        $registration->updated_at = current_time('mysql');
                        $registration->save();
                    } elseif ('delete' === $action) {
                        $registration->delete();
                    }
                }
            }, 'Sammelaktion für AG-Vormerkungen');
        } catch (Throwable $error) {
            $this->redirect_admin_error($error, 'Sammelaktion für AG-Vormerkungen', 'bulk-registration', array('page' => 'flz-ags-registrations'));
        }
        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-registrations', 'updated' => 1)));
    }

    /**
     * Streamt die AG-Stammdaten des gewählten Schuljahrs.
     */
}
