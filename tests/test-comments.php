<?php
/**
 * Tests for the comment walker and Webmention plugin integration.
 *
 * @package IW26
 */

/**
 * Tests IW26_Comment_Walker and iw26_list_comments_args().
 */
class Test_IW26_Comments extends WP_UnitTestCase {

	/**
	 * Post the comments belong to.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Creates a post and turns avatars on.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'show_avatars', 1 );
		$this->post_id = self::factory()->post->create();
	}

	/**
	 * Renders the post's approved comments with the theme's arguments.
	 *
	 * @param array $args Optional. Extra wp_list_comments() arguments.
	 * @return string
	 */
	private function render_comments( $args = array() ) {
		$this->go_to( get_permalink( $this->post_id ) );
		$comments = get_comments(
			array(
				'post_id' => $this->post_id,
				'status'  => 'all',
			)
		);
		return wp_list_comments(
			array_merge(
				array(
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 42,
					'echo'        => false,
				),
				$args
			),
			$comments
		);
	}

	/**
	 * The theme's walker replaces any other walker.
	 */
	public function test_list_comments_args_sets_walker() {
		$args = iw26_list_comments_args(
			array(
				'walker' => new Walker_Comment(),
				'format' => 'xhtml',
			)
		);
		$this->assertInstanceOf( IW26_Comment_Walker::class, $args['walker'] );
		$this->assertSame( 'html5', $args['format'] );
		$this->assertSame( 10, has_filter( 'wp_list_comments_args', 'iw26_list_comments_args' ) );
	}

	/**
	 * Comments are h-cite p-comment with an author h-card, permalink, date and content.
	 */
	public function test_comment_markup() {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'      => $this->post_id,
				'comment_author'       => 'Jo & Co',
				'comment_author_url'   => 'https://jo.example/',
				'comment_author_email' => 'jo@example.com',
				'comment_content'      => 'Nice post',
				'comment_date'         => '2020-05-04 10:00:00',
			)
		);
		$html       = $this->render_comments();

		$this->assertStringContainsString( 'class="comment-body h-cite p-comment"', $html );
		$this->assertStringContainsString( 'class="comment-author vcard p-author h-card"', $html );
		$this->assertStringContainsString( '<a href="https://jo.example/" class="url u-url p-name" rel="ugc external nofollow">Jo &amp; Co</a>', $html );
		$this->assertStringContainsString( 'u-photo', $html );
		$this->assertStringContainsString( '<a class="u-url" href="' . esc_url( get_comment_link( $comment_id ) ) . '">', $html );
		$this->assertMatchesRegularExpression( '/<time class="dt-published" datetime="2020-05-04T10:00:00[+-]\d\d:\d\d">/', $html );
		$this->assertStringContainsString( 'class="comment-content e-content p-name"', $html );
		$this->assertStringContainsString( 'Nice post', $html );
	}

	/**
	 * Authors without a URL are named without a link.
	 */
	public function test_comment_author_without_url() {
		self::factory()->comment->create(
			array(
				'comment_post_ID'    => $this->post_id,
				'comment_author'     => 'Anonymous',
				'comment_author_url' => '',
			)
		);
		$this->assertStringContainsString( '<b class="fn"><span class="p-name">Anonymous</span></b>', $this->render_comments() );
	}

	/**
	 * Comments awaiting moderation show the note and no author link.
	 */
	public function test_comment_awaiting_moderation() {
		self::factory()->comment->create(
			array(
				'comment_post_ID'    => $this->post_id,
				'comment_author'     => 'Pending',
				'comment_author_url' => 'https://pending.example/',
				'comment_approved'   => '0',
			)
		);
		$html = $this->render_comments();
		$this->assertStringContainsString( 'comment-awaiting-moderation', $html );
		$this->assertStringNotContainsString( 'https://pending.example/', $html );
	}

	/**
	 * Without the Webmention plugin, webmentions get the theme's markup too.
	 */
	public function test_webmention_without_plugin() {
		if ( class_exists( '\Webmention\Comment_Walker' ) ) {
			$this->markTestSkipped( 'The Webmention plugin renders webmentions.' );
		}
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $this->post_id ) );
		update_comment_meta( $comment_id, 'protocol', 'webmention' );
		$this->assertStringContainsString( 'class="comment-body h-cite p-comment"', $this->render_comments() );
	}

	/**
	 * With the Webmention plugin, the theme's walker extends the plugin's.
	 *
	 * @group plugins
	 */
	public function test_walker_extends_webmention_walker() {
		$this->assertTrue( is_subclass_of( IW26_Comment_Walker::class, '\Webmention\Comment_Walker' ) );
	}

	/**
	 * With the Webmention plugin, webmentions use its markup, with the source site cited.
	 *
	 * @group plugins
	 */
	public function test_webmention_uses_plugin_markup() {
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'    => $this->post_id,
				'comment_author'     => 'Remote',
				'comment_author_url' => 'https://remote.example/',
				'comment_type'       => 'comment',
			)
		);
		update_comment_meta( $comment_id, 'protocol', 'webmention' );
		update_comment_meta( $comment_id, 'webmention_source_url', 'https://remote.example/reply' );
		$html = $this->render_comments();
		$this->assertStringContainsString( 'class="comment-body h-cite p-comment"', $html );
		$this->assertStringContainsString( '<cite><a href="https://remote.example/reply">remote.example</a></cite>', $html );
	}

	/**
	 * The count is the number of approved comments.
	 */
	public function test_comments_count() {
		self::factory()->comment->create_post_comments( $this->post_id, 2 );
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_approved' => '0',
			)
		);
		$this->assertSame( 2, iw26_get_comments_count( $this->post_id ) );
	}

	/**
	 * Missing posts have no comments.
	 */
	public function test_comments_count_missing_post() {
		$this->assertSame( 0, iw26_get_comments_count( PHP_INT_MAX ) );
	}

	/**
	 * Reactions shown separately as facepiles are left out of the count.
	 *
	 * @group plugins
	 */
	public function test_comments_count_leaves_out_separated_reactions() {
		add_filter( 'separate_webmentions_from_comments', '__return_true' );
		self::factory()->comment->create( array( 'comment_post_ID' => $this->post_id ) );
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $this->post_id,
				'comment_type'    => 'like',
			)
		);
		$this->assertSame( 2, (int) get_comments_number( $this->post_id ) );
		$this->assertSame( 1, iw26_get_comments_count( $this->post_id ) );
	}

	/**
	 * A single comment gets the "One response" heading.
	 */
	public function test_comments_template_one_response() {
		self::factory()->comment->create( array( 'comment_post_ID' => $this->post_id ) );
		$this->go_to( get_permalink( $this->post_id ) );
		the_post();
		// WordPress reads the stylesheet path from a global that the test framework resets.
		$GLOBALS['wp_stylesheet_path'] = get_stylesheet_directory();
		ob_start();
		comments_template();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'One response', $html );
	}
}
