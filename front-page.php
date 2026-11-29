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
		<?php if ( have_posts() ) : ?>
		<h2 class="front-page-list-title"><?php esc_html_e( 'Recent Posts', 'iw26' ); ?></h2>
		<ul class="front-page-list">
			<?php
			while ( have_posts() ) {
				the_post();
				// Child themes can add template-parts/content-summary-<kind slug or post format>.php.
				get_template_part( 'template-parts/content-summary', iw26_get_content_template_name() );
			}
			?>
		</ul>
		<?php endif; ?>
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
