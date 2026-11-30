<?php
/**
 * The template part for a venue (Simple Location): the page's h-card, with its
 * closure, the venues it is inside and contains, its location and map, its visits
 * and photos.
 *
 * @package IW26
 * @since 1.0.0
 */

?>

<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
	<header class="entry-header">
		<h1 class="entry-title">
		<?php the_title( '<span class="p-name">', '</span>' ); ?>
		<?php
		if ( class_exists( 'Location_Taxonomy' ) ) {
			$iw26_term = Location_Taxonomy::get_location_taxonomy( get_post() );
			if ( $iw26_term ) {
				// display_name() escapes the term names; a flag emoji may precede them.
				printf( ' - %1$s', Location_Taxonomy::display_name( $iw26_term, array( 'links' => false ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		?>
		</h1>
		<?php iw26_venue_summary(); ?>
	</header><!-- .entry-header -->

	<?php iw26_post_thumbnail(); ?>

	<div class="content">
		<?php
		if ( ! iw26_has_content() && has_excerpt() ) {
			the_excerpt();
		} else {
			the_content();
		}

		iw26_venue_location();
		iw26_venue_children();
		iw26_venue_visits();
		iw26_venue_photos();
		?>
	</div><!-- .content -->

	<footer class="entry-footer">
		<?php iw26_entry_meta(); ?>
		<?php
			wp_link_pages(
				array(
					'before'      => '<div class="page-links"><span class="page-links-title">' . __( 'Pages:', 'iw26' ) . '</span>',
					'after'       => '</div>',
					'link_before' => '<span>',
					'link_after'  => '</span>',
					'pagelink'    => '<span class="screen-reader-text">' . __( 'Page', 'iw26' ) . ' </span>%',
					'separator'   => '<span class="screen-reader-text">, </span>',
				)
			);

			edit_post_link(
				iw26_get_icon( 'edit' ) .
				sprintf(
					/* translators: %s: Name of current post */
					__( 'Edit<span class="screen-reader-text"> "%s"</span>', 'iw26' ),
					get_the_title()
				),
				'<span class="edit-link">',
				'</span>'
			);
			?>
	</footer><!-- .entry-footer -->
</article><!-- #post-## -->
