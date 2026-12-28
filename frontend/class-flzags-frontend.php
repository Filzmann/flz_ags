<?php

defined( 'ABSPATH' ) || exit;
// Alle POST-Pfade laufen durch assert_admin_permission() und check_admin_referer() im jeweiligen Handler; der Sniff erkennt die zentrale Nonce-Prüfung nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing

class FLZAGS_Frontend
{
    public bool $rendering_embedded_registration = false;

    private FLZAGS_Backend $backend;
    private FLZAGS_Mailer $mailer;

    public function __construct(FLZAGS_Backend $backend, FLZAGS_Mailer $mailer)
    {
        $this->backend = $backend;
        $this->mailer  = $mailer;
    }

    

    private function get_public_courses_with_slots(string $school_year): array
    {
        $courses = $this->backend->get_courses($school_year, true);
        $result = array();
        foreach ($courses as $course) {
            $course->slots = $this->backend->get_course_slots((int) $course->id, false);
            if (!empty($course->slots)) {
                $result[] = $course;
            }
        }
        return $result;
    }

    public function shortcode_list($atts): string
    {
        $atts = shortcode_atts(array(
            'school_year' => flzags_current_school_year(),
        ), (array) $atts, 'flzags_liste');

        $school_year = flzags_sanitize_school_year($atts['school_year']);
        try {
            $courses = $this->get_public_courses_with_slots($school_year);
            foreach ($courses as $course) {
                $course->registration_html = '';
                $course->registration_panel_open = false;
                if (flzags_course_detail_page_id($course) <= 0 && !empty($course->registration_open)) {
                    $course->registration_html = $this->shortcode_registration(array(
                        'school_year' => $school_year,
                        'course_id' => (int) $course->id,
                    ));
                    $course->registration_panel_open = $this->backend->is_registration_post_for_course((int) $course->id);
                }
            }
        } catch (Throwable $error) {
            flzags_log_error($error, 'Anzeigen der öffentlichen AG-Liste');
            return flzags_frontend_error_box('Die AG-Liste kann derzeit nicht geladen werden. Bitte später erneut versuchen.');
        }

        wp_enqueue_style('flz-ags');
        wp_enqueue_script('flz-ags');

        $buffer_level = ob_get_level();
        try {
            ob_start();
            flzags_render_frontend_template('list', array(
                'school_year' => $school_year,
                'courses' => $courses,
            ));

            return (string) ob_get_clean();
        } catch (Throwable $error) {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            flzags_log_error($error, 'Rendern der öffentlichen AG-Liste');
            return flzags_frontend_error_box('Die AG-Liste kann derzeit nicht angezeigt werden. Bitte später erneut versuchen.');
        }
    }

    public function shortcode_registration($atts): string
    {
        $atts = shortcode_atts(array(
            'school_year' => flzags_current_school_year(),
            'course_id' => 0,
        ), (array) $atts, 'flzags_anmeldung');

        $school_year = flzags_sanitize_school_year($atts['school_year']);
        $messages = array();
        $success = false;

        wp_enqueue_style('flz-ags');
        wp_enqueue_script('flz-ags');

        $form_buffer_started = false;
        try {
            $course_id = absint($atts['course_id']);
            $course = $course_id > 0
                ? $this->backend->get_public_course_by_id($course_id, $school_year)
                : $this->backend->get_public_course_for_detail_page((int) get_queried_object_id(), $school_year);

            if (!$course instanceof FLZAGS_Course) {
                return flzags_get_frontend_template('registration', array(
                    'heading' => 'AG-Anmeldung',
                    'messages' => array('Bitte die AG-Anmeldung über die Detailseite der jeweiligen AG aufrufen.'),
                    'success' => false,
                    'form_html' => '',
                ));
            }

            $detail_page_id = flzags_course_detail_page_id($course);
            if (
                !$this->rendering_embedded_registration
                && $detail_page_id > 0
                && $detail_page_id !== (int) get_queried_object_id()
            ) {
                return flzags_get_frontend_template('registration', array(
                    'heading' => 'AG-Anmeldung: ' . (string) $course->title,
                    'messages' => array('Diese AG-Anmeldung ist nur auf der verknüpften AG-Detailseite verfügbar.'),
                    'success' => false,
                    'form_html' => '',
                ));
            }

            $request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
            if (
                'post' === $request_method
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Die Nonce wird direkt in handle_frontend_registration() geprüft und liefert dort die fachliche Fehlermeldung.
                && isset($_POST['flzags_registration_submit'])
                && $this->backend->is_registration_post_for_course((int) $course->id)
            ) {
                $result = $this->handle_frontend_registration($school_year, (int) $course->id);
                $messages = $result['messages'];
                $success = $result['success'];
            }

            $form_html = '';
            if (!$success) {
                $form_buffer_started = true;
                ob_start();
                $this->render_registration_form($school_year, $course);
                $form_html = (string) ob_get_clean();
                $form_buffer_started = false;
            }

            return flzags_get_frontend_template('registration', array(
                'heading' => 'AG-Anmeldung: ' . (string) $course->title,
                'messages' => $messages,
                'success' => $success,
                'form_html' => $form_html,
            ));
        } catch (Throwable $error) {
            if ($form_buffer_started && ob_get_level() > 0) {
                ob_end_clean();
            }
            flzags_log_error($error, 'Anzeigen der AG-Anmeldung');
            return flzags_frontend_error_box('Die AG-Anmeldung kann derzeit nicht geladen werden. Bitte später erneut versuchen.');
        }
    }

    private function render_registration_form(string $school_year, FLZAGS_Course $course): void
    {
        $slots = array_filter(flzags_get_public_slots($school_year), static function ($slot) use ($course) {
            return (int) $slot->course_id === (int) $course->id && !empty($slot->registration_open);
        });

        $posted = array(
            'class_name' => '',
            'student_first_name' => '',
            'student_last_name' => '',
            'student_email' => '',
            'slot_id' => 0,
        );

        if (
            $this->backend->is_registration_post_for_course((int) $course->id)
            && isset($_POST['flzags_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flzags_nonce'])), 'flzags_frontend_registration')
        ) {
            $posted['class_name'] = isset($_POST['class_name']) ? flzags_normalize_class_name(sanitize_text_field(wp_unslash($_POST['class_name']))) : '';
            $posted['student_first_name'] = isset($_POST['student_first_name']) ? sanitize_text_field(wp_unslash($_POST['student_first_name'])) : '';
            $posted['student_last_name'] = isset($_POST['student_last_name']) ? sanitize_text_field(wp_unslash($_POST['student_last_name'])) : '';
            $posted['student_email'] = isset($_POST['student_email']) ? sanitize_email(wp_unslash($_POST['student_email'])) : '';
            $posted['slot_id'] = isset($_POST['slot_id']) ? absint($_POST['slot_id']) : 0;
        }

        $slot_choices = array();
        foreach ($slots as $slot) {
            $taken = flzags_count_reserved_registrations((int) $slot->id);
            $max = (int) $slot->max_participants;
            $is_full = $max > 0 && $taken >= $max;
            $free_label = $max > 0 ? max(0, $max - $taken) . ' freie Plätze' : 'keine Begrenzung hinterlegt';
            $time_label = flzags_weekday_label($slot->weekday) . ', ' . flzags_format_time($slot->start_time) . '–' . flzags_format_time($slot->end_time);
            $target_label = $slot->only_grade_7 ? 'nur Klasse 7' : flzags_allowed_grades_label((string) $slot->allowed_grades);

            $slot_choices[] = array(
                'name'      => 'slot_id',
                'value'     => $slot->id,
                'checked'   => $posted['slot_id'] === (int) $slot->id,
                'required'  => true,
                'disabled'  => $is_full,
                'class'     => 'flz-ags-slot-choice flz-ags-slot-option',
                'attrs'     => array(
                    'data-flz-ags-filter-item' => true,
                    'data-weekday'             => $slot->weekday,
                    'data-only-grade-7'        => (int) $slot->only_grade_7,
                    'data-allowed-grades'      => $slot->allowed_grades,
                    'data-full'                => $is_full ? '1' : '0',
                ),
                'image_url' => flzags_course_image_url($slot->image_url ?? ''),
                'image_alt' => (string) $slot->title,
                'title'     => $time_label,
                'kicker'    => $target_label,
                'meta'      => array('Zeit' => $time_label, 'Plätze' => $free_label),
                'badge'     => $is_full ? 'ausgebucht' : '',
            );
        }

        flzags_render_frontend_template('registration-form', array(
            'school_year' => $school_year,
            'course' => $course,
            'posted' => $posted,
            'slot_choices' => $slot_choices,
        ));
    }

    private function handle_frontend_registration(string $school_year, int $course_id): array
    {
        if (!isset($_POST['flzags_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flzags_nonce'])), 'flzags_frontend_registration')) {
            return array('success' => false, 'messages' => array('Die Anmeldung konnte aus Sicherheitsgründen nicht verarbeitet werden. Bitte Formular neu laden.'));
        }

        list($messages, $input) = $this->read_frontend_registration_post($course_id);
        if (!empty($messages)) {
            return array('success' => false, 'messages' => $messages);
        }

        try {
            $result = FLZAGS_Model::transaction(
                fn() => $this->persist_frontend_registration($school_year, $course_id, $input),
                'Prüfen und Speichern einer AG-Anmeldung'
            );

            if (
                !empty($result['success'])
                && isset($result['registration'], $result['slot'])
                && $result['registration'] instanceof FLZAGS_Registration
                && is_object($result['slot'])
            ) {
                try {
                    $this->mailer->send_registration_confirmation_email($result['registration'], $result['slot']);
                } catch (Throwable $mail_error) {
                    flzags_log_error($mail_error, 'Senden der AG-Bestätigungsmail nach gespeicherter Anmeldung');
                    $result['messages'] = array(
                        'Die AG-Anmeldung wurde gespeichert, aber die Bestätigungsmail konnte nicht versendet werden. Bitte kontaktieren Sie die Schule.',
                    );
                }
            }

            unset($result['registration'], $result['slot']);
            return $result;
        } catch (Throwable $error) {
            if (flzags_has_active_registration_conflict($error)) {
                return array(
                    'success' => false,
                    'messages' => array('Für diese Schüler*in existiert in diesem Schuljahr bereits eine aktive AG-Anmeldung. Änderungen bitte über die Schule veranlassen.'),
                );
            }
            flzags_log_error($error, 'Speichern einer öffentlichen AG-Anmeldung');
            return array(
                'success' => false,
                'messages' => array('Die Anmeldung konnte wegen eines technischen Fehlers nicht gespeichert werden. Bitte später erneut versuchen.'),
            );
        }
    }

    /**
     * Liest und validiert die POST-Daten der öffentlichen AG-Anmeldung.
     *
     * @return array{0:array<int,string>,1:array<string,mixed>} [Fehlermeldungen, validierte Eingaben]
     */
    private function read_frontend_registration_post(int $course_id): array
    {
        $messages = array();
        $posted_course_id = isset($_POST['flzags_course_id']) ? absint($_POST['flzags_course_id']) : 0;
        $input = array(
            'class_name' => isset($_POST['class_name']) ? flzags_normalize_class_name(sanitize_text_field(wp_unslash($_POST['class_name']))) : '',
            'first_name' => isset($_POST['student_first_name']) ? sanitize_text_field(wp_unslash($_POST['student_first_name'])) : '',
            'last_name' => isset($_POST['student_last_name']) ? sanitize_text_field(wp_unslash($_POST['student_last_name'])) : '',
            'student_email' => isset($_POST['student_email']) ? sanitize_email(wp_unslash($_POST['student_email'])) : '',
            'slot_id' => isset($_POST['slot_id']) ? absint($_POST['slot_id']) : 0,
            'consent' => isset($_POST['consent_privacy']) ? 1 : 0,
        );

        if ($posted_course_id !== $course_id) {
            $messages[] = 'Die AG-Zuordnung der Anmeldung ist ungültig. Bitte die Detailseite neu laden.';
        }
        if (!flzags_is_valid_class($input['class_name'])) {
            $messages[] = 'Bitte eine gültige Klasse auswählen.';
        }
        if ($input['first_name'] === '' || $input['last_name'] === '') {
            $messages[] = 'Bitte Vor- und Nachname der Schülerin/des Schülers eintragen.';
        }
        if ($input['student_email'] === '' || !is_email($input['student_email'])) {
            $messages[] = 'Bitte eine gültige E-Mail-Adresse der Schülerin/des Schülers für die Bestätigung eintragen.';
        }
        if ($input['slot_id'] <= 0) {
            $messages[] = 'Bitte einen AG-Slot auswählen.';
        }
        if (!$input['consent']) {
            $messages[] = 'Die Datenschutzhinweise müssen bestätigt werden.';
        }

        return array($messages, $input);
    }

    /**
     * Prüft Slot, Jahrgang, Kapazität und Duplikate und legt die Anmeldung atomar an.
     *
     * @param array<string,mixed> $input Validierte Eingaben aus read_frontend_registration_post().
     */
    private function persist_frontend_registration(string $school_year, int $course_id, array $input): array
    {
        // Die Sperre serialisiert Kapazitätsprüfungen und Insert für diesen Termin.
        $slot = $this->backend->get_slot_with_course($input['slot_id'], true);
        if (
            !$slot
            || (int) $slot->course_id !== $course_id
            || $slot->school_year !== $school_year
            || empty($slot->is_active)
            || empty($slot->course_active)
            || empty($slot->course_visible)
            || empty($slot->registration_open)
        ) {
            return array('success' => false, 'messages' => array('Der gewählte AG-Slot ist nicht verfügbar.'));
        }

        if (!flzags_grade_is_allowed($input['class_name'], (string) $slot->allowed_grades, !empty($slot->only_grade_7))) {
            return array('success' => false, 'messages' => array('Dieser AG-Slot ist für den gewählten Jahrgang nicht freigegeben.'));
        }

        try {
            flzags_assert_slot_capacity_available($slot);
        } catch (UnexpectedValueException $error) {
            return array('success' => false, 'messages' => array($error->getMessage()));
        }

        $duplicate_criteria = array(
            'school_year' => $school_year,
            'class_name' => $input['class_name'],
            'student_first_name' => $input['first_name'],
            'student_last_name' => $input['last_name'],
            'status' => 'active',
        );
        if (flzags_multiple_registrations_enabled()) {
            $duplicate_criteria['course_id'] = (int) $slot->course_id;
        }
        if (
            '7' === flzags_extract_grade_key($input['class_name'])
            && flzags_grade_7_exclusive_window_active()
            && FLZAGS_Registration::find_active_for_student($school_year, $input['class_name'], $input['first_name'], $input['last_name']) instanceof FLZAGS_Registration
        ) {
            return array(
                'success' => false,
                'messages' => array('Für Klasse 7 ist während des konfigurierten Anmeldezeitraums nur eine aktive AG-Anmeldung möglich.'),
            );
        }
        $duplicate = FLZAGS_Registration::count_by($duplicate_criteria);
        if ($duplicate > 0) {
            return array(
                'success' => false,
                'messages' => array('Für diese Schüler*in existiert in diesem Schuljahr bereits eine aktive AG-Anmeldung. Änderungen bitte über die Schule veranlassen.'),
            );
        }

        $now = current_time('mysql');
        $registration = new FLZAGS_Registration(array(
            'course_id' => (int) $slot->course_id,
            'slot_id' => (int) $slot->id,
            'school_year' => $school_year,
            'class_name' => $input['class_name'],
            'grade_key' => flzags_extract_grade_key($input['class_name']),
            'student_first_name' => $input['first_name'],
            'student_last_name' => $input['last_name'],
            'student_email' => $input['student_email'],
            'status' => 'active',
            'consent_privacy' => $input['consent'],
            'is_confirmed' => 0,
            'activation_token' => wp_generate_password(64, false, false),
            'activation_expires_at' => current_datetime()->modify('+' . flzags_unconfirmed_registration_release_hours() . ' hours')->format('Y-m-d H:i:s'),
            'created_at' => $now,
            'updated_at' => $now,
        ));
        $registration->save();

        return array(
            'success' => true,
            'messages' => array('Die AG-Anmeldung wurde vorgemerkt. Bitte bestätigen Sie sie über den Link in der E-Mail.'),
            'registration' => $registration,
            'slot' => $slot,
        );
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
            $course = $this->backend->get_public_course_for_detail_page($page_id, flzags_current_school_year());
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
                'open' => $this->backend->is_registration_post_for_course((int) $course->id),
                'class' => 'flz-ags-registration-panel',
            ));
        } catch (Throwable $error) {
            $this->rendering_embedded_registration = false;
            flzags_log_error($error, 'Automatisches Einbetten der AG-Anmeldung');
            return $content;
        }
    }
}
