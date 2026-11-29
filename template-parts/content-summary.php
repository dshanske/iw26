<?php
/**
 * Template part for a post in the front page's list of recent posts: one h-entry per list item.
 *
 * With Post Kinds, kind_get_the_link() gives the kind's icon, the post's link and date.
 *
 * @package IW26
 */

?>
<li id="post-<?php the_ID(); ?>" <?php post_class( 'kind-titles' ); ?>>
	<?php if ( is_sticky() && is_home() && ! is_paged() ) : ?>
		<span class="sticky-post"><?php esc_html_e( 'Featured', 'iw26' ); ?></span>
	<?php endif; ?>
	<?php
	if ( function_exists( 'kind_get_the_link' ) ) {
		echo kind_get_the_link( null, array( 'u-url', 'p-summary' ), 'dt-published' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Post Kinds.
	} else {
		$iw26_post = get_post();
		if ( iw26_post_has_title() ) {
			$iw26_text = get_the_title();
		} elseif ( has_excerpt() ) {
			$iw26_text = get_the_excerpt();
		} else {
			$iw26_text = mb_strimwidth( wp_strip_all_tags( $iw26_post->post_content ), 0, 60, '…' );
		}
		printf(
			'<a class="u-url%1$s" href="%2$s">%3$s</a> - <time class="dt-published" datetime="%4$s">%5$s</time>',
			iw26_post_has_title() ? ' p-name' : '',
			esc_url( get_permalink() ),
			esc_html( $iw26_text ),
			esc_attr( get_the_date( DATE_W3C ) ),
			esc_html( get_the_date() )
		);
	}
	iw26_syndication_links( null, array( 'icons' => false ) );
	?>
</li>
