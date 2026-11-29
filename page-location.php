<?php
/**
 * The template for displaying all single posts and attachments
 *
 * @package WordPress
 * @subpackage Twenty_Sixteen
 * @since Twenty Sixteen 1.0
 */

get_header(); ?>

<div id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
	<header class="entry-header">
		<h1 class="p-name"><?php esc_html_e( 'Locations', 'iw26' ); ?></h1>
	</header><!-- .entry-header -->
			<div class="content">
		<?php 
		if ( taxonomy_exists( 'location' ) ) {
			echo '<ul class="location-list">';
			wp_list_categories(
				array(
					'taxonomy' => 'location',
					'title_li' => '',
					'orderby'  => 'name',
				)
			);
			echo '</ul>';
		}
			// Start the loop.
		while ( have_posts() ) :
			the_post();
			?>
				<?php the_content(); ?>
				</div><!-- .content -->
			<?php

			// End of the loop.
			endwhile;
		?>

	</main><!-- .site-main -->

	<?php get_sidebar( 'content-bottom' ); ?>

</div><!-- .content-area -->

<?php get_sidebar(); ?>
<?php get_footer(); ?>
