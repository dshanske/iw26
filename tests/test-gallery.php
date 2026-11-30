<?php
/**
 * Tests for the gallery viewer's data and loading.
 *
 * @package IW26
 */

/**
 * Tests iw26_gallery_link_data(), iw26_gallery_enqueue(), iw26_in_gallery() and iw26_gallery_end().
 */
class Test_IW26_Gallery extends WP_UnitTestCase {

	/**
	 * Leaves no gallery open for the next test.
	 */
	public function tear_down() {
		iw26_in_gallery( false );
		parent::tear_down();
	}

	/**
	 * Creates a post with a gallery of two images.
	 *
	 * @param string $link Optional. The gallery's link attribute.
	 * @return array Post ID and attachment IDs.
	 */
	private function create_gallery_post( $link = 'file' ) {
		$post_id = self::factory()->post->create();
		$ids     = array();
		foreach ( array( 'canola.jpg', 'test-image.jpg' ) as $file ) {
			$ids[] = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/' . $file, $post_id );
		}
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => sprintf( '[gallery link="%1$s" ids="%2$s"]', $link, implode( ',', $ids ) ),
			)
		);
		return array( $post_id, $ids );
	}

	/**
	 * Gallery links carry the large image's URL, srcset and size.
	 */
	public function test_gallery_links_carry_large_image() {
		list( $post_id, $ids ) = $this->create_gallery_post();
		$html                  = do_shortcode( get_post( $post_id )->post_content );
		$large                 = wp_get_attachment_image_src( $ids[0], 'large' );
		$this->assertSame( 2, substr_count( $html, 'data-iw26-full=' ) );
		$this->assertStringContainsString( 'data-iw26-full="' . esc_url( $large[0] ) . '"', $html );
		$this->assertStringContainsString( 'data-iw26-width="' . $large[1] . '"', $html );
		$this->assertStringContainsString( 'data-iw26-srcset=', $html );
		// Core quotes gallery attributes with single quotes.
		$this->assertMatchesRegularExpression( '#href=[\'"]' . preg_quote( esc_url( wp_get_attachment_url( $ids[0] ) ), '#' ) . '[\'"]#', $html, 'Without the viewer the link still opens the file.' );
	}

	/**
	 * Galleries linking to attachment pages get the data too.
	 */
	public function test_attachment_page_links() {
		list( $post_id ) = $this->create_gallery_post( 'post' );
		$this->assertSame( 2, substr_count( do_shortcode( get_post( $post_id )->post_content ), 'data-iw26-full=' ) );
	}

	/**
	 * Galleries without links have nothing to open.
	 */
	public function test_unlinked_gallery() {
		list( $post_id ) = $this->create_gallery_post( 'none' );
		$this->assertStringNotContainsString( 'data-iw26-full', do_shortcode( get_post( $post_id )->post_content ) );
	}

	/**
	 * Attachment links outside a gallery, such as the previous and next image links on
	 * attachment pages, get no viewer data, before or after a gallery renders.
	 */
	public function test_links_outside_galleries() {
		list( $post_id, $ids ) = $this->create_gallery_post();
		$this->assertFalse( iw26_in_gallery() );
		$this->assertStringNotContainsString( 'data-iw26-', wp_get_attachment_link( $ids[0], 'thumbnail', true, false, 'Previous Image' ) );

		$this->assertStringContainsString( 'data-iw26-full', do_shortcode( get_post( $post_id )->post_content ) );
		$this->assertFalse( iw26_in_gallery(), 'The gallery is closed once rendered.' );
		$this->assertStringNotContainsString( 'data-iw26-', wp_get_attachment_link( $ids[0], 'thumbnail', true ) );
	}

	/**
	 * The gallery state holds until changed; other shortcodes don't close it.
	 */
	public function test_in_gallery_state() {
		$this->assertTrue( iw26_in_gallery( true ) );
		$this->assertTrue( iw26_in_gallery() );
		$this->assertSame( 'x', iw26_gallery_end( 'x', 'caption' ) );
		$this->assertTrue( iw26_in_gallery() );
		$this->assertSame( 'y', iw26_gallery_end( 'y', 'gallery' ) );
		$this->assertFalse( iw26_in_gallery() );
	}

	/**
	 * Links to files other than images are left alone.
	 */
	public function test_non_image_link() {
		$attachment = self::factory()->attachment->create_object(
			'file.pdf',
			0,
			array( 'post_mime_type' => 'application/pdf' )
		);
		$this->assertStringNotContainsString( 'data-iw26-full', wp_get_attachment_link( $attachment ) );
	}

	/**
	 * The viewer loads only on pages that show a gallery.
	 */
	public function test_viewer_loads_only_with_a_gallery() {
		$GLOBALS['wp_scripts'] = null; // A fresh registry: earlier tests may have queued the script.
		iw26_scripts();
		$this->assertTrue( wp_script_is( 'iw26-gallery', 'registered' ) );
		$this->assertFalse( wp_script_is( 'iw26-gallery', 'enqueued' ) );
		list( $post_id ) = $this->create_gallery_post();
		do_shortcode( get_post( $post_id )->post_content );
		$this->assertTrue( wp_script_is( 'iw26-gallery', 'enqueued' ) );
		$this->assertStringContainsString( 'iw26Gallery', (string) wp_scripts()->get_data( 'iw26-gallery', 'data' ) );
	}

	/**
	 * The gallery output itself is left to core.
	 */
	public function test_post_gallery_output_unchanged() {
		$this->assertSame( '', iw26_gallery_enqueue( '' ) );
		$this->assertSame( 'custom', iw26_gallery_enqueue( 'custom' ) );
	}

	/**
	 * Uploads a photo attached to a post, with stored image metadata.
	 *
	 * @param int   $parent_id  Parent post ID.
	 * @param array $image_meta Image metadata to store, such as created_timestamp, credit, copyright.
	 * @return int Attachment ID.
	 */
	private function upload_photo( $parent_id, $image_meta = array() ) {
		$id                 = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $parent_id );
		$meta               = wp_get_attachment_metadata( $id );
		$meta['image_meta'] = array_merge( (array) ( $meta['image_meta'] ?? array() ), $image_meta );
		wp_update_attachment_metadata( $id, $meta );
		return $id;
	}

	/**
	 * The viewer gets the date taken, credit and copyright, and a link to the photo's post.
	 */
	public function test_photo_details() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Trip to the coast' ) );
		$photo   = $this->upload_photo(
			$post_id,
			array(
				'created_timestamp' => '1591177200',
				'credit'            => 'Jo Example',
				'copyright'         => '© 2020 Jo Example',
			)
		);
		if ( function_exists( 'sloc_get_attachment_datetime' ) ) {
			$this->markTestSkipped( 'Simple Location reads the date from the file itself.' );
		}
		$details = iw26_get_photo_details( $photo );
		$this->assertSame( 1591177200, strtotime( $details['taken'] ) );
		$this->assertSame( wp_date( get_option( 'date_format' ), 1591177200 ), $details['taken-text'] );
		$this->assertSame( 'Jo Example', $details['credit'] );
		$this->assertSame( '© 2020 Jo Example', $details['copyright'] );
		$this->assertSame( get_permalink( $post_id ), $details['post'] );
		$this->assertSame( 'Trip to the coast', $details['post-title'] );

		$link = do_shortcode( '[gallery link="file" ids="' . $photo . '"]' );
		$this->assertStringContainsString( 'data-iw26-credit="Jo Example"', $link );
		$this->assertStringContainsString( 'data-iw26-post="' . esc_url( get_permalink( $post_id ) ) . '"', $link );
	}

	/**
	 * Unknown details are left out.
	 */
	public function test_missing_details_left_out() {
		$photo   = $this->upload_photo( 0 );
		$details = iw26_get_photo_details( $photo );
		foreach ( array( 'credit', 'copyright', 'post' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $details );
		}
		// Simple Location reads a date from the file's EXIF, which core doesn't store.
		if ( ! function_exists( 'sloc_get_attachment_datetime' ) ) {
			$this->assertArrayNotHasKey( 'taken', $details );
		}
	}

	/**
	 * No link to the post being viewed, nor to one visitors can't see.
	 */
	public function test_post_link_only_elsewhere() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Here' ) );
		$photo   = $this->upload_photo( $post_id );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$this->assertArrayNotHasKey( 'post', iw26_get_photo_details( $photo ) );

		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assertArrayNotHasKey( 'post', iw26_get_photo_details( $this->upload_photo( $draft ) ) );
	}

	/**
	 * An untitled post is named by its summary, without shortcodes.
	 */
	public function test_post_link_untitled() {
		if ( function_exists( 'get_post_kind_slug' ) ) {
			$this->markTestSkipped( 'Post Kinds decides which kinds show a title.' );
		}
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => '',
				'post_content' => '[gallery ids="1"] Sunset at the pier',
			)
		);
		$this->assertSame( 'Sunset at the pier', iw26_get_photo_details( $this->upload_photo( $post_id ) )['post-title'] );
	}

	/**
	 * The location follows the photo's visibility, inherited from its post.
	 *
	 * @group plugins
	 */
	public function test_location_follows_visibility() {
		wp_set_current_user( 0 );
		foreach ( array(
			'public'  => true,
			'private' => false,
		) as $visibility => $shown ) {
			$post_id = self::factory()->post->create();
			set_post_geodata( $post_id, 'visibility', $visibility );
			$photo = $this->upload_photo( $post_id );
			set_post_geodata( $photo, 'latitude', 40.7128 );
			set_post_geodata( $photo, 'longitude', -74.0060 );
			set_post_geodata( $photo, 'address', 'New York, NY' );
			$details = iw26_get_photo_details( $photo );
			if ( $shown ) {
				$this->assertStringContainsString( 'New York, NY', $details['location'] ?? '', $visibility );
			} else {
				$this->assertArrayNotHasKey( 'location', $details, $visibility );
			}
		}
	}
}
