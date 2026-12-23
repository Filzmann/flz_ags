<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$entrypoint = file_get_contents($root . '/flz_ags.php');
$upgrade = file_get_contents($root . '/activate-deactivate.php');

foreach (
	array(
		"define('FLZAGS_VERSION', '0.7.12')" => $entrypoint,
		"define('FLZAGS_DB_VERSION', '2.5.0')" => $entrypoint,
		'flzags_migrate_legacy_prefix' => $upgrade,
		"get_option('flzags_db_version'" => $upgrade,
		"update_option('flzags_db_version', FLZAGS_DB_VERSION" => $upgrade,
		'flzags_upgrade_registration_identity_v2' => $upgrade,
		'flzags_upgrade_leader_assignment_and_multiple_registrations_v21' => $upgrade,
	) as $needle => $source
) {
	if (!is_string($source) || !str_contains($source, $needle)) {
		throw new RuntimeException('Der getrennte AG-Schemaversionsvertrag fehlt: ' . $needle);
	}
}

echo "OK: flz_ags schema version smoke test\n";
