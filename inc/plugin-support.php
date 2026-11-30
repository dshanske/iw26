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
 * Returns the ID of a post's author, or of the site's single author for posts without one.
 *
 * Some Micropub clients create posts with post_author 0. On a single-author site these
 * are the representative author's (see iw26_get_representative_author_id()); on a site
 * with several authors there is no telling whose they are.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post|null $post Optional. Post or post ID. Default is the current post.
 * @return int User ID, or 0 when the author is unknown.
 */
function iw26_get_post_author_id( $post = null ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 0;
	}
	$author_id = (int) $post->post_author;
	if ( $author_id && get_userdata( $author_id ) ) {
		return $author_id;
	}
	$fallback = iw26_get_representative_author_id();
	return ( $fallback && get_userdata( $fallback ) ) ? $fallback : 0;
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
 * Whether any post listed on the current page has a public location with coordinates.
 *
 * Simple Location's map view plots the same posts. Uses the posts and meta already loaded.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function iw26_archive_has_public_location() {
	global $wp_query;
	if ( ! function_exists( 'get_post_geodata' ) || ! $wp_query instanceof WP_Query ) {
		return false;
	}
	foreach ( (array) $wp_query->posts as $post ) {
		$id = $post instanceof WP_Post ? $post->ID : (int) $post;
		if ( 'public' === get_post_geodata( $id, 'visibility' )
			&& is_numeric( get_post_geodata( $id, 'latitude' ) )
			&& is_numeric( get_post_geodata( $id, 'longitude' ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Returns the link to the current archive's map view, when there is a map to show.
 *
 * Needs a map provider in Simple Location (without one its map endpoint shows the plain
 * archive) and a post on the page with a public location.
 *
 * @since 1.0.0
 *
 * @return string Link HTML, or an empty string.
 */
function iw26_get_archive_map_link() {
	if ( ! class_exists( 'Loc_Config' ) || ! Loc_Config::map_provider() || ! iw26_archive_has_public_location() ) {
		return '';
	}
	$url = iw26_get_archive_map_url();
	if ( ! $url ) {
		return '';
	}
	return sprintf(
		'<a class="archive-map-link" href="%1$s">%2$s<span>%3$s</span></a>',
		esc_url( $url ),
		iw26_get_icon( 'location' ),
		esc_html__( 'View map', 'iw26' )
	);
}

/**
 * Displays the link to the current archive's map view, when there is a map to show.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_the_archive_map_link() {
	echo iw26_get_archive_map_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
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
 * Returns the date navigation for a date archive: previous, up and next (Tempus Fugit).
 *
 * Day, month, year, week and day-of-year archives link to the nearest earlier and later
 * archive of the same type with posts, and up to the one containing them (a day to its
 * month, a month to its year). The up link needs Tempus Fugit 1.4; older versions
 * leave it out.
 *
 * @since 1.0.0
 *
 * @return string Navigation HTML, or an empty string.
 */
function iw26_get_date_navigation() {
	if ( ! is_date() || ! function_exists( 'tempus_get_the_date_navigation' ) ) {
		return '';
	}
	return (string) tempus_get_the_date_navigation(
		array(
			'up'        => true,
			'prev_text' => '<span class="meta-nav" aria-hidden="true">&larr;</span>&nbsp;%title',
			'up_text'   => '<span class="meta-nav" aria-hidden="true">&uarr;</span>&nbsp;%title',
			'next_text' => '%title&nbsp;<span class="meta-nav" aria-hidden="true">&rarr;</span>',
		)
	);
}

/**
 * Displays the date navigation for a date archive.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_the_date_navigation() {
	echo iw26_get_date_navigation(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Tempus Fugit.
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
		$summary = iw26_get_summary_text( $post, 12 );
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
	$items = array();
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
		foreach ( $photos as $photo ) {
			$items[] = array(
				'photo' => $photo,
				'post'  => $post,
				'mf2'   => 'all' === $mode ? 'item' : 'entry',
			);
		}
	}
	echo iw26_get_photo_grid( $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_get_photo_grid().
}

/**
 * Returns a grid of photos (see iw26_the_photo_grid()).
 *
 * @since 1.0.0
 *
 * @param array[] $items Photos, each with 'photo' (attachment ID), 'post' (the post it
 *                       links to) and 'mf2' ('entry' when it is the post's h-entry,
 *                       'item' for a photo's own h-item).
 * @return string HTML, or an empty string without photos.
 */
function iw26_get_photo_grid( $items ) {
	$html = '';
	foreach ( $items as $item ) {
		$tile = iw26_get_photo_tile( $item['photo'], $item['post'], $item['mf2'] );
		if ( $tile ) {
			$html .= iw26_get_photo_grid_item_tag( $item['photo'], 'h-' . $item['mf2'] ) . $tile . '</li>';
		}
	}
	return $html ? '<ul class="photogrid">' . $html . '</ul>' : '';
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

/**
 * Whether the current visitor may see a venue in a list, such as a breadcrumb or
 * "places here": as Simple Location's venue card decides, it isn't excluded from
 * venue lists and the visitor has access to it.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post $venue Venue.
 * @return bool
 */
function iw26_venue_is_listed( $venue ) {
	$venue = get_post( $venue );
	if ( ! $venue || 'venue' !== $venue->post_type || ! is_callable( array( 'Post_Venue', 'place_access' ) ) ) {
		return false;
	}
	return ! Post_Venue::is_excluded( $venue ) && false !== Post_Venue::place_access( $venue );
}

/**
 * Returns the venues a venue is inside that the visitor may see, outermost first.
 *
 * Local until Simple Location offers access-checked ancestors (dshanske/simple-location#898).
 *
 * @since 1.0.0
 *
 * @param int $venue_id Venue ID.
 * @return WP_Post[]
 */
function iw26_get_venue_parents( $venue_id ) {
	if ( ! is_callable( array( 'Post_Venue', 'get_venue_ancestors' ) ) ) {
		return array();
	}
	$parents = array();
	foreach ( array_reverse( (array) Post_Venue::get_venue_ancestors( $venue_id ) ) as $ancestor ) {
		if ( iw26_venue_is_listed( $ancestor ) ) {
			$parents[] = get_post( $ancestor );
		}
	}
	return $parents;
}

/**
 * Returns the venues inside a venue that the visitor may see, by name.
 *
 * Local until Simple Location offers access-checked children (dshanske/simple-location#898).
 *
 * @since 1.0.0
 *
 * @param int $venue_id Venue ID.
 * @return WP_Post[]
 */
function iw26_get_venue_children( $venue_id ) {
	if ( ! is_callable( array( 'Post_Venue', 'get_venue_children' ) ) ) {
		return array();
	}
	$children = array();
	foreach ( (array) Post_Venue::get_venue_children( $venue_id ) as $child ) {
		if ( iw26_venue_is_listed( $child ) ) {
			$children[] = get_post( $child );
		}
	}
	usort(
		$children,
		static function ( $a, $b ) {
			return strcasecmp( $a->post_title, $b->post_title );
		}
	);
	return $children;
}

/**
 * Whether a venue has closed, as Simple Location records it.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post $venue Venue.
 * @return bool
 */
function iw26_venue_is_closed( $venue ) {
	return is_callable( array( 'Sloc_Venue_Status', 'is_closed_at' ) ) && Sloc_Venue_Status::is_closed_at( $venue );
}

/**
 * Returns how often a venue was visited, as far as the visitor may see, and when last.
 *
 * @since 1.0.0
 *
 * @param int $venue_id Venue ID.
 * @return array{visits: int, last-visit: ?string} The number of visits, and the last one in ISO 8601 (UTC).
 */
function iw26_get_venue_visits( $venue_id ) {
	$empty = array(
		'visits'     => 0,
		'last-visit' => null,
	);
	if ( ! is_callable( array( 'Post_Venue', 'venue_visits' ) ) ) {
		return $empty;
	}
	$visits = Post_Venue::venue_visits( array( $venue_id ) );
	return isset( $visits[ $venue_id ] ) ? $visits[ $venue_id ] + $empty : $empty;
}

/**
 * Returns the posts at a venue that anyone may see, newest first.
 *
 * A post counts when it is published without a password and its location isn't
 * private: the rule Simple Location's venue_photos() and venue_visits() apply.
 * Local until Simple Location offers it (dshanske/simple-location#898).
 *
 * @since 1.0.0
 *
 * @param int $venue_id Venue ID.
 * @param int $limit    Optional. Most posts. Default 20.
 * @return int[] Post IDs.
 */
function iw26_get_venue_visit_posts( $venue_id, $limit = 20 ) {
	if ( ! is_callable( array( 'Geo_Data', 'get_default_visibility' ) ) ) {
		return array();
	}
	$location = array(
		'relation' => 'OR',
		array(
			'key'     => 'geo_public',
			'value'   => array( '1', '2' ),
			'compare' => 'IN',
		),
	);
	if ( 'private' !== Geo_Data::get_default_visibility() ) {
		// A post without a visibility of its own has the site default.
		$location[] = array(
			'key'     => 'geo_public',
			'compare' => 'NOT EXISTS',
		);
	}
	return get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => 'publish',
			'has_password'     => false,
			'fields'           => 'ids',
			'numberposts'      => $limit,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Posts at a venue are found by their venue ID, as in Simple Location.
			'meta_query'       => array(
				array(
					'key'   => 'venue_id',
					'value' => (int) $venue_id,
				),
				$location,
			),
		)
	);
}

/**
 * Returns the photos taken at a venue that anyone may see, without its featured image.
 *
 * Uses Simple Location's venue_photos(), which returns URLs, and maps them back to
 * attachments, until it can return IDs (dshanske/simple-location#898).
 *
 * @since 1.0.0
 *
 * @param int $venue_id Venue ID.
 * @param int $limit    Optional. Most photos. Default 12.
 * @return int[] Attachment IDs.
 */
function iw26_get_venue_photos( $venue_id, $limit = 12 ) {
	$venue = get_post( $venue_id );
	if ( ! $venue || ! is_callable( array( 'Post_Venue', 'venue_photos' ) ) || 'full' !== Post_Venue::place_access( $venue ) ) {
		return array();
	}
	$featured = (int) get_post_thumbnail_id( $venue );
	$ids      = array();
	foreach ( Post_Venue::venue_photos( $venue, $limit + 1 ) as $url ) {
		$id = attachment_url_to_postid( $url );
		if ( $id && $id !== $featured ) {
			$ids[] = $id;
		}
	}
	return array_slice( array_values( array_unique( $ids ) ), 0, $limit );
}

/**
 * Returns a time as relative text, such as "3 weeks ago", with the exact time for machines and on hover.
 *
 * Worked out when the page is built; with page caching it is as fresh as the cached page.
 *
 * @since 1.0.0
 *
 * @param string $iso8601 Time, in ISO 8601.
 * @param string $classes Optional. Classes for the time element.
 * @return string Time element HTML, or an empty string for a time that can't be read.
 */
function iw26_get_relative_time( $iso8601, $classes = '' ) {
	$timestamp = strtotime( (string) $iso8601 );
	if ( ! $timestamp ) {
		return '';
	}
	$now  = time();
	$text = $timestamp > $now
		/* translators: %s: Time difference, such as 3 weeks. */
		? sprintf( __( 'in %s', 'iw26' ), human_time_diff( $now, $timestamp ) )
		/* translators: %s: Time difference, such as 3 weeks. */
		: sprintf( __( '%s ago', 'iw26' ), human_time_diff( $timestamp, $now ) );
	return sprintf(
		'<time%1$s datetime="%2$s" title="%3$s">%4$s</time>',
		$classes ? ' class="' . esc_attr( $classes ) . '"' : '',
		esc_attr( gmdate( 'c', $timestamp ) ),
		esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) ),
		esc_html( $text )
	);
}

/**
 * Leaves venue maps to the venue template, which places the map with the address.
 *
 * @since 1.0.0
 *
 * @param bool $show Whether Simple Location adds the location and map to the content.
 * @return bool
 */
function iw26_venue_content_location( $show ) {
	return is_singular( 'venue' ) ? false : $show;
}
add_filter( 'sloc_content_location', 'iw26_venue_content_location' );

/**
 * Counts a location's published posts whose location is public, including its sub-locations.
 *
 * Filters as Simple Location's location archives do for visitors: posts whose location
 * is public, of the post types that support locations other than venues.
 *
 * @since 1.0.0
 *
 * @param int $term_id Location term ID.
 * @return int
 */
function iw26_count_public_location_posts( $term_id ) {
	$public = is_callable( array( 'Location_Taxonomy', 'public_meta_query' ) )
		? Location_Taxonomy::public_meta_query()
		: array(
			'key'   => 'geo_public',
			'value' => 1,
		);
	$query  = new WP_Query(
		array(
			'post_type'              => array_values( array_diff( get_post_types_by_support( 'geo-location' ), array( 'venue' ) ) ),
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Cached by iw26_get_location_index().
				array(
					'taxonomy'         => 'location',
					'terms'            => (int) $term_id,
					'include_children' => true,
				),
			),
			'meta_query'             => array( $public ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cached by iw26_get_location_index().
		)
	);
	return (int) $query->found_posts;
}

/**
 * Returns a country location's flag emoji, from Simple Location's country data.
 *
 * Uses the country code Simple Location stores on country terms, or else looks the code
 * up from the term's name.
 *
 * @since 1.0.0
 *
 * @param WP_Term $term Country location term.
 * @return string Flag emoji, or an empty string when the country isn't known.
 */
function iw26_get_country_flag( $term ) {
	if ( ! $term instanceof WP_Term || ! is_callable( array( 'Geo_Provider', 'country_flag' ) ) ) {
		return '';
	}
	$code = (string) get_term_meta( $term->term_id, 'country', true );
	if ( '' === $code && is_callable( array( 'Geo_Provider', 'country_code' ) ) ) {
		$code = (string) Geo_Provider::country_code( $term->name );
	}
	$flag = '' === $code ? false : Geo_Provider::country_flag( strtoupper( $code ) );
	return is_string( $flag ) ? $flag : '';
}

/**
 * Returns the countries and regions that have posts with public locations, for the
 * location index (page-location.php).
 *
 * Places used only by posts with private or protected locations are left out, so the
 * index never reveals them. Cached until posts, locations or their visibility change.
 *
 * @since 1.0.0
 *
 * @return array[] Countries sorted by name, each an array with 'term' (WP_Term), 'count'
 *                 (public posts, including its regions') and 'regions', a list of arrays
 *                 with 'term' and 'count'.
 */
function iw26_get_location_index() {
	if ( ! taxonomy_exists( 'location' ) ) {
		return array();
	}
	$index = get_transient( 'iw26_location_index' );
	if ( is_array( $index ) ) {
		return $index;
	}

	$index     = array();
	$countries = get_terms(
		array(
			'taxonomy'   => 'location',
			'parent'     => 0,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	foreach ( is_array( $countries ) ? $countries : array() as $country ) {
		$count = iw26_count_public_location_posts( $country->term_id );
		if ( ! $count ) {
			continue;
		}
		$regions = array();
		$terms   = get_terms(
			array(
				'taxonomy'   => 'location',
				'parent'     => $country->term_id,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $region ) {
			$region_count = iw26_count_public_location_posts( $region->term_id );
			if ( $region_count ) {
				$regions[] = array(
					'term'  => $region,
					'count' => $region_count,
				);
			}
		}
		$index[] = array(
			'term'    => $country,
			'count'   => $count,
			'regions' => $regions,
		);
	}
	set_transient( 'iw26_location_index', $index, DAY_IN_SECONDS );
	return $index;
}

/**
 * Clears the cached location index.
 *
 * Hooked to changes in posts, location terms, posts' locations and location visibility.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_clear_location_index() {
	delete_transient( 'iw26_location_index' );
}
add_action( 'save_post', 'iw26_clear_location_index' );
add_action( 'deleted_post', 'iw26_clear_location_index' );
add_action( 'created_location', 'iw26_clear_location_index' );
add_action( 'edited_location', 'iw26_clear_location_index' );
add_action( 'delete_location', 'iw26_clear_location_index' );

/**
 * Clears the cached location index when a post's locations change.
 *
 * @since 1.0.0
 *
 * @param int    $object_id Object ID.
 * @param array  $terms     Terms.
 * @param array  $tt_ids    Term taxonomy IDs.
 * @param string $taxonomy  Taxonomy.
 * @return void
 */
function iw26_clear_location_index_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( 'location' === $taxonomy ) {
		iw26_clear_location_index();
	}
}
add_action( 'set_object_terms', 'iw26_clear_location_index_terms', 10, 4 );

/**
 * Clears the cached location index when a post's location visibility changes.
 *
 * @since 1.0.0
 *
 * @param int|int[] $meta_ids  Meta ID or IDs.
 * @param int       $object_id Post ID.
 * @param string    $meta_key  Meta key.
 * @return void
 */
function iw26_clear_location_index_meta( $meta_ids, $object_id, $meta_key ) {
	if ( 'geo_public' === $meta_key ) {
		iw26_clear_location_index();
	}
}
add_action( 'added_post_meta', 'iw26_clear_location_index_meta', 10, 3 );
add_action( 'updated_post_meta', 'iw26_clear_location_index_meta', 10, 3 );
add_action( 'deleted_post_meta', 'iw26_clear_location_index_meta', 10, 3 );
