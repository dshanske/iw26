<?php
/**
 * The form for finding a post by the URL of one of its syndicated copies.
 *
 * Syndication Links' get_original_of_form() uses this template when the theme has one.
 *
 * @package IW26
 */

?>
<form method="get" id="originalofform" class="original-of-form" action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search">
	<label for="original-of" class="screen-reader-text"><?php esc_html_e( 'URL of a syndicated copy', 'iw26' ); ?></label>
	<input type="url" class="field" name="original-of" value="<?php echo esc_attr( get_query_var( 'original-of' ) ); ?>" id="original-of" placeholder="<?php esc_attr_e( 'https://example.com/&hellip;', 'iw26' ); ?>" />
	<input type="submit" class="submit" id="originalofsubmit" value="<?php esc_attr_e( 'Look up original', 'iw26' ); ?>" />
</form>
