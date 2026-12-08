<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$main = file_get_contents($root . '/flz_ags.php');
if (false === $main) {
	throw new RuntimeException('Hauptdatei fehlt.');
}

preg_match('/Text Domain:\s*(\S+)/m', $main, $header);
$domain = $header[1] ?? '';
// Header: Slug-Format (Bindestriche); Code-Domain: Verzeichnisname (Underscore).
if ('flz-ags' !== $domain) {
	throw new RuntimeException('Textdomain im Plugin-Header stimmt nicht: ' . $domain);
}

if (!preg_match('/function\s+flz_ags_load_textdomain\s*\(/', $main)) {
	throw new RuntimeException('Loader-Funktion flz_ags_load_textdomain() fehlt.');
}
if (!preg_match("/add_action\(\s*'init'[^;]*flz_ags_load_textdomain/s", $main)) {
	throw new RuntimeException('Der Textdomain-Loader ist nicht an init registriert (JIT-Loading ab WP 6.7).');
}
if (!preg_match("/load_plugin_textdomain\(\s*'flz-ags'.*languages/s", $main)) {
	throw new RuntimeException('load_plugin_textdomain() lädt nicht die Domain flz-ags aus /languages.');
}

echo "OK: flz_ags i18n contract smoke\n";
