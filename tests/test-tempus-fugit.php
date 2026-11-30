<?php
/**
 * Tests for the theme's integration with Tempus Fugit's date navigation and archives.
 *
 * @package IW26
 * @group plugins
 */

/**
 * Tests archive.php's date navigation, On This Day and This Week archives, and widget icons.
 *
 * @group plugins
 */
class Test_IW26_Tempus_Fugit extends WP_UnitTestCase {

	/**
	 * Posts on 3, 4 and 6 May 2020, and 2 May 2019.
	 *
	 * @var int[]
	 */
	private $posts = array();

	/**
	 * Uses pretty permalinks, which Tempus Fugit's archives need, and creates posts.
	 */
	public function set_up() {
		parent::set_up();
		$this->assertTrue( function_exists( 'tempus_get_the_date_navigation' ), 'Tempus Fugit is not loaded.' );
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		create_initial_taxonomies();
		foreach ( array( '2019-05-02', '2020-05-03', '2020-05-04', '2020-05-06' ) as $date ) {
			$this->posts[ $date ] = self::factory()->post->create( array( 'post_date' => $date . ' 10:00:00' ) );
		}
		flush_rewrite_rules( false );
	}

	/**
	 * Renders archive.php for the current query.
	 *
	 * @return string
	 */
	private function render_archive() {
		$GLOBALS['wp_stylesheet_path'] = get_stylesheet_directory();
		$GLOBALS['wp_template_path']   = get_template_directory();
		ob_start();
		load_template( get_template_directory() . '/archive.php', false );
		return ob_get_clean();
	}

	/**
	 * Day archives link to the nearest earlier and later days with posts.
	 */
	public function test_day_archive_navigation() {
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$this->assertTrue( is_day() );
		$html = $this->render_archive();
		$this->assertStringContainsString( '<nav class="navigation date-navigation"', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( get_day_link( 2020, 5, 3 ) ) . '" rel="prev">', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( get_day_link( 2020, 5, 6 ) ) . '" rel="next">', $html );
	}

	/**
	 * Month archives link to the previous month with posts, and no further than the newest.
	 */
	public function test_month_archive_navigation() {
		$this->go_to( get_month_link( 2020, 5 ) );
		$html = $this->render_archive();
		$this->assertStringContainsString( '<a href="' . esc_url( get_month_link( 2019, 5 ) ) . '" rel="prev">', $html );
		$this->assertStringNotContainsString( 'rel="next"', $html );
	}

	/**
	 * Week archives get the week icon and navigation by week.
	 */
	public function test_week_archive() {
		update_option( 'date_format', 'F j, Y' );
		$this->go_to( tempus_get_post_week_link( $this->posts['2020-05-04'] ) );
		$this->assertTrue( iw26_is_week_archive() );
		$this->assertSame( 'M d', iw26_date_format() );
		$this->assertStringStartsWith( iw26_get_icon( 'week' ), iw26_archive_title( 'T' ) );
		$this->assertStringContainsString( 'rel="prev"', $this->render_archive() );
	}

	/**
	 * The navigation shows under the heading, before the posts, and again after them.
	 */
	public function test_navigation_above_and_below_posts() {
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$html  = $this->render_archive();
		$nav   = iw26_get_date_navigation();
		$first = strpos( $html, $nav );
		$this->assertNotEmpty( $nav );
		$this->assertSame( 2, substr_count( $html, $nav ) );
		$this->assertGreaterThan( strpos( $html, '</header><!-- .page-header -->' ), $first );
		$this->assertLessThan( strpos( $html, '<article' ), $first );
		$this->assertGreaterThan( strrpos( $html, '</article>' ), strrpos( $html, $nav ) );
	}

	/**
	 * Previous, up and next, with arrows hidden from screen readers.
	 */
	public function test_navigation_links() {
		if ( ! function_exists( 'tempus_get_parent_date_link' ) ) {
			$this->markTestSkipped( 'This Tempus Fugit has no up links (dshanske/tempus-fugit#42).' );
		}
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$nav = iw26_get_date_navigation();
		$this->assertStringContainsString( '<div class="nav-previous"><a href="' . esc_url( get_day_link( 2020, 5, 3 ) ) . '" rel="prev"><span class="meta-nav" aria-hidden="true">&larr;</span>&nbsp;', $nav );
		$this->assertStringContainsString( '<div class="nav-up"><a href="' . esc_url( get_month_link( 2020, 5 ) ) . '" rel="up"><span class="meta-nav" aria-hidden="true">&uarr;</span>&nbsp;May 2020</a></div>', $nav );
		$this->assertStringContainsString( '&nbsp;<span class="meta-nav" aria-hidden="true">&rarr;</span></a></div>', $nav );

		$this->go_to( get_month_link( 2020, 5 ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_year_link( 2020 ) ) . '" rel="up"', iw26_get_date_navigation() );

		$this->go_to( get_year_link( 2020 ) );
		$this->assertStringNotContainsString( 'rel="up"', iw26_get_date_navigation() );
		$this->assertStringContainsString( 'rel="prev"', iw26_get_date_navigation() );
	}

	/**
	 * Day and month archives aren't week archives.
	 */
	public function test_is_week_archive_false() {
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$this->assertFalse( iw26_is_week_archive() );
		$this->go_to( get_month_link( 2020, 5 ) );
		$this->assertFalse( iw26_is_week_archive() );
	}

	/**
	 * Archives that aren't dates have no date navigation.
	 */
	public function test_no_navigation_outside_date_archives() {
		$this->go_to( get_category_link( 1 ) );
		$this->assertSame( '', iw26_get_date_navigation() );
		$this->assertStringNotContainsString( 'date-navigation', $this->render_archive() );
	}

	/**
	 * On This Day archives show each post's year, with the day icon.
	 */
	public function test_on_this_day_archive() {
		$this->go_to( home_url( '/onthisday/05/04/' ) );
		$this->assertTrue( is_day() );
		$this->assertEmpty( get_query_var( 'year' ) );
		$this->assertSame( 'Y', iw26_date_format() );
		$this->assertStringStartsWith( iw26_get_icon( 'day' ), iw26_archive_title( 'T' ) );
	}

	/**
	 * On This Day archives link to their map view (Simple Location).
	 */
	public function test_on_this_day_map_link() {
		if ( ! class_exists( 'Simple_Location_Plugin' ) ) {
			$this->markTestSkipped( 'Simple Location is not loaded.' );
		}
		$this->go_to( home_url( '/onthisday/05/04/' ) );
		$this->assertSame( home_url( '/onthisday/05/04/map/' ), iw26_get_archive_map_url() );
	}

	/**
	 * This Week archives use the site's date format, with the week icon.
	 */
	public function test_this_week_archive() {
		update_option( 'date_format', 'F j, Y' );
		$this->go_to( home_url( '/thisweek/19/' ) );
		$this->assertTrue( iw26_is_week_archive() );
		$this->assertSame( 'F j, Y', iw26_date_format() );
		$this->assertStringStartsWith( iw26_get_icon( 'week' ), iw26_archive_title( 'T' ) );
	}

	/**
	 * The On This Day and This Week widgets get icons, matched by their real base IDs.
	 */
	public function test_widget_icons() {
		$on_this_day = new Tempus_OnThisDay_Widget();
		$this_week   = new Tempus_ThisWeek_Widget();
		$this->assertSame( iw26_get_icon( 'day' ) . 'T', iw26_widget_title( 'T', array(), $on_this_day->id_base ) );
		$this->assertSame( iw26_get_icon( 'week' ) . 'T', iw26_widget_title( 'T', array(), $this_week->id_base ) );
	}
}
