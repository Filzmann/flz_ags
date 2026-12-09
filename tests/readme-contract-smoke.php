<?php
// readme.txt-Vertrag fürs wordpress.org-Directory: Stable tag == Plugin-Version,
// "Tested up to"/"Requires at least"/"Requires PHP" vorhanden, Text Domain == Slug.
// Die dynamische Prüfung "Tested up to >= aktuelle WP-Version" läuft in der CI
// (scripts/verify-directory-contract.php im Workspace).

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

$root     = dirname( __DIR__ );
$slug     = basename( $root );
$main     = (string) file_get_contents( $root . '/' . $slug . '.php' );
$readme   = (string) file_get_contents( $root . '/readme.txt' );
$failures = array();

$header = function ( string $src, string $name ): ?string {
	if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':\s*(.+)$/mi', $src, $m ) ) {
		return trim( $m[1] );
	}
	return null;
};

$version     = $header( $main, 'Version' );
$text_domain = $header( $main, 'Text Domain' );
$stable_tag  = $header( $readme, 'Stable tag' );
$tested_up   = $header( $readme, 'Tested up to' );
$requires_wp = $header( $readme, 'Requires at least' );
$requires_php = $header( $readme, 'Requires PHP' );

if ( null === $version || '' === $version ) {
	$failures[] = 'Plugin-Header "Version" fehlt.';
}
if ( $stable_tag !== $version ) {
	$failures[] = "readme Stable tag ($stable_tag) != Plugin-Version ($version).";
}
if ( null === $tested_up || ! preg_match( '/^\d+\.\d+/', $tested_up ) ) {
	$failures[] = 'readme "Tested up to" fehlt oder ist keine Version.';
}
if ( null === $requires_wp || ! preg_match( '/^\d+\.\d+/', $requires_wp ) ) {
	$failures[] = 'readme "Requires at least" fehlt oder ist keine Version.';
}
if ( null === $requires_php || '' === $requires_php ) {
	$failures[] = 'readme "Requires PHP" fehlt.';
}
if ( $text_domain !== str_replace( '_', '-', $slug ) ) {
	$failures[] = "Text Domain ($text_domain) entspricht nicht dem Slug ($slug).";
}

if ( $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

echo "OK: flz_ags readme contract smoke test\n";
