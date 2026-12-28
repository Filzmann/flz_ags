<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$model = file_get_contents($root . '/includes/models/class-flzags-registration.php');
$upgrade = file_get_contents($root . '/activate-deactivate.php');
$controller = implode("
", array_map('file_get_contents', array_merge(glob($root . '/includes/class-flzags.php'), (function () use ($root) { $f = array_merge(array_merge(array($root . '/includes/class-flzags-mailer.php', $root . '/includes/class-flzags-mail-cron.php', $root . '/includes/class-flzags-csv.php'), array($root . '/backend/class-flzags-backend.php'), array($root . '/frontend/class-flzags-frontend.php'))); usort($f, static fn($a, $b) => basename($a) <=> basename($b)); return $f; })())));

foreach (
	array(
		'student_key char(64) NOT NULL' => $model,
		'active_student_key char(64) NULL' => $model,
		'UNIQUE KEY active_student_course_key (active_student_key, course_id)' => $model,
		"'active' === \$this->status ? \$this->student_key : null" => $model,
		'flzags_registration_student_key' => $model,
		'ADD UNIQUE KEY active_student_course_key' => $upgrade,
		'flzags_has_active_registration_conflict' => $controller,
	) as $needle => $source
) {
	if (!is_string($source) || !str_contains($source, $needle)) {
		throw new RuntimeException('Die globale AG-Anmeldungseindeutigkeit fehlt: ' . $needle);
	}
}

// Der Duplikat-Precheck vor dem INSERT muss zur DB-Unique-Key-Logik passen:
// Ein pro Request zufälliger activation_token (oder is_confirmed/activation_expires_at)
// im WHERE-Clause macht den Check wirkungslos, sodass jeder Duplikat-INSERT den
// SQL-Fehler "Duplicate entry ... active_student_course_key" auslöst.
$duplicate_block = '';
if (is_string($controller) && preg_match('/\$duplicate_criteria\s*=\s*array\((.*?)\);/s', $controller, $matches)) {
	$duplicate_block = $matches[1];
}
if ($duplicate_block === '') {
	throw new RuntimeException('Duplikat-Precheck ($duplicate_criteria) wurde nicht gefunden.');
}
if (!str_contains($duplicate_block, "'status' => 'active'")) {
	throw new RuntimeException('Duplikat-Precheck muss aktive Anmeldungen (status = active) erkennen.');
}
foreach (array('activation_token', 'activation_expires_at', 'is_confirmed') as $forbidden) {
	if (str_contains($duplicate_block, $forbidden)) {
		throw new RuntimeException('Duplikat-Precheck darf nicht nach ' . $forbidden . ' filtern, sonst greift die DB-Unique-Key erst beim INSERT.');
	}
}

echo "OK: flz_ags registration uniqueness smoke test\n";
