<?php

defined( 'ABSPATH' ) || exit;

trait FLZAGS_Mail_Cron_Trait
{
    private function send_registration_confirmation_email(FLZAGS_Registration $registration, object $slot): void
    {
        $recipient = sanitize_email((string) $registration->student_email);
        if ($recipient === '' || !is_email($recipient)) {
            throw new UnexpectedValueException('Für die AG-Bestätigungsmail fehlt eine gültige Empfängeradresse.');
        }

        $site_name = sanitize_text_field(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
        $admin_email = sanitize_email((string) get_option('admin_email'));
        $detail_url = get_permalink((int) get_queried_object_id());
        $slot_line = flzags_weekday_label($slot->weekday)
            . ', '
            . flzags_format_time($slot->start_time)
            . '–'
            . flzags_format_time($slot->end_time);

        $activation_url = add_query_arg(array(
            'flzags_activate' => '1',
            'token' => rawurlencode((string) $registration->activation_token),
        ), home_url('/'));
        $subject = 'Bitte AG-Anmeldung bestätigen: ' . (string) $slot->title;
        $message = implode("\n", array_filter(array(
            'Hallo,',
            '',
            'die AG-Anmeldung wurde vorgemerkt. Bitte bestätigen Sie sie über diesen Link:',
            $activation_url,
            '',
            'Ohne Bestätigung wird der reservierte Platz nach Ablauf der eingestellten Frist wieder freigegeben.',
            '',
            'Schüler*in: ' . (string) $registration->student_first_name . ' ' . (string) $registration->student_last_name,
            'Klasse: ' . flzags_class_label((string) $registration->class_name),
            'AG: ' . (string) $slot->title,
            'Termin: ' . $slot_line,
            'Schuljahr: ' . (string) $registration->school_year,
            '',
            is_string($detail_url) && $detail_url !== '' ? 'Detailseite: ' . $detail_url : '',
            '',
            !empty($slot->room) ? "Ersttreffpunkt: Raum " . (string) $slot->room : "",
            'Weitere Raumänderungen organisieren die AG-Leitungen direkt mit den Schülerinnen und Schülern.',
            'Die Anmeldung gilt bis auf Widerruf. Änderungen oder Widerrufe bitte über die Schule veranlassen.',
            '',
            'Viele Grüße',
            $site_name !== '' ? $site_name : 'Tagore-Gymnasium',
        )));
        $headers = array('Content-Type: text/plain; charset=UTF-8');
        if ($admin_email !== '') {
            $headers[] = 'From: ' . ($site_name !== '' ? $site_name : 'Tagore-Gymnasium') . ' <' . $admin_email . '>';
        }

        /**
         * Erlaubt lokale Tests oder spätere Fachanpassungen ohne Änderung der
         * Anmeldelogik. DDEV fängt wp_mail() üblicherweise in Mailpit/MailHog ab.
         */
        $mail = apply_filters(
            'flzags_confirmation_mail',
            array(
                'to'      => $recipient,
                'subject' => $subject,
                'message' => $message,
                'headers' => $headers,
            ),
            $registration,
            $slot
        );

        if (!is_array($mail) || empty($mail['to']) || empty($mail['subject']) || empty($mail['message'])) {
            throw new UnexpectedValueException('Die AG-Bestätigungsmail wurde durch einen Filter ungültig konfiguriert.');
        }

        $sent = wp_mail(
            (string) $mail['to'],
            (string) $mail['subject'],
            (string) $mail['message'],
            isset($mail['headers']) && is_array($mail['headers']) ? $mail['headers'] : array()
        );

        if (!$sent) {
            if ($this->mock_registration_confirmation_email($mail, $registration, $slot)) {
                return;
            }

            throw new RuntimeException('wp_mail() meldete einen Fehler beim Senden der AG-Bestätigungsmail.');
        }
    }

    /** Öffentlicher Token-Endpunkt: Der Token ist die alleinige Berechtigung für die Aktivierung. */
    public function handle_registration_activation(): void
    {
        if (!isset($_GET['flzags_activate'], $_GET['token']) || '1' !== sanitize_text_field(wp_unslash($_GET['flzags_activate']))) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
            return;
        }
        $token = sanitize_text_field(wp_unslash($_GET['token'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
        if ($token === '') {
            wp_die(esc_html__('Der Bestätigungslink ist ungültig.', 'flz-ags'));
        }

        try {
            $activated = FLZAGS_Model::transaction(function () use ($token): bool {
                $registration = FLZAGS_Registration::find_by_activation_token($token);
                if (!$registration instanceof FLZAGS_Registration || !empty($registration->is_confirmed) || !hash_equals((string) $registration->activation_token, $token)) {
                    return false;
                }
                $expires = strtotime((string) $registration->activation_expires_at);
                if (false === $expires || $expires < time()) {
                    return false;
                }
                $registration->is_confirmed = 1;
                $registration->activation_token = null;
                $registration->activation_expires_at = null;
                $registration->activation_warning_sent_at = null;
                $registration->updated_at = current_time('mysql');
                $registration->save();
                return true;
            }, 'Aktivieren einer AG-Anmeldung');
        } catch (Throwable $error) {
            flzags_log_error($error, 'Aktivieren einer AG-Anmeldung');
            $activated = false;
        }

        if ($activated) {
            wp_die(esc_html__('Die AG-Anmeldung wurde bestätigt.', 'flz-ags'));
        }
        wp_die(esc_html__('Dieser Bestätigungslink ist ungültig oder abgelaufen.', 'flz-ags'));
    }

    public function handle_scheduled_unconfirmed_registration_release(): void
    {
        if (!(bool) get_option('flzags_unconfirmed_registration_release_enabled', 0)) {
            return;
        }
        $now = current_datetime()->format('Y-m-d H:i:s');
        $warning_start = current_datetime()->modify('+' . flzags_unconfirmed_registration_warning_hours() . ' hours')->format('Y-m-d H:i:s');
        try {
            foreach (FLZAGS_Registration::find_pending_expiring_between($now, $warning_start) as $registration) {
                $registration->activation_warning_sent_at = $now;
                $registration->updated_at = $now;
                $registration->save();
                $this->send_unconfirmed_registration_lifecycle_email($registration, 'warning');
            }
            foreach (FLZAGS_Registration::find_pending_expired($now) as $registration) {
                $recipient = (string) $registration->student_email;
                $registration->delete();
                $this->send_unconfirmed_registration_lifecycle_email($registration, 'released', $recipient);
            }
        } catch (Throwable $error) {
            flzags_log_error($error, 'Automatische Freigabe vorgemerkter AG-Anmeldungen');
        }
    }

    private function send_unconfirmed_registration_lifecycle_email(FLZAGS_Registration $registration, string $kind, string $recipient = ''): void
    {
        $recipient = $recipient !== '' ? $recipient : (string) $registration->student_email;
        if (!is_email($recipient)) {
            return;
        }
        $warning = 'warning' === $kind;
        $subject = $warning ? 'Erinnerung: AG-Anmeldung bestätigen' : 'AG-Anmeldung wurde freigegeben';
        $message = $warning
            ? 'Bitte bestätigen Sie die vorgemerkte AG-Anmeldung mit dem bereits zugesandten Link. Andernfalls wird der Platz wieder freigegeben.'
            : 'Die vorgemerkte AG-Anmeldung ist abgelaufen. Der reservierte Platz wurde wieder freigegeben.';
        if (!wp_mail($recipient, $subject, $message, array('Content-Type: text/plain; charset=UTF-8'))) {
            throw new RuntimeException('Die Benachrichtigung zur AG-Freigabe konnte nicht versendet werden.');
        }
    }

    /**
     * Speichert lokale Mock-Mails, wenn die DDEV-Mailzustellung blockiert ist.
     *
     * In DDEV sollte Mailpit normale wp_mail()-Aufrufe abfangen. Falls ein
     * lokales SMTP-Plugin den Versand vorher ablehnt, bleibt der
     * Anmeldeprozess mit diesem lokalen Fallback trotzdem testbar. Außerhalb
     * der lokalen Umgebung ist der Mock standardmäßig aus.
     *
     * @param array<string,mixed> $mail Normalisierte Maildaten.
     */
    private function mock_registration_confirmation_email(array $mail, FLZAGS_Registration $registration, object $slot): bool
    {
        $should_mock = wp_get_environment_type() === 'local';
        $should_mock = (bool) apply_filters(
            'flzags_mock_confirmation_mail',
            $should_mock,
            $mail,
            $registration,
            $slot
        );

        if (!$should_mock) {
            return false;
        }

        set_transient('flzags_mock_confirmation_mail_last', array(
            'created_at' => current_time('mysql'),
            'course_id' => (int) $registration->course_id,
            'slot_id' => (int) $registration->slot_id,
        ), HOUR_IN_SECONDS);
        return true;
    }

    public function handle_delete_old_registrations(): void
    {
        $this->assert_admin_permission();
        check_admin_referer('flzags_delete_old_registrations');
        if (!isset($_POST['confirm_delete_old_registrations'])) {
            wp_die(esc_html__('Bitte bestätigen Sie die dauerhafte Löschung alter Anmeldungen.', 'flz-ags'));
        }

        try {
            $deleted = FLZAGS_Model::transaction(
                fn(): int => $this->delete_registrations_before(flzags_registration_retention_cutoff()),
                'Manuelles Löschen alter AG-Anmeldungen'
            );
        } catch (Throwable $error) {
            $this->redirect_admin_error(
                $error,
                'Manuelles Löschen alter AG-Anmeldungen',
                'delete-old-registrations',
                array('page' => 'flz-ags-settings')
            );
        }

        flzags_safe_redirect(flzags_admin_url(array('page' => 'flz-ags-settings', 'deleted' => $deleted)));
    }

    public function handle_scheduled_registration_cleanup(): void
    {
        if (!(bool) get_option('flzags_registration_retention_enabled', 0)) {
            return;
        }
        try {
            FLZAGS_Model::transaction(
                fn(): int => $this->delete_registrations_before(flzags_registration_retention_cutoff()),
                'Automatisches Löschen alter AG-Anmeldungen'
            );
        } catch (Throwable $error) {
            flzags_log_error($error, 'Automatisches Löschen alter AG-Anmeldungen');
        }
    }

    private function delete_registrations_before(string $cutoff): int
    {
        $deleted = 0;
        foreach (FLZAGS_Registration::find_created_before($cutoff) as $registration) {
            $deleted += $registration->delete();
        }
        return $deleted;
    }

    /**
     * Stellt möglichst viele Anmeldungen aus einem portablen Backup wieder her.
     * Nicht auflösbare Referenzen werden ausgelassen; der akzeptierte Teil wird atomar gespeichert.
     */
}
