<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$main = file_get_contents($root . '/flz_ags.php');
$rest_file = $root . '/includes/rest.php';
if (false === $main || !is_file($rest_file)) {
	throw new RuntimeException('Hauptdatei oder includes/rest.php fehlt.');
}
$rest = file_get_contents($rest_file);

if (!preg_match("/require_once.*includes\/rest\.php/", $main)) {
	throw new RuntimeException('includes/rest.php wird nicht im Bootstrap geladen.');
}
if (!str_contains($rest, 'register_rest_route(') || !str_contains($rest, "'flz/v1'")) {
	throw new RuntimeException('REST-Namespace flz/v1 fehlt.');
}
$routes = substr_count($rest, 'register_rest_route(');
$cbs    = substr_count($rest, "'permission_callback'");
if ($routes < 1 || $routes !== $cbs) {
	throw new RuntimeException("Jede Route braucht genau ein permission_callback ($routes Routen, $cbs Callbacks).");
}
if (!str_contains($rest, 'sanitize_callback')) {
	throw new RuntimeException('Routen-Argumente ohne sanitize_callback.');
}
// Anmeldedaten von Schüler*innen dürfen öffentlich nicht auslesbar sein; nur Aggregate (count_by) sind zulässig.
foreach (array('student_first_name', 'student_last_name', 'student_email', 'consent_privacy', 'activation_token') as $forbidden) {
	if (str_contains($rest, $forbidden)) {
		throw new RuntimeException('REST-Datei referenziert personenbezogene Spalte: ' . $forbidden);
	}
}

echo "OK: flz_ags REST contract smoke\n";
