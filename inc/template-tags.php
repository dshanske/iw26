<?php
/**
 * Custom IW26 template tags
 *
 * Eventually, some of the functionality here could be replaced by core features.
 *
 * @package IW26
 */

if ( ! function_exists( 'iw26_entry_meta' ) ) :
	/**
	 * Prints HTML with meta information for the categories, tags.
	 *
	 * Create your own iw26_entry_meta() function to override in a child theme.
	 *
	 * @since 1.0.0
	 */
	function iw26_entry_meta() {
		// Every post names its author, including single posts, where the h-entry is on <main>.
		// Posts without one (some Micropub clients) name the site's single author.
		$author_id = 'post' === get_post_type() ? iw26_get_post_author_id() : 0;
		if ( $author_id ) {
			$author_avatar_size = apply_filters( 'iw26_author_avatar_size', 49 );
			printf(
				'<span class="byline"><span class="screen-reader-text">%1$s</span><span class="author p-author vcard h-card">%2$s <a class="url fn n u-url" href="%3$s">%4$s</a></span></span>',
				esc_html_x( 'Author', 'Used before post author name.', 'iw26' ),
				get_avatar( $author_id, $author_avatar_size ),
				esc_url( get_author_posts_url( $author_id ) ),
				esc_html( get_the_author_meta( 'display_name', $author_id ) )
			);
		}

		if ( in_array( get_post_type(), array( 'post', 'attachment', 'page' ), true ) ) {
			iw26_entry_date();
		}

		if ( 'page' === get_post_type() ) {
			echo '<span>';
			iw26_page_children();
			echo '</span>';
		}

		if ( 'post' === get_post_type() ) {
			echo iw26_get_post_kind_label(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_get_post_kind_label().
			iw26_entry_taxonomies();
		}

		// The venue template shows a venue's location itself.
		if ( 'venue' !== get_post_type() ) {
			echo iw26_get_post_location(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Simple Location.
		}

		if ( ! is_singular() && ! post_password_required() && ( comments_open() || get_comments_number() ) ) {
			echo '<span class="comments-link">';
			comments_popup_link(
				iw26_get_icon( 'comment' ) . sprintf(
					/* translators: %s: Post title. */
					__( 'Leave a response<span class="screen-reader-text"> on %s</span>', 'iw26' ),
					esc_html( get_the_title() )
				)
			);
			echo '</span>';
		}

		iw26_syndication_links();

		if ( function_exists( 'micropub_client_info' ) ) {
			micropub_client_info();
		}
	}
endif;

/**
 * Displays a venue's closure notice, the venues it is inside, and its summary line:
 * its type, and how often and how recently it was visited.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_venue_summary() {
	$venue_id = get_the_ID();
	if ( is_callable( array( 'Sloc_Venue_Status', 'closed_html' ) ) ) {
		echo Sloc_Venue_Status::closed_html( $venue_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Simple Location.
	}

	$parents = iw26_get_venue_parents( $venue_id );
	if ( $parents ) {
		$links = array();
		foreach ( $parents as $parent ) {
			$links[] = sprintf( '<a href="%1$s" rel="up">%2$s</a>', esc_url( get_permalink( $parent ) ), esc_html( get_the_title( $parent ) ) );
		}
		printf(
			'<nav class="venue-parents" aria-label="%1$s"><span class="screen-reader-text">%2$s </span>%3$s</nav>',
			esc_attr__( 'Inside', 'iw26' ),
			esc_html__( 'Inside:', 'iw26' ),
			implode( ' ' . iw26_get_icon( 'next' ) . ' ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	$parts = array();
	$types = iw26_get_venue_types( $venue_id );
	if ( $types ) {
		$parts[] = '<span class="venue-type">' . $types . '</span>';
	}
	$visits = iw26_get_venue_visits( $venue_id );
	$count  = (int) $visits['visits'];
	if ( $count ) {
		$visited = sprintf(
			/* translators: %s: Number of visits. */
			esc_html( _n( 'Visited %s time', 'Visited %s times', $count, 'iw26' ) ),
			esc_html( number_format_i18n( $count ) )
		);
		$last = $visits['last-visit'] ? iw26_get_relative_time( $visits['last-visit'], 'venue-last-visit' ) : '';
		if ( $last ) {
			/* translators: 1: Number of visits, such as "Visited 3 times". 2: Relative time, such as "3 weeks ago". */
			$visited = sprintf( esc_html__( '%1$s · last visited %2$s', 'iw26' ), $visited, $last );
		}
		$parts[] = '<span class="venue-visits-count">' . $visited . '</span>';
	}
	if ( $parts ) {
		echo '<p class="venue-summary">' . implode( ' ', $parts ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}
}

/**
 * Displays a venue's location: its address, its map when the location is public, and its links.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_venue_location() {
	$venue_id = get_the_ID();
	$location = iw26_get_post_location( $venue_id );
	// Simple Location only draws a map for a public location.
	$map   = function_exists( 'get_post_map' ) ? (string) get_post_map( $venue_id ) : '';
	$links = iw26_get_venue_links( $venue_id );
	if ( ! $location && ! $map && ! $links ) {
		return;
	}
	echo '<section class="venue-location">';
	echo $location . $map . $links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Simple Location.
	echo '</section>';
}

/**
 * Displays the venues inside a venue, as nested h-cards, marking those that have closed.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_venue_children() {
	$children = iw26_get_venue_children( get_the_ID() );
	if ( ! $children ) {
		return;
	}
	printf( '<section class="venue-children"><h2>%s</h2><ul>', esc_html__( 'Places here', 'iw26' ) );
	foreach ( $children as $child ) {
		printf(
			'<li class="h-card%1$s"><a class="u-url p-name" href="%2$s">%3$s</a>%4$s</li>',
			iw26_venue_is_closed( $child ) ? ' venue-is-closed' : '',
			esc_url( get_permalink( $child ) ),
			esc_html( get_the_title( $child ) ),
			iw26_venue_is_closed( $child ) ? ' <span class="venue-closed-badge">' . esc_html__( 'Closed', 'iw26' ) . '</span>' : ''
		);
	}
	echo '</ul></section>';
}

/**
 * Displays the latest visits to a venue that anyone may see, as an h-feed of h-entry.
 *
 * @since 1.0.0
 *
 * @param int $limit Optional. Most visits shown. Default 20.
 * @return void
 */
function iw26_venue_visits( $limit = 20 ) {
	$venue_id = get_the_ID();
	$posts    = iw26_get_venue_visit_posts( $venue_id, $limit );
	if ( ! $posts ) {
		return;
	}
	echo '<section class="venue-visits h-feed">';
	printf( '<h2 class="p-name">%s</h2>', esc_html__( 'Check-ins', 'iw26' ) );
	$total = iw26_get_venue_visits( $venue_id )['visits'];
	if ( $total > count( $posts ) ) {
		printf(
			'<p class="venue-visits-more">%s</p>',
			/* translators: 1: Number shown. 2: Total number of visits. */
			esc_html( sprintf( __( 'The latest %1$s of %2$s.', 'iw26' ), number_format_i18n( count( $posts ) ), number_format_i18n( $total ) ) )
		);
	}
	echo '<ul>';
	foreach ( $posts as $post_id ) {
		$post = get_post( $post_id );
		if ( iw26_post_has_title( $post ) ) {
			$text = sprintf( '<span class="p-name">%s</span>', esc_html( get_the_title( $post ) ) );
		} else {
			$summary = iw26_get_summary_text( $post, 15 );
			$text    = $summary ? sprintf( '<span class="p-summary">%s</span>', esc_html( $summary ) ) : '';
		}
		printf(
			'<li class="h-entry"><a class="u-url" href="%1$s"><time class="dt-published" datetime="%2$s">%3$s</time></a> %4$s</li>',
			esc_url( get_permalink( $post ) ),
			esc_attr( get_the_date( DATE_W3C, $post ) ),
			esc_html( get_the_date( '', $post ) ),
			$text // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}
	echo '</ul></section>';
}

/**
 * Displays the photos taken at a venue that anyone may see, in the photo grid.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_venue_photos() {
	$items = array();
	foreach ( iw26_get_venue_photos( get_the_ID() ) as $photo ) {
		$post = get_post( wp_get_post_parent_id( $photo ) );
		if ( $post ) {
			$items[] = array(
				'photo' => $photo,
				'post'  => $post,
				'mf2'   => 'item',
			);
		}
	}
	$grid = iw26_get_photo_grid( $items );
	if ( $grid ) {
		printf( '<section class="venue-photos"><h2>%s</h2>%s</section>', esc_html__( 'Photos', 'iw26' ), $grid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_get_photo_grid().
	}
}

/**
 * Returns when an image attachment was taken.
 *
 * Uses Simple Location's reading of the image metadata when it is active, and
 * otherwise the EXIF creation time that core stores.
 *
 * @param int|WP_Post $post Attachment ID or object.
 * @return DateTimeInterface|false When the image was taken, or false if unknown.
 */
function iw26_attachment_datetime( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'attachment' !== get_post_type( $post ) ) {
		return false;
	}
	if ( function_exists( 'sloc_get_attachment_datetime' ) ) {
		$created = sloc_get_attachment_datetime( $post );
		return ( $created instanceof DateTimeInterface ) ? $created : false;
	}
	$meta = wp_get_attachment_metadata( $post->ID );
	if ( empty( $meta['image_meta']['created_timestamp'] ) ) {
		return false;
	}
	$created = new DateTimeImmutable( '@' . (int) $meta['image_meta']['created_timestamp'] );
	return $created->setTimezone( wp_timezone() );
}

if ( ! function_exists( 'iw26_date_format' ) ) :
	/**
	 * Returns the date format for posts on the current page.
	 *
	 * Single posts show the date and time, with the time zone when the post's
	 * differs from the site's. Date archives show what the archive doesn't already:
	 * the time on a day archive, the year on an On This Day archive, month and day
	 * on month, year and week archives.
	 *
	 * @since 1.0.0
	 *
	 * @return string A date format for wp_date() or DateTime::format().
	 */
	function iw26_date_format() {

		$format = get_option( 'date_format' );

		if ( is_singular( 'post' ) ) {
			$time_format = get_option( 'time_format' );
			$timezone    = get_post_meta( get_the_ID(), 'geo_timezone', true );
			if ( $timezone ) {
				$timezone = new DateTimeZone( $timezone );
				if ( $timezone->getOffset( new Datetime( 'now' ) ) !== wp_timezone()->getOffset( new DateTime( 'now' ) ) ) {
					$time_format = $time_format . ' T';
				}
			}

			return $format . ' ' . $time_format;
		}

		// This is only used for date archives.
		if ( ! is_date() ) {
			return $format;
		}

		// Plain permalinks express date archives as ?m=YYYYMMDD, which always includes the year.
		// Tempus Fugit's week-of-year archives (/2020/W19/) keep their year in tempus_year.
		$has_year = get_query_var( 'year' ) || get_query_var( 'm' ) || get_query_var( 'tempus_year' );

		// Week archives: This Week (every year) shows full dates, a week of one year shows month and day.
		if ( iw26_is_week_archive() ) {
			return $has_year ? 'M d' : $format;
			// If this is a day archive.
		} elseif ( is_day() ) {
			// If this is an On This Day Archive.
			if ( ! $has_year ) {
				$format = 'Y';
			} else {
				$format = get_option( 'time_format' );
			}
		} elseif ( is_year() ) {
			$format = 'M d';
		} elseif ( is_month() ) {
			$format = 'M d';
		}
		return $format;
	}
endif;


if ( ! function_exists( 'iw26_entry_date' ) ) :
	/**
	 * Prints HTML with date information for current post.
	 *
	 * Create your own iw26_entry_date() function to override in a child theme.
	 *
	 * @since 1.0.0
	 */
	function iw26_entry_date() {
		$post   = get_post();
		$format = iw26_date_format();
		$link   = '<span class="posted-on"><span class="screen-reader-text">%1$s </span><a class="u-url" href="%2$s">%3$s%4$s</a></span>';
		if ( 'attachment' === get_post_type( $post ) ) {
			$created = iw26_attachment_datetime( $post );
			if ( ! $created instanceof DateTimeInterface ) {
				return;
			}
			$label = esc_html_x( 'Taken on', 'Used before date taken.', 'iw26' );
			$time  = sprintf( '<time class="published dt-published" datetime="%1$s">%2$s</time>', esc_attr( $created->format( DATE_W3C ) ), esc_html( $created->format( $format ) ) );
		} elseif ( 'page' === get_post_type( $post ) ) {
			$modified = get_post_datetime( $post, 'modified' );
			$label    = esc_html_x( 'Last Modified:', 'Used before modified date.', 'iw26' );
			$time     = sprintf( '<time class="entry-date dt-updated" datetime="%1$s">%2$s</time>', esc_attr( $modified->format( DATE_W3C ) ), esc_html( get_the_modified_date( $format, $post ) ) );
		} else {
			$published = get_post_datetime( $post, 'date' );
			$modified  = get_post_datetime( $post, 'modified' );
			$label     = esc_html_x( 'Posted on', 'Used before publish date.', 'iw26' );
			$time      = sprintf( '<time class="entry-date published dt-published" datetime="%1$s">%2$s</time>', esc_attr( $published->format( DATE_W3C ) ), esc_html( get_the_date( $format, $post ) ) );
			if ( get_the_time( 'U' ) !== get_the_modified_time( 'U' ) ) {
				$time .= sprintf( '<time class="updated dt-updated" datetime="%1$s">%2$s</time>', esc_attr( $modified->format( DATE_W3C ) ), esc_html( get_the_modified_date( $format, $post ) ) );
			}
		}
		// Every part is escaped above; the icon is the theme's own SVG.
		printf( $link, $label, esc_url( get_permalink() ), iw26_get_icon( 'time' ), $time ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
endif;

if ( ! function_exists( 'iw26_entry_taxonomies' ) ) :
	/**
	 * Prints HTML with category and tags for current post.
	 *
	 * Create your own iw26_entry_taxonomies() function to override in a child theme.
	 *
	 * @since 1.0.0
	 */
	function iw26_entry_taxonomies() {
		$separator = esc_html_x( ', ', 'Used between list items, there is a space after the comma.', 'iw26' );
		if ( taxonomy_exists( 'series' ) ) {
			$series_list = get_the_term_list( get_the_ID(), 'series', iw26_get_icon( 'hierarchy' ), $separator );
			if ( $series_list && ! is_wp_error( $series_list ) ) {
				// get_the_term_list() escapes the term links.
				printf( '<span class="series-links"><span class="screen-reader-text">%1$s </span>%2$s</span>', esc_html_x( 'Series', 'Used before series names.', 'iw26' ), $series_list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		$tags_list = get_the_tag_list( '', $separator );
		if ( $tags_list && ! is_wp_error( $tags_list ) ) {
			// get_the_tag_list() escapes the tag links.
			printf( '<span class="tags-links">%1$s<span class="screen-reader-text">%2$s </span>%3$s</span>', iw26_get_icon( 'tag' ), esc_html_x( 'Tags', 'Used before tag names.', 'iw26' ), $tags_list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
endif;

if ( ! function_exists( 'iw26_post_thumbnail' ) ) :
	/**
	 * Displays an optional post thumbnail.
	 *
	 * Wraps the post thumbnail in an anchor element on index views, or a div
	 * element when on single views.
	 *
	 * Create your own iw26_post_thumbnail() function to override in a child theme.
	 *
	 * @since 1.0.0
	 */
	function iw26_post_thumbnail() {
		if ( post_password_required() || is_attachment() || ! has_post_thumbnail() || iw26_content_has_thumbnail() ) {
			return;
		}

		if ( is_singular() ) :
			?>

		<div class="post-thumbnail">
			<?php the_post_thumbnail(); ?>
	</div><!-- .post-thumbnail -->

	<?php else : ?>

	<a class="post-thumbnail" href="<?php the_permalink(); ?>" aria-hidden="true">
		<?php
			the_post_thumbnail(
				'post-thumbnail',
				array(
					'alt' => the_title_attribute(
						array(
							'echo' => false,
						)
					),
				)
			);
		?>
	</a>

		<?php
	endif; // End is_singular().
	}
endif;

if ( ! function_exists( 'iw26_excerpt' ) ) :
	/**
	 * Displays the optional excerpt.
	 *
	 * Wraps the excerpt in a div element.
	 *
	 * Create your own iw26_excerpt() function to override in a child theme.
	 *
	 * @since 1.0.0
	 *
	 * @param string $css_class Optional. Class string of the div element. Defaults to 'entry-summary'.
	 */
	function iw26_excerpt( $css_class = 'entry-summary' ) {
		if ( has_excerpt() || is_search() ) :
			?>
			<div class="<?php echo esc_attr( $css_class ); ?>">
				<?php the_excerpt(); ?>
			</div><!-- .<?php echo esc_html( $css_class ); ?> -->
			<?php
		endif;
	}
endif;

if ( ! function_exists( 'iw26_excerpt_more' ) && ! is_admin() ) :
	/**
	 * Replaces "[...]" (appended to automatically generated excerpts) with ... and
	 * a 'Continue reading' link.
	 *
	 * Create your own iw26_excerpt_more() function to override in a child theme.
	 *
	 * @since 1.0.0
	 *
	 * @return string 'Continue reading' link prepended with an ellipsis.
	 */
	function iw26_excerpt_more() {
		$link = sprintf(
			'<a href="%1$s" class="more-link">%2$s</a>',
			esc_url( get_permalink( get_the_ID() ) ),
			/* translators: %s: Name of current post */
			sprintf( __( 'Continue reading<span class="screen-reader-text"> "%s"</span>', 'iw26' ), get_the_title( get_the_ID() ) )
		);
		return ' &hellip; ' . $link;
	}
	add_filter( 'excerpt_more', 'iw26_excerpt_more' );
endif;

if ( ! function_exists( 'iw26_categorized_blog' ) ) :
	/**
	 * Determines whether blog/site has more than one category.
	 *
	 * Create your own iw26_categorized_blog() function to override in a child theme.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if there is more than one category, false otherwise.
	 */
	function iw26_categorized_blog() {
		$all_the_cool_cats = get_transient( 'iw26_categories' );
		if ( false === $all_the_cool_cats ) {
			// Create an array of all the categories that are attached to posts.
			$all_the_cool_cats = get_categories(
				array(
					'fields'     => 'ids',
					// We only need to know if there is more than one category.
					'number'     => 2,
				)
			);

			// Count the number of categories that are attached to the posts.
			$all_the_cool_cats = count( $all_the_cool_cats );

			set_transient( 'iw26_categories', $all_the_cool_cats );
		}

		if ( $all_the_cool_cats > 1 ) {
			// This blog has more than 1 category so iw26_categorized_blog should return true.
			return true;
		} else {
			// This blog has only 1 category so iw26_categorized_blog should return false.
			return false;
		}
	}
endif;

/**
 * Flushes out the transients used in iw26_categorized_blog().
 *
 * @since 1.0.0
 */
function iw26_category_transient_flusher() {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	// Like, beat it. Dig?
	delete_transient( 'iw26_categories' );
}
add_action( 'edit_category', 'iw26_category_transient_flusher' );
add_action( 'save_post', 'iw26_category_transient_flusher' );

if ( ! function_exists( 'iw26_the_custom_logo' ) ) :
	/**
	 * Displays the optional custom logo.
	 *
	 * Does nothing if the custom logo is not available.
	 *
	 * @since 1.0.0
	 */
	function iw26_the_custom_logo() {
		the_custom_logo();
	}
endif;

/**
 * Displays breadcrumbs for the current page: its ancestors, then the page itself as u-url.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_page_permalink() {
	$return = array();
	foreach ( array_reverse( get_ancestors( get_the_ID(), 'page', 'post_type' ) ) as $ancestor ) {
		$return[] = sprintf( '<a href="%1$s" rel="up">%2$s</a>', esc_url( get_permalink( $ancestor ) ), esc_html( get_the_title( $ancestor ) ) );
	}
	$return[] = sprintf( '<a class="u-url" href="%1$s">%2$s</a>', esc_url( get_permalink() ), esc_html( get_the_title() ) );
	echo '<ul class="breadcrumbs"><li>' . implode( '</li><li>' . iw26_get_icon( 'next' ) . ' ', $return ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
}

/**
 * Displays links to the current page's child pages.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_page_children() {
	$children = get_posts(
		array(
			'post_parent'    => get_the_ID(),
			'post_type'      => 'page',
			'fields'         => 'ids',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'posts_per_page' => '-1',
		)
	);
	if ( empty( $children ) ) {
		return;
	}
	$return = array();
	foreach ( $children as $child ) {
		$return[] = sprintf( '<a href="%1$s" rel="down">%2$s</a>', esc_url( get_permalink( $child ) ), esc_html( get_the_title( $child ) ) );
	}
	echo '<ul class="page-children"><li>' . iw26_get_icon( 'fastforward' ) . implode( '</li><li>' . iw26_get_icon( 'fastforward' ), $return ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
}

/**
 * Returns a link to a post, with its title, or a stand-in for posts without one.
 *
 * Untitled posts use their excerpt, their trimmed content or their date. With Post
 * Kinds, the kind's citation or name is used, after the kind's prefix.
 *
 * @since 1.0.0
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Defaults to the current post.
 * @return string Link HTML.
 */
function iw26_post_link( $post = null ) {
	$post  = get_post( $post );
	$title = $post->post_title;
	if ( empty( $title ) ) {
		$title = mb_strimwidth( iw26_get_summary_text( $post, 20 ), 0, 40, '...' );
	}
	if ( '' === $title ) {
		$title = get_the_date( 'Y ' . get_option( 'time_format' ), $post );
	}

	if ( class_exists( 'Kind_Post' ) ) {
		$kind_post = new Kind_Post( $post );
		$content   = $kind_post->get_name();
		$kind      = $kind_post->get_kind();
		if ( ! in_array( $kind, array( 'note', 'article' ), true ) ) {
			$cite = $kind_post->get_cite( 'name' );
			if ( false === $cite ) {
				$content = Kind_View::get_post_type_string( $kind_post->get_cite( 'url' ) );
			} else {
				$content = $cite;
			}
		}
		if ( ! empty( $content ) ) {
			$title = $content;
		}
		$title = trim( Kind_Taxonomy::get_before_kind( $kind ) . $title );
	}
	return trim( sprintf( '<a href="%1$s" class="p-name" rel="bookmark">%2$s</a>', esc_url( get_the_permalink( $post ) ), wp_kses_post( $title ) ) );
}

/**
 * Adds an icon for the kind of archive before its title.
 *
 * @since 1.0.0
 *
 * @param string $title Archive title.
 * @return string
 */
function iw26_archive_title( $title ) {
	if ( get_query_var( 'kind_photos' ) ) {
		return iw26_get_icon( 'image' ) . $title;
	} elseif ( iw26_is_week_archive() ) {
		// Before the year check: a week of a year also sets the year.
		return iw26_get_icon( 'week' ) . $title;
	} elseif ( is_day() ) {
		return iw26_get_icon( 'day' ) . $title;
	} elseif ( is_month() ) {
		return iw26_get_icon( 'month' ) . $title;
	} elseif ( is_year() ) {
		return iw26_get_icon( 'time' ) . $title;
	} elseif ( is_tag() ) {
		return iw26_get_icon( 'tag' ) . $title;
	} elseif ( is_category() ) {
		return iw26_get_icon( 'category' ) . $title;
	} elseif ( is_tax( 'series' ) ) {
		return iw26_get_icon( 'hierarchy' ) . $title;
	} elseif ( is_author() ) {
		return iw26_get_icon( 'user' ) . $title;
	} elseif ( is_tax( 'location' ) ) {
		return iw26_get_icon( 'location' ) . $title;
	}
	return $title;
}

add_filter( 'get_the_archive_title', 'iw26_archive_title', 11 );


/**
 * Displays the links to the previous and next posts.
 *
 * An attachment links to the post it was published in. A post in a series moves
 * within the series, a post with a kind (Post Kinds) within its kind, and any other
 * post through all posts.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_the_post_navigation() {
	if ( is_singular( 'attachment' ) ) {
		the_post_navigation(
			array(
				/* translators: %title: Title of the post the attachment was published in. */
				'prev_text' => _x( '<span class="meta-nav">Published in</span><span class="post-title">%title</span>', 'Parent post link', 'iw26' ),
			)
		);
		return;
	}
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	$args   = array();
	$series = get_the_terms( get_the_ID(), 'series' );
	$kind   = function_exists( 'get_post_kind' ) ? get_post_kind( get_post() ) : '';
	if ( ! empty( $series ) && ! is_wp_error( $series ) ) {
		$name = iw26_get_single_post_term_name( 'series' );
		/* translators: %s: Series name. */
		$next = sprintf( __( 'Next in %s Series', 'iw26' ), $name );
		/* translators: %s: Series name. */
		$previous             = sprintf( __( 'Previous in %s Series', 'iw26' ), $name );
		$next_reader          = __( 'Next post in Series:', 'iw26' );
		$previous_reader      = __( 'Previous post in Series:', 'iw26' );
		$args['in_same_term'] = true;
		$args['taxonomy']     = 'series';
	} elseif ( $kind ) {
		/* translators: %s: Post kind, such as Note. */
		$next = sprintf( __( 'Next %s', 'iw26' ), $kind );
		/* translators: %s: Post kind, such as Note. */
		$previous = sprintf( __( 'Previous %s', 'iw26' ), $kind );
		/* translators: %s: Post kind, such as Note. */
		$next_reader = sprintf( __( 'Next %s:', 'iw26' ), $kind );
		/* translators: %s: Post kind, such as Note. */
		$previous_reader      = sprintf( __( 'Previous %s:', 'iw26' ), $kind );
		$args['in_same_term'] = true;
		$args['taxonomy']     = 'kind';
	} else {
		$next            = __( 'Next', 'iw26' );
		$previous        = __( 'Previous', 'iw26' );
		$next_reader     = __( 'Next post:', 'iw26' );
		$previous_reader = __( 'Previous post:', 'iw26' );
	}

	// The arrows and visible labels are hidden from screen readers, which get their own label.
	$link              = '<span class="meta-nav" aria-hidden="true">%1$s</span> <span class="screen-reader-text">%2$s</span> <span class="post-title">%%title</span>';
	$args['prev_text'] = sprintf( $link, '&larr;&nbsp;' . esc_html( $previous ), esc_html( $previous_reader ) );
	$args['next_text'] = sprintf( $link, esc_html( $next ) . '&nbsp;&rarr;', esc_html( $next_reader ) );
	the_post_navigation( $args );
}

/**
 * Returns a location's name and number of public posts, for the location index.
 *
 * Countries get their flag before the name, hidden from screen readers, which read the name.
 *
 * @since 1.0.0
 *
 * @param WP_Term $term  Location term.
 * @param int     $count Public posts.
 * @return string HTML.
 */
function iw26_location_index_label( $term, $count ) {
	$flag = 0 === (int) $term->parent ? iw26_get_country_flag( $term ) : '';
	if ( '' !== $flag ) {
		$flag = '<span class="location-flag" aria-hidden="true">' . esc_html( $flag ) . '</span> ';
	}
	return $flag . sprintf(
		'%1$s <span class="location-count"><span aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
		esc_html( $term->name ),
		esc_html( number_format_i18n( $count ) ),
		/* translators: %s: Number of posts. */
		esc_html( sprintf( _n( '%s post', '%s posts', $count, 'iw26' ), number_format_i18n( $count ) ) )
	);
}

/**
 * Displays the location index: each country as an expandable section of its regions.
 *
 * Lists only places with posts whose location is public (iw26_get_location_index()).
 * Native <details> elements, no JavaScript. A country without regions is a plain link.
 *
 * @since 1.0.0
 *
 * @return void
 */
function iw26_the_location_index() {
	$index = iw26_get_location_index();
	if ( ! $index ) {
		return;
	}
	echo '<section class="location-index" aria-labelledby="location-index-title">';
	printf( '<h2 id="location-index-title" class="screen-reader-text">%s</h2>', esc_html__( 'Locations', 'iw26' ) );
	foreach ( $index as $country ) {
		$link = get_term_link( $country['term'] );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$label = iw26_location_index_label( $country['term'], $country['count'] );
		if ( ! $country['regions'] ) {
			printf( '<p class="location-country"><a href="%1$s">%2$s</a></p>', esc_url( $link ), $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_location_index_label().
			continue;
		}
		echo '<details class="location-country">';
		printf( '<summary>%s</summary>', $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_location_index_label().
		printf(
			'<p class="location-country-link"><a href="%1$s">%2$s</a></p>',
			esc_url( $link ),
			/* translators: %s: Country name. */
			esc_html( sprintf( __( 'All of %s', 'iw26' ), $country['term']->name ) )
		);
		echo '<ul class="location-regions">';
		foreach ( $country['regions'] as $region ) {
			$region_link = get_term_link( $region['term'] );
			if ( ! is_wp_error( $region_link ) ) {
				printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $region_link ), iw26_location_index_label( $region['term'], $region['count'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in iw26_location_index_label().
			}
		}
		echo '</ul></details>';
	}
	echo '</section>';
}
