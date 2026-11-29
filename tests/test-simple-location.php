<?php
/**
 * Tests for the Simple Location integration.
 *
 * @package IW26
 */

/**
 * Tests the location, venue and map helpers.
 */
class Test_IW26_Simple_Location extends WP_UnitTestCase {

	/**
	 * The theme declares that it places locations itself.
	 */
	public function test_theme_support() {
		$this->assertTrue( current_theme_supports( 'simple-location' ) );
	}

	/**
	 * Without Simple Location, there is no location, venue link or map.
	 */
	public function test_without_plugin() {
		if ( class_exists( 'Simple_Location_Plugin' ) ) {
			$this->markTestSkipped( 'Simple Location is active.' );
		}
		$post_id = self::factory()->post->create();
		$this->assertSame( '', iw26_get_post_location( $post_id ) );
		$this->assertSame( '', iw26_get_venue_links( $post_id ) );
		$this->assertSame( '', iw26_get_venue_types( $post_id ) );
		$this->go_to( get_category_link( 1 ) );
		$this->assertSame( '', iw26_get_archive_map_url() );
		ob_start();
		iw26_related_venues();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Creates a post or venue with a public location.
	 *
	 * @param string $post_type Post type.
	 * @return int Post ID.
	 */
	private function create_with_location( $post_type = 'post' ) {
		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		set_post_geodata( $post_id, 'latitude', 40.7128 );
		set_post_geodata( $post_id, 'longitude', -74.0060 );
		set_post_geodata( $post_id, 'address', 'New York, NY' );
		set_post_geodata( $post_id, 'visibility', 'public' );
		return $post_id;
	}

	/**
	 * The plugin no longer adds the location to the content.
	 *
	 * @group plugins
	 */
	public function test_location_not_added_to_content() {
		$this->assertFalse( has_filter( 'the_content', array( 'Geo_Data', 'location_content' ) ) );
	}

	/**
	 * A post's location is a p-location h-adr.
	 *
	 * @group plugins
	 */
	public function test_post_location() {
		$location = iw26_get_post_location( $this->create_with_location() );
		$this->assertStringContainsString( 'p-location', $location );
		$this->assertStringContainsString( 'h-adr', $location );
	}

	/**
	 * A venue's location is its own address, the h-card's p-adr.
	 *
	 * @group plugins
	 */
	public function test_venue_location_is_p_adr() {
		$location = iw26_get_post_location( $this->create_with_location( 'venue' ) );
		$this->assertStringContainsString( 'p-adr', $location );
		$this->assertStringNotContainsString( 'p-location', $location );
	}

	/**
	 * A venue's website is a u-url of the venue; other posts have no venue links.
	 *
	 * @group plugins
	 */
	public function test_venue_links() {
		$venue_id = self::factory()->post->create( array( 'post_type' => 'venue' ) );
		update_post_meta( $venue_id, 'venue_url', 'https://cafe.example/' );
		$this->assertStringContainsString( '<a class="u-url" href="https://cafe.example/">', iw26_get_venue_links( $venue_id ) );
		$this->assertSame( '', iw26_get_venue_links( self::factory()->post->create() ) );
	}

	/**
	 * Venue types link to their archives.
	 *
	 * @group plugins
	 */
	public function test_venue_types() {
		$venue_id = self::factory()->post->create( array( 'post_type' => 'venue' ) );
		$term     = wp_insert_term( 'Cafe & Bar', 'venue_type' );
		wp_set_object_terms( $venue_id, array( $term['term_id'] ), 'venue_type' );
		$types = iw26_get_venue_types( $venue_id );
		$this->assertStringContainsString( 'href="' . esc_url( get_term_link( $term['term_id'], 'venue_type' ) ) . '"', $types );
		$this->assertStringContainsString( '>Cafe &amp; Bar</a>', $types );
	}

	/**
	 * Check-ins at a venue are listed as an h-feed of h-entry with dt-published.
	 *
	 * @group plugins
	 */
	public function test_related_venues_checkins() {
		$venue_id = self::factory()->post->create( array( 'post_type' => 'venue' ) );
		$checkin  = self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		update_post_meta( $checkin, 'venue_id', $venue_id );
		$this->go_to( get_permalink( $venue_id ) );
		the_post();
		ob_start();
		iw26_related_venues();
		$html = ob_get_clean();
		$this->assertStringContainsString( '<ul class="h-feed venue-checkins">', $html );
		$this->assertStringContainsString( '<li class="h-entry"><a class="u-url" href="' . esc_url( get_permalink( $checkin ) ) . '"><time class="dt-published" datetime="2020-05-04T10:00:00', $html );
	}

	/**
	 * Archive map links follow the plugin's map endpoint.
	 *
	 * @group plugins
	 */
	public function test_archive_map_url() {
		$post_id = self::factory()->post->create();
		$cat_id  = self::factory()->category->create( array( 'slug' => 'travel' ) );
		wp_set_post_categories( $post_id, array( $cat_id ) );

		$this->go_to( get_category_link( $cat_id ) );
		$this->assertSame( add_query_arg( 'map', 1, get_self_link() ), iw26_get_archive_map_url() );

		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		create_initial_taxonomies(); // Rebuilds the category permastruct for the new structure.
		flush_rewrite_rules( false );
		$this->go_to( get_category_link( $cat_id ) );
		$this->assertSame( home_url( '/category/travel/map/' ), iw26_get_archive_map_url() );

		$this->go_to( get_permalink( $post_id ) );
		$this->assertSame( '', iw26_get_archive_map_url() );
	}

	/**
	 * Location archives use the /map/location/ rule.
	 *
	 * @group plugins
	 */
	public function test_archive_map_url_location() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		$post_id = self::factory()->post->create();
		$term    = wp_insert_term( 'Brooklyn', 'location', array( 'slug' => 'brooklyn' ) );
		wp_set_object_terms( $post_id, array( $term['term_id'] ), 'location' );
		$this->go_to( get_term_link( $term['term_id'], 'location' ) );
		$this->assertStringStartsWith( home_url( '/map/' ), iw26_get_archive_map_url() );
		$this->assertStringContainsString( 'brooklyn', iw26_get_archive_map_url() );
	}
}
