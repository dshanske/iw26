<?php
/**
 * Tests for the Syndication Links integration.
 *
 * @package IW26
 */

/**
 * Tests iw26_get_syndication_links() and the theme support declaration.
 */
class Test_IW26_Syndication_Links extends WP_UnitTestCase {

	/**
	 * The theme places the post links; the plugin keeps adding the comment links.
	 */
	public function test_theme_support() {
		$this->assertSame( array( array( 'content' ) ), get_theme_support( 'syndication-links' ) );
	}

	/**
	 * Without the plugin there are no links.
	 */
	public function test_without_plugin() {
		if ( function_exists( 'get_post_syndication_links' ) ) {
			$this->markTestSkipped( 'Syndication Links is active.' );
		}
		$this->assertSame( '', iw26_get_syndication_links( self::factory()->post->create() ) );
	}

	/**
	 * Creates a post syndicated to one URL.
	 *
	 * @return int Post ID.
	 */
	private function create_syndicated_post() {
		$post_id = self::factory()->post->create( array( 'post_content' => 'Hello' ) );
		update_post_meta( $post_id, 'mf2_syndication', array( 'https://social.example/@me/1' ) );
		return $post_id;
	}

	/**
	 * The plugin leaves post content to the theme and still handles comments.
	 *
	 * @group plugins
	 */
	public function test_plugin_respects_theme_support() {
		$this->assertTrue( Syn_Config::theme_handles( 'content' ) );
		$this->assertFalse( Syn_Config::theme_handles( 'comments' ) );
		$this->assertFalse( Syn_Config::auto_display( 'content' ) );
	}

	/**
	 * The links are u-syndication.
	 *
	 * @group plugins
	 */
	public function test_links() {
		$post_id = $this->create_syndicated_post();
		$this->go_to( get_permalink( $post_id ) );
		$html = iw26_get_syndication_links( $post_id );
		$this->assertStringContainsString( 'u-syndication', $html );
		$this->assertStringContainsString( 'https://social.example/@me/1', $html );
	}

	/**
	 * The plugin doesn't add the links to the content as well.
	 *
	 * @group plugins
	 */
	public function test_links_not_in_content() {
		$post_id = $this->create_syndicated_post();
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$this->assertStringNotContainsString( 'https://social.example/@me/1', apply_filters( 'the_content', get_the_content() ) );
	}

	/**
	 * The entry footer shows the links once.
	 *
	 * @group plugins
	 */
	public function test_entry_meta_shows_links_once() {
		$post_id = $this->create_syndicated_post();
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		ob_start();
		iw26_entry_meta();
		$this->assertSame( 1, substr_count( ob_get_clean(), 'href="https://social.example/@me/1"' ) );
	}
}
