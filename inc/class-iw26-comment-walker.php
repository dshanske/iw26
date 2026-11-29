<?php
/**
 * Comment walker that adds Microformats 2 markup to comments.
 *
 * Builds on the Webmention plugin's walker when it is active, so webmentions,
 * facepiles and per-type callbacks keep working. That walker only marks up
 * comments received by webmention; this one marks up all the others.
 *
 * @package IW26
 */

// Choose the parent class once, after plugins have loaded.
if ( class_exists( '\Webmention\Comment_Walker' ) ) {
	/**
	 * Parent class when the Webmention plugin is active.
	 */
	class IW26_Comment_Walker_Base extends \Webmention\Comment_Walker {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
} else {
	/**
	 * Parent class without the Webmention plugin.
	 */
	class IW26_Comment_Walker_Base extends Walker_Comment {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Outputs comments as h-cite p-comment, with a p-author h-card, u-url, dt-published and e-content.
 *
 * The content is also the p-name, as in the Webmention plugin's markup, so parsers
 * don't imply a name from the whole comment.
 */
class IW26_Comment_Walker extends IW26_Comment_Walker_Base { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound

	/**
	 * Whether a comment was received by webmention.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	public static function is_webmention( $comment ) {
		return 'webmention' === get_comment_meta( $comment->comment_ID, 'protocol', true );
	}

	/**
	 * Outputs a comment in HTML5 with Microformats 2 classes.
	 *
	 * Webmentions are left to the Webmention plugin's walker.
	 *
	 * @param WP_Comment $comment Comment to display.
	 * @param int        $depth   Depth of the current comment.
	 * @param array      $args    An array of arguments.
	 * @return void
	 */
	protected function html5_comment( $comment, $depth, $args ) {
		if ( self::is_webmention( $comment ) && is_subclass_of( $this, '\Webmention\Comment_Walker' ) ) {
			parent::html5_comment( $comment, $depth, $args );
			return;
		}

		$tag                = ( 'div' === $args['style'] ) ? 'div' : 'li';
		$commenter          = wp_get_current_commenter();
		$show_pending_links = ! empty( $commenter['comment_author'] );

		if ( $commenter['comment_author_email'] ) {
			$moderation_note = __( 'Your comment is awaiting moderation.', 'iw26' );
		} else {
			$moderation_note = __( 'Your comment is awaiting moderation. This is a preview; your comment will be visible after it has been approved.', 'iw26' );
		}

		$author_name = get_comment_author( $comment );
		$author_url  = get_comment_author_url( $comment );
		$show_link   = $author_url && ( '0' !== $comment->comment_approved || $show_pending_links );
		?>
		<<?php echo tag_escape( $tag ); ?> id="comment-<?php comment_ID(); ?>" <?php comment_class( $this->has_children ? 'parent' : '', $comment ); ?>>
			<article id="div-comment-<?php comment_ID(); ?>" class="comment-body h-cite p-comment">
				<footer class="comment-meta">
					<div class="comment-author vcard p-author h-card">
						<?php
						if ( 0 !== (int) $args['avatar_size'] ) {
							echo get_avatar( $comment, $args['avatar_size'] ); // Avatars get u-photo from iw26_get_avatar_data().
						}
						if ( $show_link ) {
							$author = sprintf( '<a href="%1$s" class="url u-url p-name" rel="ugc external nofollow">%2$s</a>', esc_url( $author_url ), esc_html( $author_name ) );
						} else {
							$author = sprintf( '<span class="p-name">%s</span>', esc_html( $author_name ) );
						}
						printf(
							/* translators: %s: Comment author link. */
							wp_kses_post( __( '%s <span class="says">says:</span>', 'iw26' ) ),
							sprintf( '<b class="fn">%s</b>', $author ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
						);
						?>
					</div><!-- .comment-author -->

					<div class="comment-metadata">
						<?php
						printf(
							'<a class="u-url" href="%1$s"><time class="dt-published" datetime="%2$s">%3$s</time></a>',
							esc_url( get_comment_link( $comment, $args ) ),
							esc_attr( get_comment_time( DATE_W3C, false, true, $comment ) ),
							esc_html(
								sprintf(
									/* translators: 1: Comment date, 2: Comment time. */
									__( '%1$s at %2$s', 'iw26' ),
									get_comment_date( '', $comment ),
									get_comment_time( '', false, true, $comment )
								)
							)
						);
						edit_comment_link( __( 'Edit', 'iw26' ), ' <span class="edit-link">', '</span>' );
						?>
					</div><!-- .comment-metadata -->

					<?php if ( '0' === $comment->comment_approved ) : ?>
					<em class="comment-awaiting-moderation"><?php echo esc_html( $moderation_note ); ?></em>
					<?php endif; ?>
				</footer><!-- .comment-meta -->

				<div class="comment-content e-content p-name">
					<?php comment_text( $comment ); ?>
				</div><!-- .comment-content -->

				<?php
				if ( '1' === $comment->comment_approved || $show_pending_links ) {
					comment_reply_link(
						array_merge(
							$args,
							array(
								'add_below' => 'div-comment',
								'depth'     => $depth,
								'max_depth' => $args['max_depth'],
								'before'    => '<div class="reply">',
								'after'     => '</div>',
							)
						)
					);
				}
				?>
			</article><!-- .comment-body -->
		<?php
	}
}
