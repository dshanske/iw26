<?php
/**
 * Code that improves theme support for various plugins
 */

function iw26_plugin_support() {
	/*
	 * Adds support for Syndication Links
	 */
	if ( class_exists( 'Syn_Meta' ) && has_filter( 'the_content', array( 'Syn_Config', 'the_content' ) ) ) {
		remove_filter( 'the_content', array( 'Syn_Config', 'the_content' ), 30 );
	}
	/*
	 * Adds support for Simple Location
	 */
	if ( class_exists( 'Simple_Location_Plugin' ) && has_filter( 'the_content', array( 'Geo_Data', 'location_content' ) ) ) {
		remove_filter( 'the_content', array( 'Geo_Data', 'location_content' ), 12 );
	}

}

add_action( 'init', 'iw26_plugin_support', 11 );

require get_template_directory() . '/inc/class-iw26-comment-walker.php';

/**
 * Uses the theme's comment walker, which adds Microformats 2 to comments.
 *
 * Runs after the Webmention plugin sets its own walker (priority 5); the theme's
 * walker extends it when the plugin is active. The walker's markup is HTML5, which
 * ClassicPress always uses; the format is set so that WordPress uses it too, even
 * if something removes the theme's html5 support.
 *
 * @param array $args wp_list_comments() arguments.
 * @return array
 */
function iw26_list_comments_args( $args ) {
	$args['walker'] = new IW26_Comment_Walker();
	$args['format'] = 'html5';
	return $args;
}
add_filter( 'wp_list_comments_args', 'iw26_list_comments_args' );

/**
 * Returns the number of comments shown in the comment list.
 *
 * When the Webmention plugin shows reactions (likes, reposts, bookmarks and so on)
 * separately as facepiles, they are left out of the count, as they are of the list.
 *
 * @param int|WP_Post $post Optional. Post ID or object. Defaults to the current post.
 * @return int
 */
function iw26_get_comments_count( $post = 0 ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 0;
	}
	if ( ! function_exists( 'separate_webmentions_from_comments' ) || ! separate_webmentions_from_comments() ) {
		return (int) get_comments_number( $post );
	}
	return (int) get_comments(
		array(
			'post_id'      => $post->ID,
			'status'       => 'approve',
			'count'        => true,
			'type__not_in' => get_webmention_comment_type_names(),
		)
	);
}

/**
 * Returns the ID of the site's representative author.
 *
 * This is the default author when the IndieWeb plugin's single-author mode is on,
 * otherwise the only user with published posts. Unlike is_multi_author(), posts
 * without an author (post_author 0, as some Micropub clients create) don't count
 * as a second author.
 *
 * @return int User ID, or 0 if there is no single author.
 */
function iw26_get_representative_author_id() {
	if ( 1 === (int) get_option( 'iw_single_author' ) ) {
		return (int) get_option( 'iw_default_author' );
	}
	$users = get_users(
		array(
			'has_published_posts' => array( 'post' ),
			'number'              => 2,
			'fields'              => 'ID',
		)
	);
	return ( 1 === count( $users ) ) ? (int) $users[0] : 0;
}

/**
 * Returns an h-card for a user.
 *
 * Uses the IndieWeb plugin's h-card when it is active, and otherwise the theme's
 * template-parts/biography.php.
 *
 * @param int   $user_id User ID.
 * @param array $args    Optional. Display arguments for \Indieweb\Hcard\User::hcard(),
 *                       such as 'me' to include rel-me links.
 * @return string The h-card HTML, or an empty string for an unknown user.
 */
function iw26_get_author_hcard( $user_id, $args = array() ) {
	$user_id = (int) $user_id;
	if ( ! $user_id || ! get_userdata( $user_id ) ) {
		return '';
	}
	if ( class_exists( '\Indieweb\Hcard\User' ) ) {
		$hcard = \Indieweb\Hcard\User::hcard( $user_id, $args );
		return $hcard ? $hcard : '';
	}
	ob_start();
	get_template_part( 'template-parts/biography', null, array( 'user_id' => $user_id ) );
	return ob_get_clean();
}

/**
 * Displays an h-card for a user.
 *
 * @see iw26_get_author_hcard()
 *
 * @param int   $user_id User ID.
 * @param array $args    Optional. Display arguments.
 * @return void
 */
function iw26_the_author_hcard( $user_id, $args = array() ) {
	echo iw26_get_author_hcard( $user_id, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the plugin's template or biography.php.
}
