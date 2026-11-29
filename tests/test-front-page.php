<?php
/**
 * Tests for the front page's list of recent posts.
 *
 * @package IW26
 */

/**
 * Tests template-parts/content-summary.php and front-page.php.
 */
class Test_IW26_Front_Page extends WP_UnitTestCase {

	/**
	 * Renders the summary template for a post, in the loop of the front page.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function render_summary( $post_id ) {
		$this->go_to( home_url( '/' ) );
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		get_template_part( 'template-parts/content-summary', iw26_get_content_template_name() );
		return ob_get_clean();
	}

	/**
	 * Each post is a list item that is the h-entry, not an article around a list item.
	 */
	public function test_summary_is_h_entry_list_item() {
		$html = $this->render_summary( self::factory()->post->create( array( 'post_title' => 'Hello' ) ) );
		$this->assertMatchesRegularExpression( '/^\s*<li id="post-\d+" class="kind-titles [^"]*h-entry/', $html );
		$this->assertStringNotContainsString( '<article', $html );
		$this->assertStringContainsString( 'dt-published', $html );
		$this->assertStringContainsString( 'u-url', $html );
	}

	/**
	 * Without Post Kinds, titled posts link their title as p-name; untitled posts show their content without p-name.
	 */
	public function test_summary_without_post_kinds() {
		if ( function_exists( 'kind_get_the_link' ) ) {
			$this->markTestSkipped( 'Post Kinds renders the link.' );
		}
		$titled = $this->render_summary( self::factory()->post->create( array( 'post_title' => 'Hello & welcome' ) ) );
		$this->assertStringContainsString( 'class="u-url p-name"', $titled );
		$this->assertStringContainsString( '>Hello &amp; welcome</a>', $titled );

		$untitled = $this->render_summary(
			self::factory()->post->create(
				array(
					'post_title'   => '',
					'post_excerpt' => '',
					'post_content' => 'Just a note',
				)
			)
		);
		$this->assertStringContainsString( 'class="u-url"', $untitled );
		$this->assertStringContainsString( '>Just a note</a>', $untitled );
	}

	/**
	 * The heading is outside the list, so the list holds only list items.
	 */
	public function test_front_page_list_structure() {
		self::factory()->post->create_many( 2 );
		$this->go_to( home_url( '/' ) );
		$GLOBALS['wp_stylesheet_path'] = get_stylesheet_directory();
		$GLOBALS['wp_template_path']   = get_template_directory();
		remove_all_actions( 'wp_footer' );
		ob_start();
		load_template( get_template_directory() . '/front-page.php', false );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '#<h2 class="front-page-list-title">[^<]+</h2>\s*<ul class="front-page-list">\s*<li #', $html );
	}
}
