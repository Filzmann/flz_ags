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

if (preg_match('/load_plugin_textdomain\s*\(/', $main)) {
	throw new RuntimeException('load_plugin_textdomain() darf im Directory-Plugin nicht aufgerufen werden.');
}

echo "OK: flz_ags i18n contract smoke\n";
