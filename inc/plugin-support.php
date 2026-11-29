<?php
/**
 * Integration with the supported plugins: IndieWeb, Webmention, Simple Location,
 * Syndication Links, Post Kinds and Tempus Fugit. Each plugin is optional.
 *
 * @package IW26
 */

defined( 'ABSPATH' ) || exit;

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

/**
 * Returns the location of a post, as Simple Location marks it up.
 *
 * On a venue the location is the venue's own address, so it is marked as the
 * h-card's p-adr rather than p-location.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return string Location HTML, escaped by the plugin, or an empty string.
 */
function iw26_get_post_location( $post = null ) {
	if ( ! function_exists( 'get_post_location' ) ) {
		return '';
	}
	$post     = get_post( $post );
	$location = $post ? (string) get_post_location( $post ) : '';
	if ( $location && 'venue' === get_post_type( $post ) ) {
		$location = preg_replace( '/(<[a-z]+ class="[^"]*)\bp-location\b/', '$1p-adr', $location, 1 );
	}
	return $location;
}

/**
 * Returns a venue's links (its website, then its pages elsewhere), each a u-url of the venue.
 *
 * @param int|null $venue_id Optional. Venue ID. Defaults to the current post.
 * @return string HTML list, or an empty string.
 */
function iw26_get_venue_links( $venue_id = null ) {
	$venue_id = $venue_id ? (int) $venue_id : get_the_ID();
	if ( ! $venue_id || 'venue' !== get_post_type( $venue_id ) || ! is_callable( array( 'Post_Venue', 'venue_links_html' ) ) ) {
		return '';
	}
	return (string) Post_Venue::venue_links_html( $venue_id );
}

/**
 * Returns links to a venue's venue types.
 *
 * @param int|null $venue_id Optional. Venue ID. Defaults to the current post.
 * @return string HTML, or an empty string.
 */
function iw26_get_venue_types( $venue_id = null ) {
	$venue_id = $venue_id ? (int) $venue_id : get_the_ID();
	if ( ! is_callable( array( 'Post_Venue', 'get_venue_type' ) ) ) {
		return '';
	}
	$types = Post_Venue::get_venue_type( $venue_id );
	if ( ! is_array( $types ) ) {
		return '';
	}
	$links = array();
	foreach ( $types as $type ) {
		$term = get_term( $type, 'venue_type' );
		if ( $term instanceof WP_Term ) {
			$links[] = sprintf( '<a class="p-category" href="%1$s">%2$s</a>', esc_url( get_term_link( $term ) ), esc_html( $term->name ) );
		}
	}
	return implode( ', ', $links );
}

/**
 * Returns the URL of the map view of the current archive (Simple Location's map endpoint).
 *
 * @return string URL, or an empty string when there is no map view.
 */
function iw26_get_archive_map_url() {
	if ( ! class_exists( 'Simple_Location_Plugin' ) || ! is_archive() ) {
		return '';
	}
	$self = iw26_get_archive_url();
	if ( ! get_option( 'permalink_structure' ) ) {
		return add_query_arg( 'map', 1, $self );
	}
	if ( is_tax( 'location' ) ) {
		// Location archives have their own rule: /map/location/<term>/.
		$home = trailingslashit( home_url() );
		return str_replace( $home, $home . 'map/', trailingslashit( $self ) );
	}
	return trailingslashit( $self ) . 'map/';
}

/**
 * Returns a post's syndication links (Syndication Links), marked up as u-syndication.
 *
 * The plugin's display settings still apply: links the site hides stay hidden, as
 * invisible data elements that parsers still read.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @param array            $args Optional. Display arguments for get_post_syndication_links().
 *                               Defaults to icons only, without the text before the links.
 * @return string HTML, or an empty string.
 */
function iw26_get_syndication_links( $post = null, $args = array() ) {
	if ( ! function_exists( 'get_post_syndication_links' ) ) {
		return '';
	}
	$args = wp_parse_args(
		$args,
		array(
			'text'             => false,
			'icons'            => true,
			'show_text_before' => false,
		)
	);
	return (string) get_post_syndication_links( $post, $args );
}

/**
 * Displays a post's syndication links.
 *
 * @see iw26_get_syndication_links()
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @param array            $args Optional. Display arguments.
 * @return void
 */
function iw26_syndication_links( $post = null, $args = array() ) {
	echo iw26_get_syndication_links( $post, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Syndication Links.
}

/**
 * Returns a post's kind slug (Post Kinds), such as 'note'.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return string Kind slug, or an empty string without Post Kinds or a kind.
 */
function iw26_get_post_kind_slug( $post = null ) {
	if ( ! function_exists( 'get_post_kind_slug' ) ) {
		return '';
	}
	return (string) get_post_kind_slug( $post );
}

/**
 * Returns the name of the content template part for a post.
 *
 * The kind slug with Post Kinds (template-parts/content-note.php), otherwise the
 * post format. Slugs, unlike kind names, don't change with the site's language.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return string Template name, or an empty string for the default template.
 */
function iw26_get_content_template_name( $post = null ) {
	if ( function_exists( 'get_post_kind_slug' ) ) {
		return iw26_get_post_kind_slug( $post );
	}
	return (string) get_post_format( $post );
}

/**
 * Whether a post shows its title, marked up as the h-entry's p-name.
 *
 * With Post Kinds, only kinds that have a name property have titles: articles,
 * recipes, issues and events, but not notes, likes or replies. Without it, every
 * post with a title shows it.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return bool
 */
function iw26_post_has_title( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || '' === trim( $post->post_title ) ) {
		return false;
	}
	$kind = iw26_get_post_kind_slug( $post );
	if ( ! $kind || ! is_callable( array( 'Kind_Taxonomy', 'get_post_kind_info' ) ) ) {
		return true;
	}
	$info = Kind_Taxonomy::get_post_kind_info( $kind );
	return $info && ! empty( $info->title );
}

/**
 * Returns a link to a post's kind archive, with the kind's icon and name.
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return string HTML, or an empty string without Post Kinds or a kind.
 */
function iw26_get_post_kind_label( $post = null ) {
	$kind = iw26_get_post_kind_slug( $post );
	if ( ! $kind ) {
		return '';
	}
	$link = get_post_kind_link( $kind );
	return sprintf(
		'<span class="entry-kind"><span class="screen-reader-text">%1$s </span><a href="%2$s">%3$s %4$s</a></span>',
		esc_html_x( 'Kind', 'Used before post kind.', 'iw26' ),
		esc_url( $link ? $link : '' ),
		Kind_Taxonomy::get_icon( $kind ), // Icon SVG from the plugin.
		esc_html( get_post_kind_string( $kind ) )
	);
}

/**
 * Whether the current page is a week archive.
 *
 * Tempus Fugit's This Week archives (/thisweek/WW/, every year) and week-of-year
 * archives replace core's `w` query var with their own, so its checks are used
 * when it is active; otherwise core's `w`.
 *
 * @return bool
 */
function iw26_is_week_archive() {
	if ( ! is_date() ) {
		return false;
	}
	if ( is_callable( array( 'Tempus_This_Week', 'is_thisweek' ) ) && Tempus_This_Week::is_thisweek() ) {
		return true;
	}
	if ( is_callable( array( 'Tempus_Week_Of_Year', 'is_week' ) ) && Tempus_Week_Of_Year::is_week() ) {
		return true;
	}
	// Core sets w to 0 on other date archives; weeks start at 1.
	return (int) get_query_var( 'w' ) > 0;
}

/**
 * Returns the IDs of a post's photos (Post Kinds).
 *
 * @since 1.0.0
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return int[] Attachment IDs.
 */
function iw26_get_post_photos( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || ! class_exists( 'Kind_Post' ) ) {
		return array();
	}
	return array_map( 'intval', (array) ( new Kind_Post( $post->ID ) )->get_photo( false ) );
}

/**
 * Returns the alternative text for a photo: its alt text, else its caption, else its title.
 *
 * @since 1.0.0
 *
 * @param int $attachment_id Attachment ID.
 * @return string Plain text.
 */
function iw26_get_photo_alt( $attachment_id ) {
	$alt = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
	if ( '' === $alt ) {
		$alt = trim( wp_strip_all_tags( (string) wp_get_attachment_caption( $attachment_id ) ) );
	}
	if ( '' === $alt ) {
		$alt = trim( wp_strip_all_tags( get_the_title( $attachment_id ) ) );
	}
	return $alt;
}

/**
 * Returns a photo's aspect ratio (width / height), for laying out the photo grid.
 *
 * Kept between 0.5 and 2.5, so a panorama or a very tall photo doesn't take over a row.
 *
 * @since 1.0.0
 *
 * @param int $attachment_id Attachment ID.
 * @return float
 */
function iw26_get_photo_ratio( $attachment_id ) {
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return 1.0;
	}
	return round( max( 0.5, min( 2.5, $meta['width'] / $meta['height'] ) ), 4 );
}

/**
 * Returns the opening tag of a photo grid list item, with the photo's aspect ratio for the layout.
 *
 * @since 1.0.0
 *
 * @param int    $attachment_id Attachment ID of the photo.
 * @param string $mf2_class     The item's root class, 'h-entry' or 'h-item'.
 * @return string HTML.
 */
function iw26_get_photo_grid_item_tag( $attachment_id, $mf2_class ) {
	return sprintf( '<li class="%1$s" style="--ratio: %2$s">', esc_attr( $mf2_class ), esc_attr( (string) iw26_get_photo_ratio( $attachment_id ) ) );
}

/**
 * Returns the caption shown on a photo grid tile: the post's title or a short summary,
 * its date and, with Simple Location, its location.
 *
 * The date is dt-published and the location p-location, of the post's h-entry
 * ('entry') or the photo's h-item ('item'). In an h-entry, a post without a title
 * shows its summary as p-summary rather than a name, so parsers don't imply a name
 * from the caption; in an h-item, the title or summary is the photo's p-name.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post $post Post ID or object.
 * @param string      $mf2  'entry' or 'item'.
 * @return string HTML.
 */
function iw26_get_photo_caption( $post, $mf2 ) {
	$post  = get_post( $post );
	$entry = ( 'entry' === $mf2 );
	if ( iw26_post_has_title( $post ) ) {
		$text = sprintf( '<strong class="photogrid-title p-name">%s</strong>', esc_html( get_the_title( $post ) ) );
	} else {
		$summary = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 12 );
		$text    = $summary ? sprintf( '<span class="photogrid-summary %1$s">%2$s</span>', $entry ? 'p-summary' : 'p-name', esc_html( $summary ) ) : '';
	}
	$date     = sprintf(
		'<time class="photogrid-date dt-published" datetime="%1$s">%2$s</time>',
		esc_attr( get_the_date( DATE_W3C, $post ) ),
		esc_html( get_the_date( '', $post ) )
	);
	$location = '';
	if ( function_exists( 'get_post_location' ) ) {
		$location = (string) get_post_location(
			$post,
			array(
				'weather'      => false,
				'altitude'     => false,
				'icon'         => false,
				'link'         => false,
				'wrapper-type' => 'span',
			)
		);
	}
	return $text . $date . $location;
}

/**
 * Returns one photo grid tile: a figure with the photo, linked to its post, and a caption.
 *
 * The photo is the u-photo and the link the u-url, of the post's h-entry ('entry') or
 * of the photo's own h-item ('item').
 *
 * @since 1.0.0
 *
 * @param int     $attachment_id Attachment ID of the photo.
 * @param WP_Post $post          The post the photo belongs to.
 * @param string  $mf2           'entry' or 'item'.
 * @return string HTML.
 */
function iw26_get_photo_tile( $attachment_id, $post, $mf2 ) {
	$image = wp_get_attachment_image(
		$attachment_id,
		'medium_large',
		false,
		array(
			// kind-photo-thumbnail stops Post Kinds adding its own u-photo to the image.
			'class'   => 'u-photo kind-photo-thumbnail',
			'alt'     => iw26_get_photo_alt( $attachment_id ),
			'loading' => 'lazy',
			// Rows hold about four photos, or two on small screens.
			'sizes'   => '(max-width: 709px) 50vw, (max-width: 1362px) 33vw, 450px',
		)
	);
	if ( ! $image ) {
		return '';
	}
	return sprintf(
		'<figure class="photogrid-item"><a class="photogrid-link u-url" href="%1$s">%2$s</a><figcaption>%3$s</figcaption></figure>',
		esc_url( get_permalink( $post ) ),
		$image,
		iw26_get_photo_caption( $post, $mf2 )
	);
}

/**
 * Displays the posts in the current query as a grid of photos (Post Kinds' photo archives).
 *
 * With 'post' (the photo kind archive), each post is an h-entry showing its photo, as
 * photo posts have one, and the photo is its u-photo: the post's primary content.
 * With 'all' (the archive of every photo on the site), the page is a photo feed: each
 * photo is an h-item with its u-photo, linking to the post it came from, rather than
 * an h-entry, as the photos aren't necessarily their posts' primary content.
 *
 * @since 1.0.0
 *
 * @param string $mode Optional. 'post' (default) or 'all'.
 * @return void
 */
function iw26_the_photo_grid( $mode = 'post' ) {
	echo '<ul class="photogrid">';
	while ( have_posts() ) {
		the_post();
		$post   = get_post();
		$photos = iw26_get_post_photos( $post );
		if ( ! $photos ) {
			continue;
		}
		if ( 'all' !== $mode ) {
			$photos = array_slice( $photos, 0, 1 );
		}
		if ( 'all' === $mode ) {
			foreach ( $photos as $photo ) {
				echo iw26_get_photo_grid_item_tag( $photo, 'h-item' ) . iw26_get_photo_tile( $photo, $post, 'item' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helpers.
			}
			continue;
		}
		echo iw26_get_photo_grid_item_tag( $photos[0], 'h-entry' ) . iw26_get_photo_tile( $photos[0], $post, 'entry' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helpers.
	}
	echo '</ul>';
}

/**
 * Titles Post Kinds' archive of every photo "Photos", or "Photos: <date>" for a year or month.
 *
 * @since 1.0.0
 *
 * @param string $title Archive title.
 * @return string
 */
function iw26_photos_archive_title( $title ) {
	if ( ! get_query_var( 'kind_photos' ) ) {
		return $title;
	}
	$year  = (int) get_query_var( 'year' );
	$month = (int) get_query_var( 'monthnum' );
	if ( $year && $month ) {
		/* translators: %s: Month and year, such as November 2026. */
		return sprintf( __( 'Photos: %s', 'iw26' ), date_i18n( _x( 'F Y', 'monthly archives date format', 'iw26' ), gmmktime( 0, 0, 0, $month, 1, $year ) ) );
	}
	if ( $year ) {
		/* translators: %s: Year. */
		return sprintf( __( 'Photos: %s', 'iw26' ), $year );
	}
	return __( 'Photos', 'iw26' );
}
add_filter( 'get_the_archive_title', 'iw26_photos_archive_title' );
