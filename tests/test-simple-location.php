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
		$this->assertFalse( iw26_archive_has_public_location() );
		$this->assertSame( array(), iw26_get_location_index() );
		$this->assertSame( '', iw26_get_country_flag( get_term( 1 ) ) );
		$this->assertSame( '', iw26_get_archive_map_link() );
		ob_start();
		iw26_venue_summary();
		iw26_venue_location();
		iw26_venue_children();
		iw26_venue_visits();
		iw26_venue_photos();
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

	/**
	 * Creates a post in a new category, with a location of the given visibility.
	 *
	 * @param string $visibility Location visibility: public, protected or private; empty for no location.
	 * @return int Category ID.
	 */
	private function create_located_category( $visibility ) {
		$post_id = self::factory()->post->create();
		$cat_id  = self::factory()->category->create();
		wp_set_post_categories( $post_id, array( $cat_id ) );
		if ( $visibility ) {
			set_post_geodata( $post_id, 'latitude', 40.7128 );
			set_post_geodata( $post_id, 'longitude', -74.0060 );
			set_post_geodata( $post_id, 'visibility', $visibility );
		}
		return $cat_id;
	}

	/**
	 * Uses one of Simple Location's map providers.
	 *
	 * @return void
	 */
	private function use_map_provider() {
		update_option( 'sloc_map_provider', array_keys( Loc_Config::map_providers() )[0] );
	}

	/**
	 * The archive links to its map when a post on the page has a public location.
	 *
	 * @group plugins
	 */
	public function test_archive_map_link() {
		$this->use_map_provider();
		$this->go_to( get_category_link( $this->create_located_category( 'public' ) ) );
		$this->assertTrue( iw26_archive_has_public_location() );
		$link = iw26_get_archive_map_link();
		$this->assertStringContainsString( 'class="archive-map-link"', $link );
		$this->assertStringContainsString( 'href="' . esc_url( iw26_get_archive_map_url() ) . '"', $link );
		$this->assertStringContainsString( 'icon-location', $link );
		$this->assertStringContainsString( 'View map', $link );

		ob_start();
		iw26_the_archive_map_link();
		$this->assertSame( $link, ob_get_clean() );
	}

	/**
	 * No map link when nothing on the page would be on the map.
	 *
	 * @group plugins
	 */
	public function test_archive_map_link_needs_public_location() {
		$this->use_map_provider();
		foreach ( array( '', 'private', 'protected' ) as $visibility ) {
			$this->go_to( get_category_link( $this->create_located_category( $visibility ) ) );
			$this->assertFalse( iw26_archive_has_public_location(), $visibility );
			$this->assertSame( '', iw26_get_archive_map_link(), $visibility );
		}
	}

	/**
	 * No map link without a map provider: the map endpoint then shows the plain archive.
	 *
	 * @group plugins
	 */
	public function test_archive_map_link_needs_provider() {
		update_option( 'sloc_map_provider', 'none' );
		$this->go_to( get_category_link( $this->create_located_category( 'public' ) ) );
		$this->assertTrue( iw26_archive_has_public_location() );
		$this->assertSame( '', iw26_get_archive_map_link() );
	}

	/**
	 * Single posts have no archive map link, even with a public location.
	 *
	 * @group plugins
	 */
	public function test_archive_map_link_not_on_single() {
		$this->use_map_provider();
		$post_id = self::factory()->post->create();
		set_post_geodata( $post_id, 'latitude', 40.7128 );
		set_post_geodata( $post_id, 'longitude', -74.0060 );
		set_post_geodata( $post_id, 'visibility', 'public' );
		$this->go_to( get_permalink( $post_id ) );
		$this->assertSame( '', iw26_get_archive_map_link() );
	}

	/**
	 * Creates a location term.
	 *
	 * @param string $name      Name.
	 * @param int    $parent_id Parent term ID.
	 * @return int Term ID.
	 */
	private function location( $name, $parent_id = 0 ) {
		return (int) wp_insert_term( $name, 'location', array( 'parent' => $parent_id ) )['term_id'];
	}

	/**
	 * Creates a published post in a location, with the given location visibility.
	 *
	 * @param int    $term_id    Location term ID.
	 * @param string $visibility Location visibility.
	 * @return int Post ID.
	 */
	private function post_in( $term_id, $visibility ) {
		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, array( $term_id ), 'location' );
		set_post_geodata( $post_id, 'visibility', $visibility );
		return $post_id;
	}

	/**
	 * The index lists countries and regions with public posts, with public counts, and
	 * never places used only by posts with private or protected locations.
	 *
	 * @group plugins
	 */
	public function test_location_index() {
		$us      = $this->location( 'United States' );
		$florida = $this->location( 'Florida', $us );
		$georgia = $this->location( 'Georgia', $us );
		$canada  = $this->location( 'Canada' );
		$monaco  = $this->location( 'Monaco' );
		$this->post_in( $this->location( 'Aventura', $florida ), 'public' );
		$this->post_in( $florida, 'public' );
		$this->post_in( $this->location( 'Atlanta', $georgia ), 'private' );
		$this->post_in( $georgia, 'protected' );
		$this->post_in( $canada, 'private' );
		$this->post_in( $monaco, 'public' );

		$index = iw26_get_location_index();
		$this->assertSame( array( 'Monaco', 'United States' ), wp_list_pluck( wp_list_pluck( $index, 'term' ), 'name' ) );
		$this->assertSame( 1, $index[0]['count'] );
		$this->assertSame( array(), $index[0]['regions'] );
		$this->assertSame( 2, $index[1]['count'] );
		$this->assertCount( 1, $index[1]['regions'] );
		$this->assertSame( 'Florida', $index[1]['regions'][0]['term']->name );
		$this->assertSame( 2, $index[1]['regions'][0]['count'] );
	}

	/**
	 * The index is cached until posts, locations or their visibility change.
	 *
	 * @group plugins
	 */
	public function test_location_index_cache() {
		$country = $this->location( 'Monaco' );
		$post_id = $this->post_in( $country, 'public' );
		$this->assertCount( 1, iw26_get_location_index() );
		$this->assertIsArray( get_transient( 'iw26_location_index' ) );

		// A location turned private.
		set_post_geodata( $post_id, 'visibility', 'private' );
		$this->assertFalse( get_transient( 'iw26_location_index' ) );
		$this->assertSame( array(), iw26_get_location_index() );

		// A new post in a new place.
		$this->post_in( $this->location( 'Canada' ), 'public' );
		$this->assertFalse( get_transient( 'iw26_location_index' ) );
		$this->assertCount( 1, iw26_get_location_index() );

		// A renamed location.
		wp_update_term( $country, 'location', array( 'name' => 'Principality of Monaco' ) );
		$this->assertFalse( get_transient( 'iw26_location_index' ) );
	}

	/**
	 * Countries with regions are expandable sections; others are plain links.
	 *
	 * @group plugins
	 */
	public function test_location_index_markup() {
		$us      = $this->location( 'United States' );
		$florida = $this->location( 'Florida', $us );
		$monaco  = $this->location( 'Monaco' );
		$this->post_in( $florida, 'public' );
		$this->post_in( $monaco, 'public' );

		ob_start();
		iw26_the_location_index();
		$html = ob_get_clean();
		$this->assertStringContainsString( '<details class="location-country"><summary><span class="location-flag" aria-hidden="true">' . iw26_get_country_flag( get_term( $us ) ) . '</span> United States <span class="location-count"><span aria-hidden="true">1</span><span class="screen-reader-text">1 post</span></span></summary>', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( get_term_link( $us ) ) . '">All of United States</a>', $html );
		$this->assertStringContainsString( '<li><a href="' . esc_url( get_term_link( $florida ) ) . '">Florida ', $html, 'Regions have no flag.' );
		$this->assertStringContainsString( '<p class="location-country"><a href="' . esc_url( get_term_link( $monaco ) ) . '"><span class="location-flag" aria-hidden="true">', $html );
		$this->assertStringNotContainsString( '<details class="location-country"><summary>Monaco', $html );
	}

	/**
	 * With nothing public, the index prints nothing.
	 *
	 * @group plugins
	 */
	public function test_location_index_empty() {
		$this->post_in( $this->location( 'Canada' ), 'private' );
		ob_start();
		iw26_the_location_index();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Country flags come from the stored country code, or else the country's name.
	 *
	 * @group plugins
	 */
	public function test_country_flag() {
		$stored = get_term( $this->location( 'Estados Unidos' ) );
		update_term_meta( $stored->term_id, 'country', 'us' );
		$this->assertSame( "\u{1F1FA}\u{1F1F8}", iw26_get_country_flag( $stored ), 'From the stored code.' );
		$this->assertSame( "\u{1F1E8}\u{1F1E6}", iw26_get_country_flag( get_term( $this->location( 'Canada' ) ) ), 'From the name.' );
		$this->assertSame( '', iw26_get_country_flag( get_term( $this->location( 'Nowhere Land' ) ) ) );
		$this->assertSame( '', iw26_get_country_flag( null ) );
	}
}
