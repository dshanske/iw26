<?php
/**
 * Fails when Theme Check reports problems that apply to this theme.
 *
 * Usage: php bin/check-theme-check.php theme-check.json
 *
 * Reads the output of `wp theme-check run iw26 --format=json`. REQUIRED and WARNING
 * results fail, except those listed in $iw26_ignored, which only apply to block
 * themes or to the WordPress.org theme directory. RECOMMENDED and INFO results are
 * printed but don't fail.
 *
 * @package IW26
 */

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 2 );
}

/*
 * Results that don't apply to a ClassicPress-first theme distributed from GitHub, each
 * matched by a fragment of its message:
 * - Update URI: required by ClassicPress for themes outside its directory; Theme Check
 *   rejects it because it only checks for the WordPress.org directory.
 * - unsplash.com: the readme credits the CC0 photo in Twenty Sixteen's screenshot;
 *   WordPress.org's rule against Unsplash images postdates it. Replacing the
 *   screenshot is noted for the ClassicPress directory in #24.
 * - role="search" in originalofform.php: Syndication Links' "find the original" form,
 *   not the site search, so get_search_form() doesn't apply.
 */
$iw26_ignored = array(
	'Update URI',
	'unsplash.com',
	'role="search" was found in originalofform.php',
);

$iw26_results = json_decode( (string) file_get_contents( $argv[1] ), true );
if ( ! is_array( $iw26_results ) ) {
	fwrite( STDERR, "Could not read Theme Check results.\n" );
	exit( 2 );
}

$iw26_failures = 0;
foreach ( $iw26_results as $iw26_result ) {
	$iw26_type    = isset( $iw26_result['type'] ) ? $iw26_result['type'] : '';
	$iw26_message = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags_cli( isset( $iw26_result['value'] ) ? $iw26_result['value'] : '' ) ) );
	$iw26_ignore  = false;
	foreach ( $iw26_ignored as $iw26_fragment ) {
		if ( false !== strpos( $iw26_message, $iw26_fragment ) ) {
			$iw26_ignore = true;
		}
	}
	$iw26_fails = in_array( $iw26_type, array( 'REQUIRED', 'WARNING' ), true ) && ! $iw26_ignore;
	if ( $iw26_fails ) {
		++$iw26_failures;
	}
	printf( "%s %s: %s\n", $iw26_fails ? 'FAIL' : ( $iw26_ignore ? 'ignored' : 'note' ), $iw26_type, $iw26_message );
}

echo $iw26_failures ? "\n{$iw26_failures} Theme Check result(s) to fix.\n" : "\nNo Theme Check results to fix.\n";
exit( $iw26_failures ? 1 : 0 );

/**
 * Strips tags without WordPress loaded.
 *
 * @param string $text Text with HTML.
 * @return string
 */
function wp_strip_all_tags_cli( $text ) {
	return html_entity_decode( strip_tags( $text ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress isn't loaded.
}
