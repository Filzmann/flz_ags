<?php

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$plugin = implode("
", array_map('file_get_contents', array_merge(glob(dirname(__DIR__) . '/includes/class-flzags.php'), (function () { $f = array_merge(array_merge(array(dirname(__DIR__) . '/includes/class-flzags-mailer.php', dirname(__DIR__) . '/includes/class-flzags-mail-cron.php', dirname(__DIR__) . '/includes/class-flzags-csv.php'), array(dirname(__DIR__) . '/backend/class-flzags-backend.php'), array(dirname(__DIR__) . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));
$settings = file_get_contents( dirname( __DIR__ ) . '/templates/admin-settings.php' );
$activation = file_get_contents( dirname( __DIR__ ) . '/activate-deactivate.php' );
$entrypoint = file_get_contents( dirname( __DIR__ ) . '/flz_ags.php' );
$model = file_get_contents( dirname( __DIR__ ) . '/includes/models/class-flzags-registration.php' );
if ( false === $plugin || false === $settings || false === $activation || false === $entrypoint || false === $model ) {
	throw new RuntimeException( 'Die Quellen für den Datenschutzvertrag konnten nicht gelesen werden.' );
}

function flzags_retention_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

flzags_retention_assert( str_contains( $activation, "add_option('flzags_registration_retention_enabled', 0)" ), 'Automatische Löschung ist nicht sicher standardmäßig deaktiviert.' );
flzags_retention_assert( str_contains( $activation, "add_option('flzags_registration_retention_months', 24)" ), 'Es fehlt eine nachvollziehbare Standardfrist.' );
flzags_retention_assert( str_contains( $settings, 'Alte Anmeldungen automatisch löschen' ), 'Die Datenschutzeinstellung ist nicht verständlich beschriftet.' );
flzags_retention_assert( str_contains( $settings, "'name' => 'registration_retention_months'" ), 'Die Aufbewahrungsfrist ist nicht konfigurierbar.' );
flzags_retention_assert( str_contains( $settings, 'Anmeldedatum' ), 'Die UI erklärt die maßgebliche Fristbasis nicht.' );
flzags_retention_assert( str_contains( $plugin, "add_action('flzags_daily_registration_cleanup'" ), 'Der tägliche Aufräumjob ist nicht registriert.' );
flzags_retention_assert( str_contains( $plugin, "if (!(bool) get_option('flzags_registration_retention_enabled', 0))" ), 'Der Cron-Job löscht möglicherweise trotz deaktivierter Datenschutzregel.' );
flzags_retention_assert( str_contains( $plugin, "add_action('admin_post_flzags_delete_old_registrations'" ), 'Die manuelle Löschaktion ist nicht registriert.' );
flzags_retention_assert( str_contains( $entrypoint, "register_deactivation_hook(__FILE__, 'flzags_deactivate_plugin')" ), 'Die Deaktivierung räumt den Cron-Termin nicht auf.' );
flzags_retention_assert( str_contains( $model, 'WHERE created_at < %s' ), 'Die Löschfrist basiert nicht auf dem ursprünglichen Anmeldedatum.' );
flzags_retention_assert( ! str_contains( $model, 'WHERE updated_at < %s' ), 'Eine spätere Statusänderung verfälscht die Löschfrist.' );

$manual_start = strpos( $plugin, 'public function handle_delete_old_registrations(): void' );
$manual_end = strpos( $plugin, 'public function handle_scheduled_registration_cleanup(): void', $manual_start ?: 0 );
flzags_retention_assert( false !== $manual_start && false !== $manual_end, 'Die manuelle Löschaktion konnte nicht isoliert werden.' );
$manual = substr( $plugin, $manual_start, $manual_end - $manual_start );
flzags_retention_assert( str_contains( $manual, 'flzags_assert_admin_permission();' ), 'Die manuelle Löschung prüft keine Berechtigung.' );
flzags_retention_assert( str_contains( $manual, "check_admin_referer('flzags_delete_old_registrations')" ), 'Die manuelle Löschung prüft keinen Nonce.' );
flzags_retention_assert( str_contains( $manual, "isset(\$_POST['confirm_delete_old_registrations'])" ), 'Die manuelle Löschung verlangt keine bewusste Bestätigung.' );
flzags_retention_assert( str_contains( $manual, 'FLZAGS_Model::transaction(' ), 'Die manuelle Löschung ist nicht atomar.' );

echo "OK: flz_ags registration retention smoke test\n";
