<?php
/**
 * The template for displaying kind archive pages
 *
 * @package IW26
 */

get_header(); ?>

	<div id="primary" class="content-area">
		<main id="main" class="site-main" role="main">

		<?php if ( have_posts() ) : ?>

			<header class="page-header">
			<?php
					$iw26_term = get_queried_object();
					the_archive_title( '<h1 class="page-title p-name">' . Kind_Taxonomy::get_icon( $iw26_term->slug ), '</h1>' );
					the_archive_description( '<div class="taxonomy-description p-summary">', '</div>' );
					printf( '<a class="u-url" href="%1$s"></a>', esc_url( get_self_link() ) );

			?>
			</header><!-- .page-header -->
			<?php iw26_the_photo_grid(); ?>
			<?php

			// Previous/next page navigation.
			the_posts_pagination(
				array(
					'prev_text'          => iw26_get_icon( 'previous' ) . '<span class="screen-reader-text">' . __( 'Previous page', 'iw26' ) . '</span>',
					'next_text'          => iw26_get_icon( 'next' ) . '<span class="screen-reader-text">' . __( 'Next page', 'iw26' ) . '</span>',
					'before_page_number' => '<span class="meta-nav screen-reader-text">' . __( 'Page', 'iw26' ) . ' </span>',
				)
			);

			// If no content, include the "No posts found" template.
		else :
			get_template_part( 'template-parts/content', 'none' );

		endif;
		?>

		</main><!-- .site-main -->
	</div><!-- .content-area -->


<?php
	get_sidebar();
	get_footer();
?>
