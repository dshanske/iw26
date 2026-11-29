<?php
/**
 * Template part for an author's h-card, used when the IndieWeb plugin is not active.
 *
 * Expects $args['user_id']. Called from iw26_get_author_hcard().
 *
 * @package IW26
 */

$iw26_user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
if ( ! $iw26_user_id ) {
	return;
}
?>

<div class="p-author h-card author-info">
	<div class="author-avatar">
		<?php
		/**
		 * Filters the author bio avatar size.
		 *
		 * @param int $size The avatar height and width size in pixels.
		 */
		$iw26_avatar_size = apply_filters( 'iw26_author_bio_avatar_size', 42 );
		echo get_avatar( $iw26_user_id, $iw26_avatar_size ); // Avatars get u-photo from iw26_get_avatar_data().
		?>
	</div><!-- .author-avatar -->

	<div class="author-description">
		<h2 class="author-title">
			<a class="p-name u-url author-link" href="<?php echo esc_url( get_author_posts_url( $iw26_user_id ) ); ?>"><?php echo esc_html( get_the_author_meta( 'display_name', $iw26_user_id ) ); ?></a>
		</h2>

		<?php $iw26_description = get_the_author_meta( 'description', $iw26_user_id ); ?>
		<?php if ( $iw26_description ) : ?>
		<p class="author-bio p-note">
			<?php echo wp_kses_post( $iw26_description ); ?>
		</p><!-- .author-bio -->
		<?php endif; ?>
	</div><!-- .author-description -->
</div><!-- .author-info -->
