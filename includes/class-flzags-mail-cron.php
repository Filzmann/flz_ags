<?php

defined( 'ABSPATH' ) || exit;

class FLZAGS_Mail_Cron
{
    private FLZAGS_Mailer $mailer;

    public function __construct(FLZAGS_Mailer $mailer)
    {
        $this->mailer = $mailer;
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
                $this->mailer->send_unconfirmed_registration_lifecycle_email($registration, 'warning');
            }
            foreach (FLZAGS_Registration::find_pending_expired($now) as $registration) {
                $recipient = (string) $registration->student_email;
                $registration->delete();
                $this->mailer->send_unconfirmed_registration_lifecycle_email($registration, 'released', $recipient);
            }
        } catch (Throwable $error) {
            flzags_log_error($error, 'Automatische Freigabe vorgemerkter AG-Anmeldungen');
        }
    }

        public function handle_delete_old_registrations(): void
    {
        flzags_assert_admin_permission();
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
            flzags_redirect_admin_error(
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
