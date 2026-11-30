<?php
/**
 * Functions which enhance the theme by hooking into WordPress
 *
 * @package IW26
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

	// Adds a class of group-blog to sites with more than one author, which show each
	// post's author. Unlike is_multi_author(), this respects the IndieWeb plugin's
	// single-author mode and doesn't count posts without an author.
	if ( 0 === iw26_get_representative_author_id() ) {
		$classes[] = 'group-blog';
	}
	// The layout widens the content when there's no sidebar.
	if ( ! iw26_has_sidebar() ) {
		$classes[] = 'no-sidebar';
	}
	// Lists of posts are an h-feed. On single posts and venues the root microformat is on
	// <main> instead (see iw26_get_main_class()), so the sidebar stays out of it.
	if ( ! is_singular() ) {
		$classes[] = 'hfeed';
		$classes[] = 'h-feed';
	}
	return $classes;
}
add_filter( 'body_class', 'iw26_body_classes' );

/**
 * Whether the current page shows the sidebar.
 *
 * Never without widgets, on photo archives, or on pages other than the front page. On single posts it
 * follows the "Sidebar on single posts" Customizer setting: shown, hidden on
 * articles (posts that show a title; with Post Kinds, kinds such as article and
 * event), or hidden.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function iw26_has_sidebar() {
	$has_sidebar = is_active_sidebar( 'sidebar-1' );
	if ( $has_sidebar && ( get_query_var( 'kind_photos' ) || is_tax( 'kind', 'photo' ) ) ) {
		// Photo grids use the full width.
		$has_sidebar = false;
	} elseif ( $has_sidebar && is_page() && ! is_front_page() ) {
		$has_sidebar = false;
	} elseif ( $has_sidebar && is_singular( 'post' ) ) {
		$setting     = get_theme_mod( 'iw26_single_sidebar', 'show' );
		$has_sidebar = ! ( 'hide' === $setting || ( 'articles' === $setting && iw26_post_has_title() ) );
	}
	/**
	 * Filters whether the current page shows the sidebar.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $has_sidebar Whether to show the sidebar.
	 */
	return (bool) apply_filters( 'iw26_has_sidebar', $has_sidebar );
}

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
 * Uses the privacy policy page's title as the text of the privacy policy link.
 *
 * @since 1.0.0
 *
 * @param string $link               The privacy policy link HTML.
 * @param string $privacy_policy_url The privacy policy page URL.
 * @return string
 */
function iw26_privacy_link( $link, $privacy_policy_url ) {
	$privacy_policy_url = get_privacy_policy_url();
	$policy_page_id     = (int) get_option( 'wp_page_for_privacy_policy' );
	$page_title         = ( $policy_page_id ) ? get_the_title( $policy_page_id ) : '';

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
			// Microformats 2, with the classic hentry on the same element.
			$classes[] = 'h-entry';
			$classes[] = 'hentry';
		}
	}
	return $classes;
}

add_filter( 'post_class', 'iw26_post_classes' );

/**
 * Marks avatars as u-photo, unless they are already a u-featured image.
 *
 * @since 1.0.0
 *
 * @param array $args Arguments passed to get_avatar_data(), after processing.
 * @return array
 */
function iw26_get_avatar_data( $args ) {
	$classes = isset( $args['class'] ) ? (array) $args['class'] : array();
	if ( ! in_array( 'u-featured', $classes, true ) ) {
		$classes[] = 'u-photo';
	}
	$args['class'] = $classes;
	return $args;
}

add_filter( 'get_avatar_data', 'iw26_get_avatar_data', 11 );

/**
 * Wraps the_content in e-content
 *
 * Runs at priority 1, before plugins add to the content, so their additions
 * (Post Kinds' response context, maps, syndication links) stay outside
 * e-content. The blank lines let wpautop, which runs later, give the first
 * paragraph its opening <p>.
 *
 * @since 1.0.0
 *
 * @param string $content The post content.
 * @return string
 */
function iw26_the_content( $content ) {
	if ( is_feed() ) {
		return $content;
	}
	// A venue's description is the note of its h-card; anything else is the post's content.
	$wrap = 'venue' === get_post_type() ? '<div class="entry-content p-note">' : '<div class="entry-content e-content">';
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


/**
 * Whether a 404 is for a single post or page, rather than an archive.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function iw26_is_404_singular() {
	// If any of these are present it is an attempt to get a single object not an archive.
	foreach ( array( 'name', 'page', 'p', 'pagename', 'attachment', 'attachment_id' ) as $var ) {
		if ( get_query_var( $var ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a 404 is for a date archive.
 *
 * @since 1.0.0
 *
 * @return bool
 */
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
 * Returns plain text summarising a post: its excerpt, or else its content, trimmed.
 *
 * Shortcodes, such as [gallery], and block comments are removed before tags are
 * stripped, so they only ever appear on the post itself, rendered. Returns an empty
 * string when nothing is left, as for a post that is only a gallery.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post|null $post  Optional. Post ID or object. Defaults to the current post.
 * @param int              $words Optional. Most words. Default 12.
 * @return string Plain text.
 */
function iw26_get_summary_text( $post = null, $words = 12 ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
	$text = strip_shortcodes( $text );
	if ( function_exists( 'excerpt_remove_blocks' ) ) {
		$text = excerpt_remove_blocks( $text );
	}
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	return '' === $text ? '' : wp_trim_words( $text, $words );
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

/**
 * Returns the path of one of the theme's SVG icons.
 *
 * @since 1.0.0
 *
 * @param string $name Icon name, the file name in svg/ without .svg.
 * @return string|null Path, or null if there is no such icon.
 */
function iw26_get_icon_filename( $name ) {
	$svg = sprintf( '%1$ssvg/%2$s.svg', plugin_dir_path( __DIR__ ), $name );
	if ( file_exists( $svg ) ) {
		return $svg;
	}
	return null;
}

/**
 * Returns the SVG markup of one of the theme's icons.
 *
 * @since 1.0.0
 *
 * @param string $icon Icon name. Anything other than a string is returned unchanged.
 * @return string|null|mixed The SVG, or null if there is no such icon.
 */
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

/**
 * Returns one of the theme's SVG icons, wrapped in a span with the classes icon and icon-<name>.
 *
 * @since 1.0.0
 *
 * @param string $name Icon name.
 * @return string HTML, or an empty string if there is no such icon.
 */
function iw26_get_icon( $name ) {
	$svg = iw26_get_icon_svg( $name );
	if ( ! $svg ) {
		return '';
	}
	return sprintf( '<span class="icon icon-%1$s">%2$s</span>', $name, $svg );
}

/**
 * Displays one of the theme's SVG icons.
 *
 * @since 1.0.0
 *
 * @see iw26_get_icon()
 *
 * @param string $name Icon name.
 * @return void
 */
function iw26_the_icon( $name ) {
	echo iw26_get_icon( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The theme's own SVG file.
}

/**
 * Add dropdown icon if menu item has children.
 *
 * @param  string $title The menu item's title.
 * @param  object $item  The current menu item.
 * @param  array  $args  An array of wp_nav_menu() arguments.
 * @return string $title The menu item's title with dropdown icon.
 */
function iw26_dropdown_icon_to_menu_link( $title, $item, $args ) {
	if ( 'primary' === $args->theme_location ) {
		foreach ( $item->classes as $value ) {
			if ( 'menu-item-has-children' === $value || 'page_item_has_children' === $value ) {
				$title = $title . iw26_get_icon( 'expand' );
			}
		}
	}

	return $title;
}
add_filter( 'nav_menu_item_title', 'iw26_dropdown_icon_to_menu_link', 10, 3 );

/**
 * Adds an icon before the titles of Tempus Fugit's This Week and On This Day widgets.
 *
 * @since 1.0.0
 *
 * @param string     $title    Widget title.
 * @param array|null $instance Widget settings.
 * @param string     $id_base  Widget's base ID.
 * @return string
 */
function iw26_widget_title( $title, $instance = null, $id_base = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
	if ( 'tempus_thisweek_widget' === $id_base ) {
		$title = iw26_get_icon( 'week' ) . $title;
	}
	if ( 'tempus_onthisday_widget' === $id_base ) {
		$title = iw26_get_icon( 'day' ) . $title;
	}
	return $title;
}
add_filter( 'widget_title', 'iw26_widget_title', 10, 3 );

/**
 * Shows the comment reply link as an icon, with the text for screen readers.
 *
 * @since 1.0.0
 *
 * @param array $args Comment reply link arguments.
 * @return array
 */
function iw26_comment_reply_link_args( $args ) {
	$args['reply_text'] = iw26_get_icon( 'reply' ) . '<span class="screen-reader-text">' . $args['reply_text'] . '</span>';
	return $args;
}

add_filter( 'comment_reply_link_args', 'iw26_comment_reply_link_args' );

/**
 * Gives untitled adjacent posts link text: their excerpt, trimmed content or date.
 *
 * With Post Kinds, the kind's own title for the post is used.
 *
 * @since 1.0.0
 *
 * @param string       $output   The adjacent post link HTML.
 * @param string       $format   Link anchor format.
 * @param string       $link     Link permalink format.
 * @param WP_Post|null $post     The adjacent post.
 * @param string       $adjacent 'previous' or 'next'.
 * @return string
 */
function iw26_adjacent_post_link( $output, $format, $link, $post, $adjacent ) {
	if ( ! $post ) {
		return $output;
	}
	$previous = ( 'previous' === $adjacent );

	if ( empty( $post->post_title ) ) {
		// The navigation's CSS clamps it to two lines, so it breaks between words.
		$title = iw26_get_summary_text( $post, 20 );
		if ( '' === $title ) {
			$title = get_the_date( 'Y ' . get_option( 'time_format' ), $post );
		}

		if ( function_exists( 'kind_get_the_title' ) ) {
			// Post Kinds cuts notes and articles at 40 characters, mid-word; use the summary instead.
			add_filter( 'kind_get_the_title_content', 'iw26_kind_title_summary', 10, 2 );
			$title = kind_get_the_title( $post, array( 'photo_size' => 'thumbnail' ) );
			remove_filter( 'kind_get_the_title_content', 'iw26_kind_title_summary', 10 );
		}

		/** This filter is documented in wp-includes/post-template.php */
		$title = apply_filters( 'the_title', $title, $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter.

		$date = mysql2date( get_option( 'date_format' ), $post->post_date );
		$rel  = $previous ? 'prev' : 'next';

		$string = '<a href="' . esc_url( get_permalink( $post ) ) . '" rel="' . $rel . '">';

		$inlink = str_replace( '%title', $title, $link );
		$inlink = str_replace( '%date', $date, $inlink );
		$inlink = $string . $inlink . '</a>';

		$output = str_replace( '%link', $inlink, $format );
	}

	return $output;
}

/**
 * Gives Post Kinds' generated title for an untitled note or article the post's summary.
 *
 * Post Kinds cuts the text at 40 characters, mid-word, and keeps shortcodes. Other kinds
 * keep Post Kinds' text, such as the name of the page replied to. Used while building
 * the adjacent post links, whose CSS clamps the title to two lines.
 *
 * @since 1.0.0
 *
 * @param string  $content Escaped title text from Post Kinds.
 * @param WP_Post $post    The post.
 * @return string Escaped title text.
 */
function iw26_kind_title_summary( $content, $post ) {
	$kind = function_exists( 'get_post_kind_slug' ) ? get_post_kind_slug( $post ) : '';
	if ( ! in_array( $kind, array( 'note', 'article' ), true ) ) {
		return $content;
	}
	$summary = iw26_get_summary_text( $post, 20 );
	return '' === $summary ? $content : esc_html( $summary );
}

add_filter( 'next_post_link', 'iw26_adjacent_post_link', 11, 5 );
add_filter( 'previous_post_link', 'iw26_adjacent_post_link', 11, 5 );

/**
 * Adds rel="prev" to the previous posts page link.
 *
 * @since 1.0.0
 *
 * @param string $attr Link attributes.
 * @return string
 */
function iw26_previous_posts_link_attributes( $attr ) {
	$attr   = explode( ' ', $attr );
	$attr[] = 'rel="prev"';
	return trim( implode( ' ', $attr ) );
}

add_filter( 'previous_posts_link_attributes', 'iw26_previous_posts_link_attributes', 9 );


/**
 * Adds rel="next" to the next posts page link.
 *
 * @since 1.0.0
 *
 * @param string $attr Link attributes.
 * @return string
 */
function iw26_next_posts_link_attributes( $attr ) {
	$attr   = explode( ' ', $attr );
	$attr[] = 'rel="next"';
	return trim( implode( ' ', $attr ) );
}

add_filter( 'next_posts_link_attributes', 'iw26_next_posts_link_attributes', 9 );

/**
 * Adds rel="prev" and rel="next" to the previous and next links of paginate_links().
 *
 * @since 1.0.0
 *
 * @param string $output Pagination HTML.
 * @return string
 */
function iw26_paginate_links( $output ) {
	return str_replace(
		array( '<a class="prev page-numbers"', '<a class="next page-numbers"' ),
		array( '<a rel="prev" class="prev page-numbers"', '<a rel="next" class="next page-numbers"' ),
		$output
	);
}
add_filter( 'paginate_links_output', 'iw26_paginate_links' );


/**
 * Returns the name of a post's first term in a taxonomy.
 *
 * @since 1.0.0
 *
 * @param string           $taxonomy Taxonomy name.
 * @param int|WP_Post|null $post     Optional. Post ID or object. Defaults to the current post.
 * @return string|false Term name, or false if there is none.
 */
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

/**
 * Adds the large image's URL, srcset and size to gallery links, for the gallery viewer.
 *
 * Galleries build their links with wp_get_attachment_link(), whether they link to the
 * file or to the attachment page. Only links inside a gallery get the data (see
 * iw26_in_gallery()). Without the viewer the links work as before.
 *
 * @since 1.0.0
 *
 * @param string $html    The attachment link HTML.
 * @param int    $post_id Attachment ID.
 * @return string
 */
function iw26_gallery_link_data( $html, $post_id ) {
	if ( ! iw26_in_gallery() || ! wp_attachment_is_image( $post_id ) || 0 !== strpos( ltrim( $html ), '<a ' ) ) {
		return $html;
	}
	$large = wp_get_attachment_image_src( $post_id, 'large' );
	if ( ! $large ) {
		return $html;
	}
	$data = sprintf(
		'<a data-iw26-full="%1$s" data-iw26-srcset="%2$s" data-iw26-width="%3$d" data-iw26-height="%4$d" ',
		esc_url( $large[0] ),
		esc_attr( (string) wp_get_attachment_image_srcset( $post_id, 'large' ) ),
		(int) $large[1],
		(int) $large[2]
	);
	foreach ( iw26_get_photo_details( $post_id ) as $key => $value ) {
		$data .= sprintf( 'data-iw26-%1$s="%2$s" ', $key, 'post' === $key ? esc_url( $value ) : esc_attr( $value ) );
	}
	return preg_replace( '/^(\s*)<a /', '$1' . $data, $html, 1 );
}

/**
 * Returns the details the gallery viewer shows about a photo, as plain text.
 *
 * @since 1.0.0
 *
 * @param int $attachment_id Attachment ID.
 * @return string[] Any of 'taken' (ISO 8601) and 'taken-text', 'location', 'credit',
 *                  'copyright', and 'post' and 'post-title' for the post it belongs to,
 *                  unless that is the post being shown. Empty details are left out.
 */
function iw26_get_photo_details( $attachment_id ) {
	$details = array();

	$taken = iw26_attachment_datetime( $attachment_id );
	if ( $taken instanceof DateTimeInterface ) {
		$details['taken']      = $taken->format( DATE_W3C );
		$details['taken-text'] = wp_date( get_option( 'date_format' ), $taken->getTimestamp(), $taken->getTimezone() );
	}

	// Simple Location applies the photo's visibility, inherited from its post.
	if ( function_exists( 'get_post_location' ) ) {
		$location            = get_post_location(
			$attachment_id,
			array(
				'weather'  => false,
				'altitude' => false,
				'icon'     => false,
				'link'     => false,
				'markup'   => false,
			)
		);
		$details['location'] = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $location ) ) );
	}

	$meta                 = wp_get_attachment_metadata( $attachment_id );
	$details['credit']    = trim( (string) ( $meta['image_meta']['credit'] ?? '' ) );
	$details['copyright'] = trim( (string) ( $meta['image_meta']['copyright'] ?? '' ) );

	$parent = get_post( wp_get_post_parent_id( $attachment_id ) );
	if ( $parent && 'publish' === $parent->post_status && '' === $parent->post_password && get_the_ID() !== $parent->ID ) {
		$details['post']       = get_permalink( $parent );
		$details['post-title'] = iw26_post_has_title( $parent ) ? get_the_title( $parent ) : iw26_get_summary_text( $parent, 8 );
	}

	return array_filter( $details, 'strlen' );
}
add_filter( 'wp_get_attachment_link', 'iw26_gallery_link_data', 10, 2 );

/**
 * Loads the gallery viewer on pages that show a gallery.
 *
 * Hooked to post_gallery, which runs as each gallery shortcode renders; the output is
 * left to core.
 *
 * @since 1.0.0
 *
 * @param string $output Gallery output; empty unless something replaces the gallery.
 * @return string
 */
function iw26_gallery_enqueue( $output ) {
	wp_enqueue_script( 'iw26-gallery' );
	iw26_in_gallery( true );
	return $output;
}
add_filter( 'post_gallery', 'iw26_gallery_enqueue' );

/**
 * Whether a gallery shortcode is rendering, so attachment links belong to it.
 *
 * Set from post_gallery as each gallery starts, cleared once its shortcode has rendered.
 *
 * @since 1.0.0
 *
 * @param bool|null $set True or false to set the state; null to only read it.
 * @return bool
 */
function iw26_in_gallery( $set = null ) {
	static $in_gallery = false;
	if ( null !== $set ) {
		$in_gallery = (bool) $set;
	}
	return $in_gallery;
}

/**
 * Marks the end of a gallery shortcode, so later attachment links get no viewer data.
 *
 * @since 1.0.0
 *
 * @param string $output Shortcode output.
 * @param string $tag    Shortcode name.
 * @return string
 */
function iw26_gallery_end( $output, $tag ) {
	if ( 'gallery' === $tag ) {
		iw26_in_gallery( false );
	}
	return $output;
}
add_filter( 'do_shortcode_tag', 'iw26_gallery_end', 10, 2 );
