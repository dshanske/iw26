<?php
/**
 * Tests for the venue template: closures, parent and child venues, visits, photos and the map.
 *
 * @package IW26
 * @group plugins
 */

/**
 * Tests the venue helpers and template tags with Simple Location.
 *
 * @group plugins
 */
class Test_IW26_Venue extends WP_UnitTestCase {

	/**
	 * Visitors are logged out; posts without a visibility of their own use the public default.
	 */
	public function set_up() {
		parent::set_up();
		$this->assertTrue( class_exists( 'Post_Venue' ), 'Simple Location is not loaded.' );
		wp_set_current_user( 0 );
	}

	/**
	 * Creates a published venue.
	 *
	 * @param array  $args       Optional. Post arguments.
	 * @param string $visibility Optional. Location visibility. Default 'public'.
	 * @return int Venue ID.
	 */
	private function create_venue( $args = array(), $visibility = 'public' ) {
		$venue_id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'  => 'venue',
					'post_title' => 'Corner Cafe',
				),
				$args
			)
		);
		set_post_geodata( $venue_id, 'latitude', 40.7128 );
		set_post_geodata( $venue_id, 'longitude', -74.0060 );
		set_post_geodata( $venue_id, 'address', 'New York, NY' );
		set_post_geodata( $venue_id, 'visibility', $visibility );
		return $venue_id;
	}

	/**
	 * Creates a post at a venue.
	 *
	 * @param int    $venue_id   Venue ID.
	 * @param array  $args       Optional. Post arguments.
	 * @param string $visibility Optional. Location visibility; empty for none of its own.
	 * @return int Post ID.
	 */
	private function create_visit( $venue_id, $args = array(), $visibility = 'public' ) {
		$post_id = self::factory()->post->create( array_merge( array( 'post_title' => '' ), $args ) );
		update_post_meta( $post_id, 'venue_id', $venue_id );
		if ( $visibility ) {
			set_post_geodata( $post_id, 'visibility', $visibility );
		}
		return $post_id;
	}

	/**
	 * Renders a template tag on the venue's page.
	 *
	 * @param int      $venue_id Venue ID.
	 * @param callable $tag      Template tag.
	 * @return string
	 */
	private function render( $venue_id, $tag ) {
		$this->go_to( get_permalink( $venue_id ) );
		the_post();
		ob_start();
		$tag();
		return ob_get_clean();
	}

	/**
	 * A closed venue says so, with the date.
	 */
	public function test_closed_notice() {
		$venue_id = $this->create_venue();
		update_post_meta( $venue_id, 'venue_closed', '2025-03-01' );
		$this->assertTrue( iw26_venue_is_closed( $venue_id ) );
		$html = $this->render( $venue_id, 'iw26_venue_summary' );
		$this->assertStringContainsString( 'class="venue-closed"', $html );
		$this->assertStringContainsString( '<time datetime="2025-03-01">', $html );
	}

	/**
	 * An open venue has no notice.
	 */
	public function test_open_venue() {
		$venue_id = $this->create_venue();
		$this->assertFalse( iw26_venue_is_closed( $venue_id ) );
		$this->assertStringNotContainsString( 'venue-closed', $this->render( $venue_id, 'iw26_venue_summary' ) );
	}

	/**
	 * Only visits anyone may see are listed and counted.
	 */
	public function test_visits_leave_out_hidden_posts() {
		$venue_id = $this->create_venue();
		$public   = $this->create_visit( $venue_id, array( 'post_date' => '2026-01-02 10:00:00' ) );
		$default  = $this->create_visit( $venue_id, array( 'post_date' => '2026-01-01 10:00:00' ), '' );
		$private  = $this->create_visit( $venue_id, array(), 'private' );
		$password = $this->create_visit( $venue_id, array( 'post_password' => 'secret' ) );
		$draft    = $this->create_visit( $venue_id, array( 'post_status' => 'draft' ) );

		$this->assertSame( array( $public, $default ), iw26_get_venue_visit_posts( $venue_id ) );
		$this->assertSame( 2, iw26_get_venue_visits( $venue_id )['visits'] );

		$html = $this->render( $venue_id, 'iw26_venue_visits' );
		$this->assertStringContainsString( get_permalink( $public ), $html );
		foreach ( array( $private, $password, $draft ) as $hidden ) {
			$this->assertStringNotContainsString( '?p=' . $hidden . '"', $html );
		}
	}

	/**
	 * The visits list shows the newest first, up to the limit, with the total.
	 */
	public function test_visits_limit() {
		$venue_id = $this->create_venue();
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->create_visit( $venue_id, array( 'post_date' => "2026-01-0{$i} 10:00:00" ) );
		}
		$this->go_to( get_permalink( $venue_id ) );
		the_post();
		ob_start();
		iw26_venue_visits( 2 );
		$html = ob_get_clean();
		$this->assertSame( 2, substr_count( $html, 'class="h-entry"' ) );
		$this->assertStringContainsString( 'The latest 2 of 3.', $html );
		$this->assertLessThan( strpos( $html, '2026-01-02' ), strpos( $html, '2026-01-03' ) );
	}

	/**
	 * The summary counts visits and says how long ago the last one was.
	 */
	public function test_summary_visits_relative_time() {
		$venue_id = $this->create_venue();
		$this->create_visit( $venue_id, array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 3 * WEEK_IN_SECONDS ) ) );
		$this->create_visit( $venue_id, array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 5 * WEEK_IN_SECONDS ) ) );
		$html = $this->render( $venue_id, 'iw26_venue_summary' );
		$this->assertStringContainsString( 'Visited 2 times', $html );
		$this->assertMatchesRegularExpression( '#last visited <time class="venue-last-visit" datetime="[^"]+" title="[^"]+">3 weeks ago</time>#', $html );
	}

	/**
	 * Relative times read as "ago" in the past and "in" the future, with the exact time kept.
	 */
	public function test_relative_time() {
		$past = iw26_get_relative_time( gmdate( 'c', time() - 2 * DAY_IN_SECONDS ) );
		$this->assertStringContainsString( '>2 days ago</time>', $past );
		$this->assertMatchesRegularExpression( '/datetime="\\d{4}-\\d{2}-\\d{2}T/', $past );
		$this->assertStringContainsString( '>in 1 hour</time>', iw26_get_relative_time( gmdate( 'c', time() + HOUR_IN_SECONDS + 60 ) ) );
		$this->assertSame( '', iw26_get_relative_time( 'not a date' ) );
	}

	/**
	 * Parent venues the visitor may see form the breadcrumb; excluded ones are left out.
	 */
	public function test_parents() {
		$mall     = $this->create_venue( array( 'post_title' => 'Mall' ) );
		$hidden   = $this->create_venue(
			array(
				'post_title'  => 'Food Court',
				'post_parent' => $mall,
			)
		);
		$venue_id = $this->create_venue( array( 'post_parent' => $hidden ) );
		update_post_meta( $hidden, 'venue_exclude', '1' );
		$this->assertSame( array( $mall ), wp_list_pluck( iw26_get_venue_parents( $venue_id ), 'ID' ) );
		$html = $this->render( $venue_id, 'iw26_venue_summary' );
		$this->assertStringContainsString( 'rel="up">Mall</a>', $html );
		$this->assertStringNotContainsString( 'Food Court', $html );
	}

	/**
	 * Child venues the visitor may see are listed as h-cards, closed ones marked; private ones are left out.
	 */
	public function test_children() {
		$mall   = $this->create_venue( array( 'post_title' => 'Mall' ) );
		$open   = $this->create_venue(
			array(
				'post_title'  => 'Bookshop',
				'post_parent' => $mall,
			)
		);
		$closed = $this->create_venue(
			array(
				'post_title'  => 'Arcade',
				'post_parent' => $mall,
			)
		);
		$this->create_venue(
			array(
				'post_title'  => 'Secret Room',
				'post_parent' => $mall,
			),
			'private'
		);
		update_post_meta( $closed, 'venue_closed', '2024-01-01' );
		$this->assertSame( array( $closed, $open ), wp_list_pluck( iw26_get_venue_children( $mall ), 'ID' ) );
		$html = $this->render( $mall, 'iw26_venue_children' );
		$this->assertStringContainsString( '<li class="h-card"><a class="u-url p-name" href="' . esc_url( get_permalink( $open ) ) . '">Bookshop</a></li>', $html );
		$this->assertStringContainsString( 'venue-is-closed', $html );
		$this->assertStringContainsString( 'venue-closed-badge', $html );
		$this->assertStringNotContainsString( 'Secret Room', $html );
	}

	/**
	 * Photos come only from posts anyone may see, without the venue's own image.
	 */
	public function test_photos_leave_out_hidden_posts() {
		$venue_id = $this->create_venue();
		$public   = $this->create_visit( $venue_id );
		$private  = $this->create_visit( $venue_id, array(), 'private' );
		$shown    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $public );
		$this->assertNotEmpty( $shown );
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $private );
		set_post_thumbnail( $venue_id, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $venue_id ) );
		$this->assertSame( array( $shown ), iw26_get_venue_photos( $venue_id ) );
		$html = $this->render( $venue_id, 'iw26_venue_photos' );
		$this->assertStringContainsString( '<ul class="photogrid">', $html );
		$this->assertSame( 1, substr_count( $html, 'class="h-item"' ) );
	}

	/**
	 * A venue whose location is protected shows no photos.
	 */
	public function test_protected_venue_has_no_photos() {
		$venue_id = $this->create_venue( array(), 'protected' );
		$public   = $this->create_visit( $venue_id );
		self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $public );
		$this->assertSame( array(), iw26_get_venue_photos( $venue_id ) );
	}

	/**
	 * The location section has the address and links, and Simple Location adds no map to the content.
	 */
	public function test_location() {
		$venue_id = $this->create_venue();
		update_post_meta( $venue_id, 'venue_url', 'https://cafe.example/' );
		$html = $this->render( $venue_id, 'iw26_venue_location' );
		$this->assertStringContainsString( '<section class="venue-location">', $html );
		$this->assertStringContainsString( 'p-adr', $html );
		$this->assertStringContainsString( 'href="https://cafe.example/"', $html );
		$this->assertFalse( apply_filters( 'sloc_content_location', true, get_post() ) );
	}

	/**
	 * The map is shown only when the location is public.
	 */
	public function test_map_only_when_public() {
		// Stadia Maps needs no key and builds its image URL without a request.
		update_option( 'sloc_map_provider', 'stadia' );
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'iw26_test', 'No requests in tests.' );
			}
		);
		$public    = $this->create_venue();
		$protected = $this->create_venue( array( 'post_title' => 'Protected' ), 'protected' );
		$private   = $this->create_venue( array( 'post_title' => 'Private' ), 'private' );
		$this->assertStringContainsString( 'class="sloc-map"', $this->render( $public, 'iw26_venue_location' ) );
		$this->assertStringNotContainsString( 'sloc-map', $this->render( $protected, 'iw26_venue_location' ) );
		$this->assertStringNotContainsString( 'sloc-map', $this->render( $private, 'iw26_venue_location' ) );
	}
}
