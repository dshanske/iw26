<?php
/**
 * Template Name: HCard Page
 *
 * A page template that shows the page author's h-card above the page content.
 *
 * @package IW26
 */

get_header(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
		<?php
		// Start the loop.
		while ( have_posts() ) :
			the_post();
			iw26_the_author_hcard( get_the_author_meta( 'ID' ), array( 'me' => true ) );

			the_content();

			/*
			If comments are open or we have at least one comment, load up the comment template.
			if ( comments_open() || get_comments_number() ) {
			comments_template();
			}
			*/

			// End of the loop.
		endwhile;
		?>

	</main><!-- .site-main -->

	<?php get_sidebar( 'content-bottom' ); ?>

</div><!-- .content-area -->
<?php get_sidebar(); ?>
<?php get_footer(); ?>
