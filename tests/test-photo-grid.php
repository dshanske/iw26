<?php
/**
 * Tests for the photo grid helpers, the photos archive title and its sidebar.
 *
 * @package IW26
 */

/**
 * Tests iw26_get_photo_alt(), iw26_get_post_photos(), iw26_photos_archive_title() and iw26_has_sidebar() on photo archives.
 */
class Test_IW26_Photo_Grid extends WP_UnitTestCase {

	/**
	 * Uploads an image.
	 *
	 * @param int $parent_id Optional. Parent post ID.
	 * @return int Attachment ID.
	 */
	private function upload( $parent_id = 0 ) {
		return self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $parent_id );
	}

	/**
	 * Alt text comes from the image's alt field, then its caption, then its title.
	 */
	public function test_photo_alt_fallbacks() {
		$id = $this->upload();
		wp_update_post(
			array(
				'ID'           => $id,
				'post_title'   => 'Image title',
				'post_excerpt' => 'Image caption',
			)
		);
		$this->assertSame( 'Image caption', iw26_get_photo_alt( $id ) );
		update_post_meta( $id, '_wp_attachment_image_alt', 'Alt text' );
		$this->assertSame( 'Alt text', iw26_get_photo_alt( $id ) );
		delete_post_meta( $id, '_wp_attachment_image_alt' );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => '',
			)
		);
		$this->assertSame( 'Image title', iw26_get_photo_alt( $id ) );
	}

	/**
	 * Without Post Kinds, posts have no photos for the grid.
	 */
	public function test_post_photos_without_post_kinds() {
		if ( class_exists( 'Kind_Post' ) ) {
			$this->markTestSkipped( 'Post Kinds is active.' );
		}
		$this->assertSame( array(), iw26_get_post_photos( self::factory()->post->create() ) );
	}

	/**
	 * The archive of every photo is titled "Photos", with the year or month when limited to one.
	 */
	public function test_photos_archive_title() {
		$this->assertSame( 'Archives', iw26_photos_archive_title( 'Archives' ) );
		set_query_var( 'kind_photos', '1' );
		$this->assertSame( 'Photos', iw26_photos_archive_title( 'Archives' ) );
		set_query_var( 'year', 2026 );
		$this->assertSame( 'Photos: 2026', iw26_photos_archive_title( 'Archives' ) );
		set_query_var( 'monthnum', 11 );
		$this->assertSame( 'Photos: November 2026', iw26_photos_archive_title( 'Archives' ) );
	}

	/**
	 * Photo archives use the full width, without the sidebar.
	 */
	public function test_no_sidebar_on_photo_archives() {
		update_option( 'widget_search', array( 2 => array( 'title' => '' ) ) );
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			$widget->_register();
		}
		wp_set_sidebars_widgets( array( 'sidebar-1' => array( 'search-2' ) ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( iw26_has_sidebar() );
		set_query_var( 'kind_photos', '1' );
		$this->assertFalse( iw26_has_sidebar() );
	}

	/**
	 * With Post Kinds, a photo post's photos are found.
	 *
	 * @group plugins
	 */
	public function test_post_photos() {
		$post_id = self::factory()->post->create();
		$photo   = $this->upload( $post_id );
		wp_set_object_terms( $post_id, 'photo', 'kind' );
		update_post_meta( $post_id, 'mf2_photo', array( wp_get_attachment_url( $photo ) ) );
		$this->assertSame( array( $photo ), iw26_get_post_photos( $post_id ) );
	}

	/**
	 * Tiles load efficiently: lazy, sized for the grid, with dimensions and alt text.
	 */
	public function test_tile_image_attributes() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'A photo' ) );
		$photo   = $this->upload( $post_id );
		update_post_meta( $photo, '_wp_attachment_image_alt', 'Yellow flowers' );
		$tile = iw26_get_photo_tile( $photo, get_post( $post_id ), 'item' );
		$this->assertStringContainsString( 'loading="lazy"', $tile );
		// WordPress 6.7+ adds "auto, " before the sizes of lazy-loaded images.
		$this->assertMatchesRegularExpression( '/sizes="(auto, )?\(max-width: 709px\) 50vw, \(max-width: 1362px\) 33vw, 450px"/', $tile );
		$this->assertMatchesRegularExpression( '/width="\\d+" height="\\d+"/', $tile );
		$this->assertStringContainsString( 'alt="Yellow flowers"', $tile );
		$this->assertStringContainsString( 'class="u-photo kind-photo-thumbnail"', $tile );
		$this->assertStringContainsString( '<a class="photogrid-link u-url" href="' . esc_url( get_permalink( $post_id ) ) . '">', $tile );
		$this->assertStringContainsString( '<figcaption>', $tile );
	}

	/**
	 * Each grid item carries its photo's aspect ratio, kept between 0.5 and 2.5.
	 */
	public function test_photo_ratio() {
		$photo = $this->upload(); // canola.jpg is 640x480.
		$this->assertSame( 1.3333, iw26_get_photo_ratio( $photo ) );
		$this->assertSame( '<li class="h-item" style="--ratio: 1.3333">', iw26_get_photo_grid_item_tag( $photo, 'h-item' ) );
		wp_update_attachment_metadata(
			$photo,
			array(
				'width'  => 4000,
				'height' => 500,
			)
		);
		$this->assertSame( 2.5, iw26_get_photo_ratio( $photo ) );
		wp_update_attachment_metadata(
			$photo,
			array(
				'width'  => 300,
				'height' => 1200,
			)
		);
		$this->assertSame( 0.5, iw26_get_photo_ratio( $photo ) );
		$this->assertSame( 1.0, iw26_get_photo_ratio( self::factory()->post->create() ) );
	}
}
