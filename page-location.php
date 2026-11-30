<?php
/**
 * The template for the page with the slug "location": the index of Simple Location's
 * location archives, which live under /location/.
 *
 * Shows the page's own title and content, then each country with public posts as an
 * expandable section of its regions (iw26_the_location_index()).
 *
 * @package IW26
 * @since 1.0.0
 */

get_header(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/content', 'page' );
		endwhile;

		iw26_the_location_index();
		?>
	</main><!-- .site-main -->

	<?php get_sidebar( 'content-bottom' ); ?>

</div><!-- .content-area -->

<?php get_footer(); ?>
