<?php
/**
 * Tests for the SVG icon helpers.
 *
 * @package IW26
 */

/**
 * Tests iw26_get_icon_filename(), iw26_get_icon_svg() and iw26_get_icon().
 */
class Test_IW26_Icons extends WP_UnitTestCase {

	/**
	 * An icon that exists resolves to its file in svg/.
	 */
	public function test_get_icon_filename_existing() {
		$this->assertSame( get_template_directory() . '/svg/week.svg', iw26_get_icon_filename( 'week' ) );
	}

	/**
	 * An unknown icon has no file.
	 */
	public function test_get_icon_filename_missing() {
		$this->assertNull( iw26_get_icon_filename( 'not-an-icon' ) );
	}

	/**
	 * The SVG markup is returned for a known icon.
	 */
	public function test_get_icon_svg_existing() {
		$svg = iw26_get_icon_svg( 'week' );
		$this->assertStringStartsWith( '<svg', trim( $svg ) );
	}

	/**
	 * Unknown icons return null.
	 */
	public function test_get_icon_svg_missing() {
		$this->assertNull( iw26_get_icon_svg( 'not-an-icon' ) );
	}

	/**
	 * Non-string input is passed through unchanged.
	 */
	public function test_get_icon_svg_non_string() {
		$this->assertSame( 5, iw26_get_icon_svg( 5 ) );
	}

	/**
	 * The icon is wrapped in a span with its name as a class.
	 */
	public function test_get_icon_wrapper() {
		$icon = iw26_get_icon( 'week' );
		$this->assertStringStartsWith( '<span class="icon icon-week">', $icon );
		$this->assertStringEndsWith( '</span>', $icon );
	}

	/**
	 * Unknown icons produce an empty string.
	 */
	public function test_get_icon_missing() {
		$this->assertSame( '', iw26_get_icon( 'not-an-icon' ) );
	}

	/**
	 * The icon contains exactly one closing svg tag.
	 */
	public function test_get_icon_balanced_svg() {
		$icon = iw26_get_icon( 'week' );
		$this->assertSame( substr_count( $icon, '<svg' ), substr_count( $icon, '</svg>' ) );
	}

	/**
	 * The icon template tag prints the icon.
	 */
	public function test_the_icon() {
		ob_start();
		iw26_the_icon( 'week' );
		$this->assertSame( iw26_get_icon( 'week' ), ob_get_clean() );
	}
}
