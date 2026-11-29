<?php
/**
 * Tests that the theme is set up for ClassicPress first, and still for WordPress.
 *
 * @package IW26
 */

/**
 * Tests theme supports, removed block editor features, headers and the footer.
 */
class Test_IW26_ClassicPress extends WP_UnitTestCase {

	/**
	 * HTML5 is declared on WordPress 6.3 and later only; ClassicPress always uses it.
	 */
	public function test_html5_support() {
		remove_theme_support( 'html5' );
		iw26_add_html5_support();
		if ( function_exists( 'classicpress_version' ) ) {
			$this->assertTrue( version_compare( get_bloginfo( 'version' ), '6.3', '<' ), 'ClassicPress reports a 6.2 version.' );
			$this->assertTrue( current_theme_supports( 'html5', 'comment-list' ), 'ClassicPress always uses HTML5.' );
		} else {
			$support = get_theme_support( 'html5' );
			$this->assertContains( 'comment-list', $support[0] );
			$this->assertContains( 'navigation-widgets', $support[0] );
		}
	}

	/**
	 * Block editor features are not declared.
	 */
	public function test_no_block_editor_supports() {
		foreach ( array( 'wp-block-styles', 'editor-styles', 'editor-color-palette', 'custom-line-height', 'responsive-embeds' ) as $feature ) {
			$this->assertFalse( current_theme_supports( $feature ), $feature );
		}
		$this->assertFalse( has_action( 'enqueue_block_editor_assets', 'iw26_block_editor_styles' ) );
	}

	/**
	 * The Twenty Sixteen block patterns are not registered.
	 */
	public function test_no_block_patterns() {
		if ( ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
			$this->markTestSkipped( 'No block patterns on this platform.' );
		}
		$this->assertFalse( WP_Block_Patterns_Registry::get_instance()->is_registered( 'twentysixteen/large-heading-short-description' ) );
	}

	/**
	 * The front end loads the theme stylesheet and no block stylesheet.
	 */
	public function test_stylesheets() {
		iw26_scripts();
		$this->assertTrue( wp_style_is( 'iw26-style', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'iw26-block-style', 'registered' ) );
	}

	/**
	 * The style.css headers declare the supported versions.
	 */
	public function test_headers() {
		$headers = get_file_data(
			get_template_directory() . '/style.css',
			array(
				'requires_cp' => 'Requires CP',
				'requires_wp' => 'Requires at least',
				'requires'    => 'Requires PHP',
				'description' => 'Description',
				'text_domain' => 'Text Domain',
			)
		);
		$this->assertSame( '2.7', $headers['requires_cp'] );
		$this->assertSame( '6.2', $headers['requires_wp'], 'ClassicPress reports 6.2.x, so the minimum must not be higher.' );
		$this->assertSame( '7.4', $headers['requires'] );
		$this->assertLessThan( 140, strlen( $headers['description'] ) );
		$this->assertSame( 'iw26', $headers['text_domain'] );
	}

	/**
	 * The footer has no "Proudly powered by" credit.
	 */
	public function test_footer_has_no_credit() {
		remove_all_actions( 'wp_footer' ); // Core's own footer callbacks aren't under test.
		ob_start();
		load_template( get_template_directory() . '/footer.php', false );
		$footer = ob_get_clean();
		$this->assertStringNotContainsString( 'Proudly powered by', $footer );
		$this->assertStringNotContainsString( 'wordpress.org', $footer );
		$this->assertStringContainsString( 'class="site-title"', $footer );
	}
}
