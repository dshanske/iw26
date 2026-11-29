<?php
/**
 * Functions which enhance the theme by hooking into WordPress
 */

/**
 * Adds custom classes to the array of body classes.
 *
 * @param array $classes Classes for the body element.
 * @return array
 */
function iw26_body_classes( $classes ) {
		// Adds a class of custom-background-image to sites with a custom background image.
	if ( get_background_image() ) {
		$classes[] = 'custom-background-image';
	}

	// Adds a class of group-blog to sites with more than 1 published author.
	if ( is_multi_author() ) {
		$classes[] = 'group-blog';
	}
	// Adds a class of no-sidebar to sites without active sidebar.
	if ( ! is_active_sidebar( 'sidebar-1' ) ) {
		$classes[] = 'no-sidebar';
	}
	// Lists of posts are an h-feed. On single posts and venues the root microformat is on
	// <main> instead (see iw26_get_main_class()), so the sidebar stays out of it.
	if ( ! is_singular() ) {
		$classes[] = 'hfeed';
		$classes[] = 'h-feed';
	} elseif ( 'page' === get_post_type() && ! is_front_page() ) {
		$classes[] = 'no-sidebar';
	}
	return $classes;
}
add_filter( 'body_class', 'iw26_body_classes' );

/**
 * Returns the classes for the <main> element.
 *
 * On a single post or attachment, <main> is the h-entry: it holds the post, its
 * comments and its navigation, but not the sidebar, whose widgets (such as an
 * author h-card) would otherwise be parsed as properties of the post. On a venue
 * it is the venue's h-card.
 *
 * @return string Space-separated classes.
 */
function iw26_get_main_class() {
	$classes = array( 'site-main' );
	if ( is_singular( 'venue' ) ) {
		$classes[] = 'h-card';
	} elseif ( is_singular() && ! is_page() ) {
		$classes[] = 'h-entry';
		$classes[] = 'hentry';
	}
	return implode( ' ', $classes );
}

/**
 * Adds custom classes to the array of body classes.
 *
 * @param array $classes Classes for the body element.
 * @return array
 */
function iw26_privacy_link( $link, $privacy_policy_url ) {
	$privacy_policy_url = get_privacy_policy_url();
	$policy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
	$page_title     = ( $policy_page_id ) ? get_the_title( $policy_page_id ) : '';
		 
	if ( $privacy_policy_url && $page_title ) {
		$link = sprintf(
			'<a class="privacy-policy-link" href="%s" rel="privacy-policy">%s</a>',
			esc_url( $privacy_policy_url ),
			esc_html( $page_title )
		);
	}
	return $link;
}

add_filter( 'the_privacy_policy_link', 'iw26_privacy_link', 10, 2 );


/**
 * Add a pingback url auto-discovery header for singularly identifiable articles.
 */
function iw26_pingback_header() {
	if ( is_singular() && pings_open() ) {
		printf( '<link rel="pingback" href="%1$s" />', esc_url( get_bloginfo( 'pingback_url' ) ) );
	}
}
add_action( 'wp_head', 'iw26_pingback_header' );

/**
 * Returns the URL of the current archive's first page.
 *
 * Unlike get_self_link(), which rebuilds the URL from the home URL's host and so
 * drops any port, this is the archive's own URL, without paging.
 *
 * @since 1.0.0
 *
 * @return string
 */
function iw26_get_archive_url() {
	return get_pagenum_link( 1, false );
}

/**
 * Displays the current archive's URL as the u-url of its h-feed.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_the_archive_feed_url() {
	printf( '<data class="u-url" value="%s"></data>', esc_url( iw26_get_archive_url() ) );
}

/**
 * Returns the URL of the site's main h-feed: the posts page, or the home page when it lists posts.
 *
 * @return string
 */
function iw26_get_h_feed_url() {
	$posts_page = (int) get_option( 'page_for_posts', 0 );
	if ( 'page' === get_option( 'show_on_front' ) && $posts_page ) {
		return (string) get_permalink( $posts_page );
	}
	return home_url( '/' );
}

/**
 * Points to the site's h-feed from pages that aren't one, for h-feed discovery.
 *
 * Consumers given a URL look for rel="alternate" links of type text/mf2+html and a
 * top-level h-feed at their URL (https://microformats.org/wiki/h-feed#Discovery).
 * Lists of posts are an h-feed themselves; single posts, pages and a static front
 * page link to the main one. Post Kinds' firehose view links to itself.
 *
 * @return void
 */
function iw26_feed_header() {
	$link = '<link rel="alternate" type="text/mf2+html" href="%1$s" title="%2$s" />' . PHP_EOL;
	if ( get_query_var( 'kind_firehose' ) ) {
		printf( $link, esc_url( iw26_get_archive_url() ), esc_attr( get_bloginfo( 'name' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} elseif ( is_singular() ) {
		printf( $link, esc_url( iw26_get_h_feed_url() ), esc_attr( get_bloginfo( 'name' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
add_action( 'wp_head', 'iw26_feed_header' );


/**
 * Adds custom classes to the array of post classes.
 *
 * @param array $classes Classes for the body element.
 * @return array
 */
function iw26_post_classes( $classes ) {
	$classes = array_diff( $classes, array( 'hentry' ) );
	if ( ! is_singular() ) {
		if ( 'venue' === get_post_type() ) {
			$classes[] = 'h-card';
		} elseif ( 'page' !== get_post_type() ) {
			// Adds a class for microformats v2
			$classes[] = 'h-entry';
			// add hentry to the same tag as h-entry
			$classes[] = 'hentry';
		}
	}
	return $classes;
}

add_filter( 'post_class', 'iw26_post_classes' );

/**
 * Adds mf2 to avatar
 *
 * @param array             $args Arguments passed to get_avatar_data(), after processing.
 * @param int|string|object $id_or_email A user ID, email address, or comment object
 * @return array $args
 */
function iw26_get_avatar_data( $args, $id_or_email ) {
	if ( ! isset( $args['class'] ) ) {
		$args['class'] = array();
	}
	if ( ! in_array( 'u-featured', $args['class'] ) ) {
		$args['class'][] = 'u-photo';
	}
	return $args;
}

add_filter( 'get_avatar_data', 'iw26_get_avatar_data', 11, 2 );

/**
 * Wraps the_content in e-content
 *
 * Runs at priority 1, before plugins add to the content, so their additions
 * (Post Kinds' response context, maps, syndication links) stay outside
 * e-content. The blank lines let wpautop, which runs later, give the first
 * paragraph its opening <p>.
 */
function iw26_the_content( $content ) {
	if ( is_feed() ) {
		return $content;
	}
	$wrap = '<div class="entry-content e-content">';
	if ( empty( $content ) ) {
		return $content;
	}
	return $wrap . "\n\n" . $content . "\n\n</div>";
}
add_filter( 'the_content', 'iw26_the_content', 1 );

/**
 * Wraps the_excerpt in p-summary.
 *
 * Runs at priority 1, before plugins add to the excerpt, so their additions stay
 * outside the summary. Feeds are left alone.
 *
 * @param string $content The excerpt.
 * @return string
 */
function iw26_the_excerpt( $content ) {
	if ( is_feed() || empty( $content ) || false !== strpos( $content, 'p-summary' ) ) {
		return $content;
	}
	return '<div class="entry-summary p-summary">' . $content . '</div>';
}
add_filter( 'the_excerpt', 'iw26_the_excerpt', 1 );

/**
 * Wraps the excerpt in p-summary when a the_excerpt filter rebuilds it.
 *
 * Post Kinds replaces the excerpt at priority 9 with its response display followed
 * by get_the_excerpt(), discarding the wrapped excerpt. Wrapping get_the_excerpt()
 * while the_excerpt filters run keeps the summary marked up. Elsewhere, such as in
 * meta descriptions, feeds and the REST API, the excerpt stays plain.
 *
 * @param string $excerpt The excerpt.
 * @return string
 */
function iw26_get_the_excerpt_in_the_excerpt( $excerpt ) {
	if ( ! doing_filter( 'the_excerpt' ) ) {
		return $excerpt;
	}
	return iw26_the_excerpt( $excerpt );
}
add_filter( 'get_the_excerpt', 'iw26_get_the_excerpt_in_the_excerpt', 99 );


/**
 * Returns the attachment ID of the image set for the current term archive.
 *
 * Reads the term's `image` meta on category, tag and custom taxonomy archives.
 *
 * @return int Attachment ID, or 0 if there is none.
 */
function iw26_get_archive_thumbnail_id() {
	if ( ! ( is_tax() || is_category() || is_tag() ) ) {
		return 0;
	}
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return 0;
	}
	return (int) get_term_meta( $term->term_id, 'image', true );
}

/**
 * Returns the URL of the thumbnail-size image for the current term archive.
 *
 * @return string|false Image URL, or false if there is none.
 */
function iw26_get_archive_thumbnail_url() {
	$image_id = iw26_get_archive_thumbnail_id();
	if ( ! $image_id ) {
		return false;
	}
	return wp_get_attachment_image_url( $image_id, 'thumbnail', true );
}

/**
 * Returns an img element for the current term archive's image.
 *
 * @return string Image HTML, or an empty string if there is none.
 */
function iw26_get_archive_thumbnail() {
	$image_id = iw26_get_archive_thumbnail_id();
	if ( ! $image_id ) {
		return '';
	}
	return wp_get_attachment_image( $image_id, 'thumbnail', true );
}

/**
 * Displays the current term archive's image.
 *
 * @return void
 */
function iw26_the_archive_thumbnail() {
	echo iw26_get_archive_thumbnail(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by wp_get_attachment_image().
}

/**
 * Adds the term archive's image to the RSS channel.
 *
 * @return void
 */
function iw26_image_rss() {
	$url = iw26_get_archive_thumbnail_url();
	if ( ! $url ) {
		return;
	}
	echo '<image>' . PHP_EOL;
	echo '<url>' . esc_url( $url ) . '</url>' . PHP_EOL;
	echo '<title>' . esc_html( wp_strip_all_tags( get_the_archive_title() ) ) . '</title>' . PHP_EOL;
	echo '<link>';
	self_link();
	echo '</link>' . PHP_EOL;
	echo '</image>' . PHP_EOL;
}

add_action( 'rss2_head', 'iw26_image_rss' );
add_action( 'rss_head', 'iw26_image_rss' );
add_action( 'commentsrss2_head', 'iw26_image_rss' );


function iw26_is_404_singular() {
	// If any of these are present it is an attempt to get a single object not an archive.
	foreach ( array( 'name', 'page', 'p', 'pagename', 'attachment', 'attachment_id' ) as $var ) {
		if ( get_query_var( $var ) ) {
			return true;
		}
	}
	return false;
}

function iw26_is_404_date() {
	// If any of these are present it is an attempt to get a date.
	foreach ( array( 'year', 'day', 'monthnum' ) as $var ) {
		if ( get_query_var( $var ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a post has content.
 *
 * @param int|WP_Post $post Optional. Post ID or object. Defaults to the current post.
 * @return bool
 */
function iw26_has_content( $post = 0 ) {
	$post = get_post( $post );
	return $post && ! empty( $post->post_content );
}

// Return the filename of an icon based on name if the file exists
function iw26_get_icon_filename( $name ) {
	$svg = sprintf( '%1$ssvg/%2$s.svg', plugin_dir_path( __DIR__ ), $name );
	if ( file_exists( $svg ) ) {
		return $svg;
	}
	return null;
}

function iw26_get_icon_svg( $icon ) {
	if ( ! is_string( $icon ) ) {
		return $icon;
	}

	$file = iw26_get_icon_filename( $icon );
	
	if ( $file ) {
		$icon = file_get_contents( $file ); // phpcs:ignore
		if ( $icon ) {
			return $icon;
		}
	}
	
	return null;
}

function iw26_get_icon( $name ) {
	$svg = iw26_get_icon_svg( $name );
	if ( ! $svg ) {
		return '';
	}
	return sprintf( '<span class="icon icon-%1$s">%2$s</span>', $name, $svg );
}

/**
 * Add dropdown icon if menu item has children.
 *
 * @param  string $title The menu item's title.
 * @param  object $item  The current menu item.
 * @param  array  $args  An array of wp_nav_menu() arguments.
 * @param  int    $depth Depth of menu item. Used for padding.
 * @return string $title The menu item's title with dropdown icon.
 */
function iw26_dropdown_icon_to_menu_link( $title, $item, $args, $depth ) {
	if ( 'primary' === $args->theme_location ) {
		foreach ( $item->classes as $value ) {
			if ( 'menu-item-has-children' === $value || 'page_item_has_children' === $value ) {
				$title = $title . iw26_get_icon( 'expand' );
			}
		}
	}

	return $title;
}
add_filter( 'nav_menu_item_title', 'iw26_dropdown_icon_to_menu_link', 10, 4 );

/**
 * Add icon to widget title for specific widgets.
 **/

function iw26_widget_title( $title, $instance = null, $id_base = null ) {
	if ( 'tempus_thisweek_widget' === $id_base ) {
		$title = iw26_get_icon( 'week' ) . $title;
	}
	if ( 'tempus_onthisday_widget' === $id_base ) {
		$title = iw26_get_icon( 'day' ) . $title;
	}
	return $title;
}
add_filter( 'widget_title', 'iw26_widget_title', 10, 3 );

function iw26_comment_reply_link_args( $args, $comment, $post ) {
	$args['reply_text'] = iw26_get_icon( 'reply' ) . '<span class="screen-reader-text">' . $args['reply_text'] . '</span>';
	return $args;
}

add_filter( 'comment_reply_link_args', 'iw26_comment_reply_link_args', 10, 3 );

function iw26_adjacent_post_link( $output, $format, $link, $post, $adjacent ) {
	if ( ! $post ) {
		return $output;
	}
	$previous = ( 'previous' === $adjacent );
		
	if ( empty( $post->post_title ) ) {
		if ( ! empty( $post->post_excerpt ) ) {
			$title = mb_strimwidth( wp_strip_all_tags( $post->post_excerpt ), 0, 40, '...' );
		} elseif ( ! empty( $post->post_content ) ) {
			$title = mb_strimwidth( wp_strip_all_tags( $post->post_content ), 0, 40, '...' );
		} else {
			$title = get_the_date( 'Y ' . get_option( 'time_format' ), $post );
		}

		if ( function_exists( 'kind_get_the_title' ) ) {
			$title = kind_get_the_title( $post, array( 'photo_size' => 'thumbnail' ) );
		}

		/** This filter is documented in wp-includes/post-template.php */
		$title = apply_filters( 'the_title', $title, $post->ID );
			   
		$date = mysql2date( get_option( 'date_format' ), $post->post_date );
		$rel  = $previous ? 'prev' : 'next';

		$string = '<a href="' . get_permalink( $post ) . '" rel="' . $rel . '">';
		
		$inlink = str_replace( '%title', $title, $link );
		$inlink = str_replace( '%date', $date, $inlink );
		$inlink = $string . $inlink . '</a>';
										 
		$output = str_replace( '%link', $inlink, $format );
	}                             

	return $output;
}

add_filter( 'next_post_link', 'iw26_adjacent_post_link', 11, 5 );
add_filter( 'previous_post_link', 'iw26_adjacent_post_link', 11, 5 );

function iw26_previous_posts_link_attributes( $attr ) {
	$attr   = explode( ' ', $attr );
	$attr[] = 'rel="prev"';
	return trim( implode( ' ', $attr ) );
}

add_filter( 'previous_posts_link_attributes', 'iw26_previous_posts_link_attributes', 9 );


function iw26_next_posts_link_attributes( $attr ) {
	$attr   = explode( ' ', $attr );
	$attr[] = 'rel="next"';
	return trim( implode( ' ', $attr ) );
}

add_filter( 'next_posts_link_attributes', 'iw26_next_posts_link_attributes', 9 );

function iw26_paginate_links( $r, $args = '' ) {
	global $wp_query, $wp_rewrite;
 
	// Setting up default values based on the current URL.
	$pagenum_link = html_entity_decode( get_pagenum_link() );
	$url_parts    = explode( '?', $pagenum_link );
 
	// Get max pages and current page out of the current query, if available.
	$total   = isset( $wp_query->max_num_pages ) ? $wp_query->max_num_pages : 1;
	$current = get_query_var( 'paged' ) ? (int) get_query_var( 'paged' ) : 1;
 
	// Append the format placeholder to the base URL.
	$pagenum_link = trailingslashit( $url_parts[0] ) . '%_%';
 
	// URL base depends on permalink settings.
	$format  = $wp_rewrite->using_index_permalinks() && ! strpos( $pagenum_link, 'index.php' ) ? 'index.php/' : '';
	$format .= $wp_rewrite->using_permalinks() ? user_trailingslashit( $wp_rewrite->pagination_base . '/%#%', 'paged' ) : '?paged=%#%';
 
	$defaults = array(
		'base'               => $pagenum_link, // http://example.com/all_posts.php%_% : %_% is replaced by format (below).
		'format'             => $format, // ?page=%#% : %#% is replaced by the page number.
		'total'              => $total,
		'current'            => $current,
		'aria_current'       => 'page',
		'show_all'           => false,
		'prev_next'          => true,
		'prev_text'          => __( '&laquo; Previous' ),
		'next_text'          => __( 'Next &raquo;' ),
		'end_size'           => 1,
		'mid_size'           => 2,
		'type'               => 'plain',
		'add_args'           => array(), // Array of query args to add.
		'add_fragment'       => '',
		'before_page_number' => '',
		'after_page_number'  => '',
	);
 
	$args = wp_parse_args( $args, $defaults );
 
	if ( ! is_array( $args['add_args'] ) ) {
		$args['add_args'] = array();
	}
 
	// Merge additional query vars found in the original URL into 'add_args' array.
	if ( isset( $url_parts[1] ) ) {
		// Find the format argument.
		$format       = explode( '?', str_replace( '%_%', $args['format'], $args['base'] ) );
		$format_query = isset( $format[1] ) ? $format[1] : '';
		wp_parse_str( $format_query, $format_args );
 
		// Find the query args of the requested URL.
		wp_parse_str( $url_parts[1], $url_query_args );
 
		// Remove the format argument from the array of query arguments, to avoid overwriting custom format.
		foreach ( $format_args as $format_arg => $format_arg_value ) {
			unset( $url_query_args[ $format_arg ] );
		}
 
		$args['add_args'] = array_merge( $args['add_args'], urlencode_deep( $url_query_args ) );
	}
 
	// Who knows what else people pass in $args.
	$total = (int) $args['total'];
	if ( $total < 2 ) {
		return;
	}
	$current  = (int) $args['current'];
	$end_size = (int) $args['end_size']; // Out of bounds? Make it the default.
	if ( $end_size < 1 ) {
		$end_size = 1;
	}
	$mid_size = (int) $args['mid_size'];
	if ( $mid_size < 0 ) {
		$mid_size = 2;
	}
 
	$add_args   = $args['add_args'];
	$r          = '';
	$page_links = array();
	$dots       = false;
 
	if ( $args['prev_next'] && $current && 1 < $current ) :
		$link = str_replace( '%_%', 2 == $current ? '' : $args['format'], $args['base'] );
		$link = str_replace( '%#%', $current - 1, $link );
		if ( $add_args ) {
			$link = add_query_arg( $add_args, $link );
		}
		$link .= $args['add_fragment'];
 
		$page_links[] = sprintf(
			'<a class="prev page-numbers" href="%s" rel="prev">%s</a>',
			/**
			 * Filters the paginated links for the given archive pages.
			 *
			 * @since 3.0.0
			 *
			 * @param string $link The paginated link URL.
			 */
			esc_url( apply_filters( 'paginate_links', $link ) ),
			$args['prev_text']
		);
	endif;
 
	for ( $n = 1; $n <= $total; $n++ ) :
		if ( $n == $current ) :
			$page_links[] = sprintf(
				'<span aria-current="%s" class="page-numbers current">%s</span>',
				esc_attr( $args['aria_current'] ),
				$args['before_page_number'] . number_format_i18n( $n ) . $args['after_page_number']
			);
 
			$dots = true;
		else :
			if ( $args['show_all'] || ( $n <= $end_size || ( $current && $n >= $current - $mid_size && $n <= $current + $mid_size ) || $n > $total - $end_size ) ) :
				$link = str_replace( '%_%', 1 == $n ? '' : $args['format'], $args['base'] );
				$link = str_replace( '%#%', $n, $link );
				if ( $add_args ) {
					$link = add_query_arg( $add_args, $link );
				}
				$link .= $args['add_fragment'];
 
				$page_links[] = sprintf(
					'<a class="page-numbers" href="%s">%s</a>',
					/** This filter is documented in wp-includes/general-template.php */
					esc_url( apply_filters( 'paginate_links', $link ) ),
					$args['before_page_number'] . number_format_i18n( $n ) . $args['after_page_number']
				);
 
				$dots = true;
			elseif ( $dots && ! $args['show_all'] ) :
				$page_links[] = '<span class="page-numbers dots">' . __( '&hellip;' ) . '</span>';
 
				$dots = false;
			endif;
		endif;
	endfor;
 
	if ( $args['prev_next'] && $current && $current < $total ) :
		$link = str_replace( '%_%', $args['format'], $args['base'] );
		$link = str_replace( '%#%', $current + 1, $link );
		if ( $add_args ) {
			$link = add_query_arg( $add_args, $link );
		}
		$link .= $args['add_fragment'];
 
		$page_links[] = sprintf(
			'<a class="next page-numbers" href="%s" rel="next">%s</a>',
			/** This filter is documented in wp-includes/general-template.php */
			esc_url( apply_filters( 'paginate_links', $link ) ),
			$args['next_text']
		);
	endif;
 
	switch ( $args['type'] ) {
		case 'array':
			return $page_links;
 
		case 'list':
			$r .= "<ul class='page-numbers'>\n\t<li>";
			$r .= implode( "</li>\n\t<li>", $page_links );
			$r .= "</li>\n</ul>\n";
			break;
 
		default:
			$r = implode( "\n", $page_links );
			break;
	}
 
	return $r;
}

add_filter( 'paginate_links_output', 'iw26_paginate_links', 11, 2 );


function iw26_get_single_post_term_name( $taxonomy, $post = null ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return false;
	}
	$_terms = get_the_terms( $post, $taxonomy );
	if ( is_wp_error( $_terms ) ) {
		return false;
	}
	if ( ! empty( $_terms ) ) {
		$term = array_shift( $_terms );
		return $term->name;
	}
	return false;
}

		


/**
 * Whether a post's content already shows its featured image.
 *
 * Posts made from apps often get their first image as the featured image as well;
 * showing it above the content would show it twice.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return bool
 */
function iw26_content_has_thumbnail( $post = null ) {
	$post         = get_post( $post );
	$thumbnail_id = $post ? (int) get_post_thumbnail_id( $post ) : 0;
	if ( ! $thumbnail_id ) {
		return false;
	}
	if ( preg_match( '/\bwp-image-' . $thumbnail_id . '\b/', $post->post_content ) ) {
		return true;
	}
	$file = get_attached_file( $thumbnail_id );
	if ( ! $file ) {
		return false;
	}
	// Also matches the resized copies, such as photo-300x200.jpg for photo.jpg.
	$info = pathinfo( $file );
	return (bool) preg_match( '/' . preg_quote( $info['filename'], '/' ) . '(-\d+x\d+)?\.' . preg_quote( $info['extension'], '/' ) . '\b/', $post->post_content );
}
