<?php

defined( 'ABSPATH' ) || exit;

/**
 * Versand der AG-Benachrichtigungsmails (Bestätigung, Lebenszyklus unbestätigter Anmeldungen).
 */
class FLZAGS_Mailer
{
    public function send_registration_confirmation_email(FLZAGS_Registration $registration, object $slot): void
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
}
