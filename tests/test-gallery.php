<?php
/**
 * Tests for the gallery viewer's data and loading.
 *
 * @package IW26
 */

/**
 * Tests iw26_gallery_link_data() and iw26_gallery_enqueue().
 */
class Test_IW26_Gallery extends WP_UnitTestCase {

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
}
