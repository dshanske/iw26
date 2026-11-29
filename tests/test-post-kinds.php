<?php
/**
 * Tests for the Post Kinds integration, titles and featured images.
 *
 * @package IW26
 */

/**
 * Tests the kind helpers, iw26_post_has_title() and iw26_content_has_thumbnail().
 */
class Test_IW26_Post_Kinds extends WP_UnitTestCase {

	/**
	 * Creates a post with a kind.
	 *
	 * @param string $kind Kind slug.
	 * @param array  $args Optional. Post arguments.
	 * @return int Post ID.
	 */
	private function create_kind_post( $kind, $args = array() ) {
		$post_id = self::factory()->post->create( $args );
		wp_set_object_terms( $post_id, $kind, 'kind' );
		return $post_id;
	}

	/**
	 * Without Post Kinds, the template follows the post format and every titled post shows its title.
	 */
	public function test_without_plugin() {
		if ( function_exists( 'get_post_kind_slug' ) ) {
			$this->markTestSkipped( 'Post Kinds is active.' );
		}
		$post_id = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$this->assertSame( '', iw26_get_post_kind_slug( $post_id ) );
		$this->assertSame( '', iw26_get_content_template_name( $post_id ) );
		set_post_format( $post_id, 'aside' );
		$this->assertSame( 'aside', iw26_get_content_template_name( $post_id ) );
		$this->assertTrue( iw26_post_has_title( $post_id ) );
		$this->assertSame( '', iw26_get_post_kind_label( $post_id ) );
	}

	/**
	 * Posts without a title never show one.
	 */
	public function test_untitled_post_has_no_title() {
		$this->assertFalse( iw26_post_has_title( self::factory()->post->create( array( 'post_title' => '' ) ) ) );
		$this->assertFalse( iw26_post_has_title( PHP_INT_MAX ) );
	}

	/**
	 * The content template is named after the kind's slug, not its translated name.
	 *
	 * @group plugins
	 */
	public function test_content_template_name_is_kind_slug() {
		$post_id = $this->create_kind_post( 'listen' );
		$this->assertSame( 'listen', iw26_get_post_kind_slug( $post_id ) );
		$this->assertSame( 'listen', iw26_get_content_template_name( $post_id ) );
	}

	/**
	 * Only kinds with a name property show their title.
	 *
	 * @group plugins
	 */
	public function test_titles_by_kind() {
		$this->assertTrue( iw26_post_has_title( $this->create_kind_post( 'article', array( 'post_title' => 'An article' ) ) ) );
		$this->assertTrue( iw26_post_has_title( $this->create_kind_post( 'event', array( 'post_title' => 'An event' ) ) ) );
		$this->assertFalse( iw26_post_has_title( $this->create_kind_post( 'note', array( 'post_title' => 'A note title' ) ) ) );
		$this->assertFalse( iw26_post_has_title( $this->create_kind_post( 'like', array( 'post_title' => 'A like' ) ) ) );
	}

	/**
	 * The kind label links to the kind archive and names the kind.
	 *
	 * @group plugins
	 */
	public function test_kind_label() {
		$label = iw26_get_post_kind_label( $this->create_kind_post( 'note' ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_post_kind_link( 'note' ) ) . '"', $label );
		$this->assertStringContainsString( 'svg', $label );
		$this->assertMatchesRegularExpression( '#</span> ' . preg_quote( esc_html( get_post_kind_string( 'note' ) ), '#' ) . '</a>#', $label );
		$this->assertNotSame( '', get_post_kind_string( 'note' ) );
	}

	/**
	 * Notes in a list have no p-name; articles do.
	 *
	 * @group plugins
	 */
	public function test_list_template_titles() {
		$note    = $this->create_kind_post( 'note', array( 'post_title' => 'Note title' ) );
		$article = $this->create_kind_post( 'article', array( 'post_title' => 'Article title' ) );
		$this->assertStringNotContainsString( 'p-name', $this->render_list_item( $note ) );
		$this->assertStringContainsString( 'class="entry-title p-name"', $this->render_list_item( $article ) );
	}

	/**
	 * Renders a post with the list template.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function render_list_item( $post_id ) {
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		get_template_part( 'template-parts/content', iw26_get_content_template_name() );
		return ob_get_clean();
	}

	/**
	 * A post without content shows its excerpt as the p-summary (#2).
	 */
	public function test_excerpt_shown_without_content() {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '',
				'post_excerpt' => 'Just a summary',
			)
		);
		$html    = $this->render_list_item( $post_id );
		$this->assertStringContainsString( 'p-summary', $html );
		$this->assertStringContainsString( 'Just a summary', $html );
	}

	/**
	 * Creates a post whose featured image is canola.jpg.
	 *
	 * @param string $content Post content; %id% and %url% are replaced.
	 * @return int Post ID.
	 */
	private function create_post_with_thumbnail( $content ) {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$content       = str_replace( array( '%id%', '%url%' ), array( $attachment_id, wp_get_attachment_url( $attachment_id ) ), $content );
		$post_id       = self::factory()->post->create( array( 'post_content' => $content ) );
		set_post_thumbnail( $post_id, $attachment_id );
		return $post_id;
	}

	/**
	 * An image block or classic image of the featured image counts (#7).
	 */
	public function test_content_has_thumbnail_by_class() {
		$this->assertTrue( iw26_content_has_thumbnail( $this->create_post_with_thumbnail( '<img class="wp-image-%id%" src="x.jpg" />' ) ) );
	}

	/**
	 * The featured image's file, or a resized copy, counts too.
	 */
	public function test_content_has_thumbnail_by_file() {
		$this->assertTrue( iw26_content_has_thumbnail( $this->create_post_with_thumbnail( '<img src="%url%" />' ) ) );
		$post_id = $this->create_post_with_thumbnail( '' );
		$info    = pathinfo( get_attached_file( get_post_thumbnail_id( $post_id ) ) );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<img src="https://example.org/' . $info['filename'] . '-300x225.' . $info['extension'] . '" />',
			)
		);
		$this->assertTrue( iw26_content_has_thumbnail( $post_id ) );
	}

	/**
	 * Other images, and posts without a featured image, don't count.
	 */
	public function test_content_has_thumbnail_false() {
		$this->assertFalse( iw26_content_has_thumbnail( $this->create_post_with_thumbnail( '<img class="wp-image-999999" src="other.jpg" />' ) ) );
		$this->assertFalse( iw26_content_has_thumbnail( self::factory()->post->create( array( 'post_content' => '<img src="canola.jpg" />' ) ) ) );
	}

	/**
	 * The featured image isn't shown again above content that contains it.
	 */
	public function test_post_thumbnail_not_duplicated() {
		$post_id = $this->create_post_with_thumbnail( '<img class="wp-image-%id%" src="x.jpg" />' );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		iw26_post_thumbnail();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Elsewhere, such as meta descriptions, the excerpt stays plain.
	 */
	public function test_get_the_excerpt_stays_plain() {
		$post_id = self::factory()->post->create( array( 'post_excerpt' => 'Plain summary' ) );
		$this->assertSame( 'Plain summary', get_the_excerpt( $post_id ) );
	}

	/**
	 * With Post Kinds, the excerpt is still a p-summary, wrapped once, after the kind's display.
	 *
	 * @group plugins
	 */
	public function test_excerpt_with_post_kinds() {
		$post_id = $this->create_kind_post( 'note', array( 'post_excerpt' => 'Kind summary' ) );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		the_excerpt();
		$html = ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'p-summary' ) );
		$this->assertStringContainsString( '<div class="entry-summary p-summary">Kind summary</div>', $html );
	}
}
