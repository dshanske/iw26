<?php
/**
 * Tests for helper functions in functions.php.
 *
 * @package IW26
 */

/**
 * Tests the helpers and filters defined in functions.php.
 */
class Test_IW26_Functions extends WP_UnitTestCase {

	/**
	 * Data for test_hex2rgb().
	 *
	 * @return array
	 */
	public function data_hex2rgb() {
		return array(
			'six digits with hash' => array(
				'#1a2b3c',
				array(
					'red'   => 26,
					'green' => 43,
					'blue'  => 60,
				),
			),
			'six digits'           => array(
				'ffffff',
				array(
					'red'   => 255,
					'green' => 255,
					'blue'  => 255,
				),
			),
			'three digits'         => array(
				'#f0a',
				array(
					'red'   => 255,
					'green' => 0,
					'blue'  => 170,
				),
			),
			'invalid length'       => array( '#abcd', array() ),
			'empty'                => array( '', array() ),
		);
	}

	/**
	 * Converts hex colours to RGB arrays.
	 *
	 * @dataProvider data_hex2rgb
	 *
	 * @param string $hex      Input colour.
	 * @param array  $expected Expected RGB array.
	 */
	public function test_hex2rgb( $hex, $expected ) {
		$this->assertSame( $expected, iw26_hex2rgb( $hex ) );
	}

	/**
	 * Large content images get the full-width sizes value.
	 */
	public function test_content_image_sizes_attr_large() {
		$this->assertSame(
			'(max-width: 709px) 85vw, (max-width: 909px) 67vw, (max-width: 1362px) 62vw, 840px',
			iw26_content_image_sizes_attr( '', array( 1000, 800 ) )
		);
	}

	/**
	 * Medium images in posts get the 600px sizes value.
	 */
	public function test_content_image_sizes_attr_medium_post() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame(
			'(max-width: 709px) 85vw, (max-width: 909px) 67vw, (max-width: 984px) 61vw, (max-width: 1362px) 45vw, 600px',
			iw26_content_image_sizes_attr( '', array( 700, 500 ) )
		);
	}

	/**
	 * Small images use their own width.
	 */
	public function test_content_image_sizes_attr_small() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame( '(max-width: 300px) 85vw, 300px', iw26_content_image_sizes_attr( '', array( 300, 200 ) ) );
	}

	/**
	 * Images under 840px on pages use their own width.
	 */
	public function test_content_image_sizes_attr_page() {
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );
		$this->assertSame( '(max-width: 700px) 85vw, 700px', iw26_content_image_sizes_attr( '', array( 700, 500 ) ) );
	}

	/**
	 * Post thumbnails get sizes and the u-featured class.
	 */
	public function test_post_thumbnail_sizes_attr() {
		$attr = iw26_post_thumbnail_sizes_attr( array(), 0, 'post-thumbnail' );
		$this->assertSame( 'u-featured', $attr['class'] );
		$this->assertArrayHasKey( 'sizes', $attr );
	}

	/**
	 * Other image sizes are left alone.
	 */
	public function test_post_thumbnail_sizes_attr_other_size() {
		$attr = array( 'class' => 'original' );
		$this->assertSame( $attr, iw26_post_thumbnail_sizes_attr( $attr, 0, 'thumbnail' ) );
	}

	/**
	 * Tag cloud tags all use the same size.
	 */
	public function test_widget_tag_cloud_args() {
		$args = iw26_widget_tag_cloud_args( array( 'largest' => 22 ) );
		$this->assertSame( 1, $args['largest'] );
		$this->assertSame( 1, $args['smallest'] );
		$this->assertSame( 'em', $args['unit'] );
	}

	/**
	 * No preconnect hint is added when the fonts stylesheet isn't queued.
	 */
	public function test_resource_hints_without_fonts() {
		$this->assertSame( array(), iw26_resource_hints( array(), 'preconnect' ) );
	}

	/**
	 * A preconnect hint is added when the fonts stylesheet is queued.
	 */
	public function test_resource_hints_with_fonts() {
		wp_enqueue_style( 'iw26-fonts', 'https://fonts.googleapis.com/css' );
		$urls = iw26_resource_hints( array(), 'preconnect' );
		wp_dequeue_style( 'iw26-fonts' );
		$this->assertSame( 'https://fonts.gstatic.com', $urls[0]['href'] );
	}

	/**
	 * The template is unchanged on the first page of the front page.
	 */
	public function test_front_paged_first_page() {
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'front-page.php', iw26_front_paged( 'front-page.php' ) );
	}

	/**
	 * Later pages of the front page use index.php instead of front-page.php.
	 */
	public function test_front_paged_later_page() {
		self::factory()->post->create_many( 15 );
		$this->go_to( add_query_arg( 'paged', 2, home_url( '/' ) ) );
		$this->assertSame( get_template_directory() . '/index.php', iw26_front_paged( 'front-page.php' ) );
	}

	/**
	 * Theme assets are versioned by their modification time, so the URL changes with the file.
	 */
	public function test_asset_version_is_file_time() {
		$this->assertSame( (string) filemtime( get_theme_file_path( 'css/default.min.css' ) ), iw26_asset_version( 'css/default.min.css' ) );
		$this->assertSame( (string) wp_get_theme()->get( 'Version' ), iw26_asset_version( 'css/no-such-file.css' ) );
	}

	/**
	 * The stylesheet and scripts are enqueued with those versions.
	 */
	public function test_enqueued_asset_versions() {
		iw26_scripts();
		$this->assertSame( iw26_asset_version( 'css/default.min.css' ), wp_styles()->registered['iw26-style']->ver );
		$this->assertSame( iw26_asset_version( 'js/functions.js' ), wp_scripts()->registered['iw26-script']->ver );
	}

	/**
	 * The theme's scripts are plain JavaScript: none of them needs jQuery, and the
	 * obsolete skip-link focus fix is gone.
	 */
	public function test_scripts_need_no_jquery() {
		$GLOBALS['wp_scripts'] = null;
		$attachment            = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->go_to( get_permalink( $attachment ) );
		iw26_scripts();

		$this->assertTrue( wp_script_is( 'iw26-keyboard-image-navigation', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'iw26-skip-link-focus-fix', 'registered' ) );
		foreach ( wp_scripts()->registered as $handle => $script ) {
			if ( 0 === strpos( $handle, 'iw26-' ) ) {
				$this->assertNotContains( 'jquery', $script->deps, $handle );
			}
		}
		$this->assertFalse( wp_script_is( 'jquery', 'enqueued' ) );
	}
}
