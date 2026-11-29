<?php
/**
 * The front page template: the site's representative h-card followed by recent posts.
 *
 * @package IW26
 */

get_header(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
		<?php
		iw26_the_author_hcard( iw26_get_representative_author_id(), array( 'me' => true ) );
		?>
		<hr />
		<ul class="front-page-list">
		<?php
		if ( have_posts() && ! is_singular() ) {
			?>
			<h2><?php _e( 'Recent Posts', 'iw26' ); ?></h2> 
			<?php
			// Start the loop.
			while ( have_posts() ) {
				the_post();
				/*
				 * If installed, include the Post-Kind-specific template for the content.
				 * If you want to override this in a child theme, then include a file
				 * called content-___.php (where ___ is the Post Kind name) and that will be used instead.
				 */
				if ( class_exists( 'Kind_Taxonomy' ) ) {
					get_template_part( 'template-parts/content-summary', get_post_kind() );
				} else {
					get_template_part( 'template-parts/content-summary' );
				}
				// End the loop.
				// End of the loop.
			}
		}
		?>
		</ul>
		<?php
			// Previous/next page navigation.
			the_posts_navigation(
				array(
					'prev_text'          => __( 'Older Posts', 'iw26' ),
					'next_text'          => __( 'Newer Posts', 'iw26' ),
				)
			);
			?>

	</main><!-- .site-main -->

	<?php get_sidebar( 'content-bottom' ); ?>

</div><!-- .content-area -->
<?php get_sidebar(); ?>
<?php get_footer(); ?>
