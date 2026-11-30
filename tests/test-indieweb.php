<?php
/**
 * Tests for the h-card helpers and IndieWeb plugin integration.
 *
 * @package IW26
 */

/**
 * Tests iw26_get_representative_author_id(), iw26_get_author_hcard() and the post byline.
 */
class Test_IW26_IndieWeb extends WP_UnitTestCase {

	/**
	 * Clears the IndieWeb plugin's author options.
	 */
	public function set_up() {
		parent::set_up();
		// The IndieWeb plugin turns single-author mode on by default; tests opt in explicitly.
		update_option( 'iw_single_author', 0 );
		delete_option( 'iw_default_author' );
		update_option( 'show_avatars', 1 );
	}

	/**
	 * The default author is used in single-author mode.
	 */
	public function test_representative_author_single_author_mode() {
		$user_id = self::factory()->user->create();
		update_option( 'iw_single_author', 1 );
		update_option( 'iw_default_author', $user_id );
		$this->assertSame( $user_id, iw26_get_representative_author_id() );
	}

	/**
	 * A single-author site uses its only author.
	 */
	public function test_representative_author_single_author_site() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $user_id ) );
		$this->assertSame( $user_id, iw26_get_representative_author_id() );
	}

	/**
	 * A multi-author site without a default author has none.
	 */
	public function test_representative_author_multi_author_site() {
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create( array( 'role' => 'author' ) ) ) );
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create( array( 'role' => 'author' ) ) ) );
		wp_cache_delete( 'is_multi_author', 'posts' );
		$this->assertSame( 0, iw26_get_representative_author_id() );
	}

	/**
	 * Posts without an author don't make a site multi-author.
	 */
	public function test_representative_author_ignores_posts_without_author() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $user_id ) );
		self::factory()->post->create( array( 'post_author' => 0 ) );
		$this->assertSame( $user_id, iw26_get_representative_author_id() );
	}

	/**
	 * Unknown users have no h-card.
	 */
	public function test_hcard_unknown_user() {
		$this->assertSame( '', iw26_get_author_hcard( 0 ) );
		$this->assertSame( '', iw26_get_author_hcard( PHP_INT_MAX ) );
	}

	/**
	 * Without the IndieWeb plugin, the theme's biography is an h-card with name, URL and photo.
	 */
	public function test_hcard_fallback_biography() {
		if ( class_exists( '\Indieweb\Hcard\User' ) ) {
			$this->markTestSkipped( 'The IndieWeb plugin renders the h-card.' );
		}
		$user_id = self::factory()->user->create(
			array(
				'display_name' => 'Jo & "Co"',
				'description'  => 'About Jo',
			)
		);
		$hcard   = iw26_get_author_hcard( $user_id );
		$this->assertStringContainsString( 'class="p-author h-card author-info"', $hcard );
		$this->assertStringContainsString( 'class="p-name u-url author-link" href="' . esc_url( get_author_posts_url( $user_id ) ) . '"', $hcard );
		$this->assertStringContainsString( '>Jo &amp; &quot;Co&quot;</a>', $hcard );
		$this->assertStringContainsString( 'u-photo', $hcard );
		$this->assertStringContainsString( '<p class="author-bio p-note">', $hcard );
	}

	/**
	 * With the IndieWeb plugin, its h-card template is used.
	 *
	 * @group plugins
	 */
	public function test_hcard_indieweb_plugin() {
		$this->assertTrue( class_exists( '\Indieweb\Hcard\User' ), 'The IndieWeb plugin is not loaded.' );
		$user_id = self::factory()->user->create( array( 'display_name' => 'Jo Example' ) );
		$hcard   = iw26_get_author_hcard( $user_id, array( 'me' => false ) );
		$this->assertStringContainsString( 'hcard-display h-card', $hcard );
		$this->assertStringContainsString( 'class="hcard-name p-name n">Jo Example</p>', $hcard );
	}

	/**
	 * Posts name their author as a p-author h-card, on archives and single posts.
	 */
	public function test_entry_meta_byline_on_single_post() {
		$user_id = self::factory()->user->create( array( 'display_name' => 'Jo Example' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		iw26_entry_meta();
		$meta = ob_get_clean();
		$this->assertStringContainsString( '<span class="author p-author vcard h-card">', $meta );
		$this->assertStringContainsString( '>Jo Example</a>', $meta );
	}

	/**
	 * A post's own author, when it is a real user.
	 */
	public function test_post_author_id() {
		$user_id = self::factory()->user->create();
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		$this->assertSame( $user_id, iw26_get_post_author_id( $post_id ) );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$this->assertSame( $user_id, iw26_get_post_author_id() );
		$this->assertSame( 0, iw26_get_post_author_id( PHP_INT_MAX ) );
	}

	/**
	 * Posts without an author belong to the site's single author.
	 */
	public function test_post_author_id_falls_back_to_single_author() {
		$user_id  = self::factory()->user->create( array( 'display_name' => 'Jo Example' ) );
		$orphan   = self::factory()->post->create( array( 'post_author' => 0 ) );
		$missing  = self::factory()->post->create( array( 'post_author' => PHP_INT_MAX ) );
		$authored = self::factory()->post->create( array( 'post_author' => $user_id ) );
		$this->assertSame( $user_id, iw26_get_post_author_id( $orphan ) );
		$this->assertSame( $user_id, iw26_get_post_author_id( $missing ), 'An author who no longer exists.' );

		$this->go_to( get_permalink( $orphan ) );
		the_post();
		ob_start();
		iw26_entry_meta();
		$meta = ob_get_clean();
		$this->assertStringContainsString( '<span class="author p-author vcard h-card">', $meta );
		$this->assertStringContainsString( 'href="' . esc_url( get_author_posts_url( $user_id ) ) . '">Jo Example</a>', $meta );
	}

	/**
	 * The IndieWeb plugin's single-author mode names its default author.
	 */
	public function test_post_author_id_single_author_mode() {
		$default = self::factory()->user->create();
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		update_option( 'iw_single_author', 1 );
		update_option( 'iw_default_author', $default );
		$this->assertSame( $default, iw26_get_post_author_id( self::factory()->post->create( array( 'post_author' => 0 ) ) ) );
	}

	/**
	 * With several authors, a post without one stays without one.
	 */
	public function test_post_author_id_unknown_with_several_authors() {
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		$this->assertSame( 0, iw26_get_post_author_id( self::factory()->post->create( array( 'post_author' => 0 ) ) ) );
	}

	/**
	 * Posts without an author have no byline, rather than an empty h-card.
	 */
	public function test_entry_meta_no_byline_without_author() {
		$post_id = self::factory()->post->create( array( 'post_author' => 0 ) );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		iw26_entry_meta();
		$this->assertStringNotContainsString( 'p-author', ob_get_clean() );
	}

	/**
	 * Single posts have no author card after the content; the byline in the post details
	 * carries the author's h-card.
	 */
	public function test_single_post_has_no_author_card() {
		$user_id = self::factory()->user->create( array( 'display_name' => 'Jo Example' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $user_id,
				'post_content' => 'Post text.',
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		get_template_part( 'template-parts/content', 'single' );
		$html    = ob_get_clean();
		$content = substr( $html, strpos( $html, '<div class="content">' ), strpos( $html, '<!-- .content -->' ) - strpos( $html, '<div class="content">' ) );
		$this->assertStringNotContainsString( 'h-card', $content );
		$this->assertStringNotContainsString( 'author-info', $html );
		$this->assertMatchesRegularExpression( '/class="byline"><span class="screen-reader-text">[^<]*<\/span><span class="author p-author vcard h-card">/', $html );
		$this->assertSame( 1, substr_count( $html, 'Jo Example' ) );
	}

	/**
	 * Only sites with several authors get group-blog, which shows each post's author.
	 */
	public function test_group_blog_only_with_several_authors() {
		$first = self::factory()->user->create();
		self::factory()->post->create( array( 'post_author' => $first ) );
		$this->go_to( home_url( '/' ) );
		$this->assertNotContains( 'group-blog', iw26_body_classes( array() ), 'One author.' );

		// Micropub posts without an author don't make a second author.
		self::factory()->post->create( array( 'post_author' => 0 ) );
		$this->assertNotContains( 'group-blog', iw26_body_classes( array() ), 'A post without an author.' );

		self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		$this->assertContains( 'group-blog', iw26_body_classes( array() ), 'Two authors.' );

		// The IndieWeb plugin's single-author mode.
		update_option( 'iw_single_author', 1 );
		update_option( 'iw_default_author', $first );
		$this->assertNotContains( 'group-blog', iw26_body_classes( array() ), 'Single-author mode.' );
	}

	/**
	 * With no address, phone or key, the plugin's h-card has no empty list items (#3).
	 *
	 * @group plugins
	 */
	public function test_hcard_has_no_empty_list_items() {
		$hcard = iw26_get_author_hcard( self::factory()->user->create(), array( 'me' => false ) );
		$this->assertDoesNotMatchRegularExpression( '#<li[^>]*>\s*</li>#', $hcard );
	}

	/**
	 * The theme hides the h-card's property list when it is empty.
	 */
	public function test_empty_hcard_property_list_is_hidden() {
		$this->assertStringContainsString( '.hcard-properties:empty{display:none}', file_get_contents( get_template_directory() . '/css/default.min.css' ) );
	}
}
