<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$plugin = implode("
", array_map('file_get_contents', array_merge(glob($root . '/includes/class-flzags.php'), (function () use ($root) { $f = array_merge(array_merge(array($root . '/includes/class-flzags-mailer.php', $root . '/includes/class-flzags-mail-cron.php', $root . '/includes/class-flzags-csv.php'), array($root . '/backend/class-flzags-backend.php'), array($root . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));
$upgrade = file_get_contents($root . '/activate-deactivate.php');

if (str_contains($plugin, "update_option('flzags_mock_confirmation_mails'")) {
	throw new RuntimeException('Lokale Mock-Mails werden weiterhin dauerhaft mit personenbezogenem Inhalt gespeichert.');
}
foreach (
	array(
		"set_transient('flzags_mock_confirmation_mail_last'" => $plugin,
		'HOUR_IN_SECONDS' => $plugin,
		"delete_transient('flzags_mock_confirmation_mail_last')" => $plugin,
		"delete_option('flzags_mock_confirmation_mails')" => $upgrade,
	) as $needle => $source
) {
	if (!str_contains($source, $needle)) {
		throw new RuntimeException('Der kurzlebige datensparsame Mail-Capture-Vertrag fehlt: ' . $needle);
	}
}

echo "OK: flz_ags mail capture privacy smoke test\n";
