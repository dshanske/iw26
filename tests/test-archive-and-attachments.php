<?php
/**
 * Tests for the archive image, content and attachment date helpers.
 *
 * @package IW26
 */

/**
 * Tests iw26_has_content(), the archive thumbnail helpers, iw26_image_rss()
 * and iw26_attachment_datetime().
 */
class Test_IW26_Archive_And_Attachments extends WP_UnitTestCase {

	/**
	 * Posts with content have content.
	 */
	public function test_has_content() {
		$this->assertTrue( iw26_has_content( self::factory()->post->create( array( 'post_content' => 'Hello' ) ) ) );
	}

	/**
	 * Posts without content, and missing posts, have none.
	 */
	public function test_has_content_empty() {
		$this->assertFalse( iw26_has_content( self::factory()->post->create( array( 'post_content' => '' ) ) ) );
		$this->assertFalse( iw26_has_content( PHP_INT_MAX ) );
	}

	/**
	 * Creates a category with an image and visits its archive.
	 *
	 * @return int Attachment ID of the category image.
	 */
	private function go_to_category_with_image() {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$category_id   = self::factory()->category->create( array( 'name' => 'With image' ) );
		update_term_meta( $category_id, 'image', $attachment_id );
		$post_id = self::factory()->post->create();
		wp_set_post_categories( $post_id, array( $category_id ) );
		$this->go_to( get_category_link( $category_id ) );
		return $attachment_id;
	}

	/**
	 * A term archive with an image returns its ID, URL and markup.
	 */
	public function test_archive_thumbnail_with_image() {
		$attachment_id = $this->go_to_category_with_image();
		$this->assertSame( $attachment_id, iw26_get_archive_thumbnail_id() );
		$this->assertSame( wp_get_attachment_image_url( $attachment_id, 'thumbnail', true ), iw26_get_archive_thumbnail_url() );
		$this->assertStringStartsWith( '<img', iw26_get_archive_thumbnail() );
	}

	/**
	 * Archives without an image return nothing.
	 */
	public function test_archive_thumbnail_without_image() {
		$category_id = self::factory()->category->create();
		wp_set_post_categories( self::factory()->post->create(), array( $category_id ) );
		$this->go_to( get_category_link( $category_id ) );
		$this->assertSame( 0, iw26_get_archive_thumbnail_id() );
		$this->assertFalse( iw26_get_archive_thumbnail_url() );
		$this->assertSame( '', iw26_get_archive_thumbnail() );
	}

	/**
	 * Non-term archives have no image.
	 */
	public function test_archive_thumbnail_home() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 0, iw26_get_archive_thumbnail_id() );
	}

	/**
	 * The RSS image element is printed for term archives with an image.
	 */
	public function test_image_rss() {
		$attachment_id = $this->go_to_category_with_image();
		ob_start();
		iw26_image_rss();
		$output = ob_get_clean();
		$this->assertStringContainsString( '<url>' . esc_url( wp_get_attachment_image_url( $attachment_id, 'thumbnail', true ) ) . '</url>', $output );
		$this->assertStringContainsString( '<title>', $output );
	}

	/**
	 * Nothing is printed without an image.
	 */
	public function test_image_rss_without_image() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		ob_start();
		iw26_image_rss();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * The image is added to every feed type, including RSS 0.92.
	 */
	public function test_image_rss_hooks() {
		$this->assertSame( 10, has_action( 'rss2_head', 'iw26_image_rss' ) );
		$this->assertSame( 10, has_action( 'rss_head', 'iw26_image_rss' ) );
		$this->assertSame( 10, has_action( 'commentsrss2_head', 'iw26_image_rss' ) );
	}

	/**
	 * Posts that aren't attachments have no date taken.
	 */
	public function test_attachment_datetime_not_attachment() {
		$this->assertFalse( iw26_attachment_datetime( self::factory()->post->create() ) );
	}

	/**
	 * The EXIF creation time is used when Simple Location isn't active.
	 */
	public function test_attachment_datetime_from_exif() {
		if ( function_exists( 'sloc_get_attachment_datetime' ) ) {
			$this->markTestSkipped( 'Simple Location reads the date instead.' );
		}
		$attachment_id = self::factory()->attachment->create_object( 'photo.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		wp_update_attachment_metadata( $attachment_id, array( 'image_meta' => array( 'created_timestamp' => '1588586400' ) ) );
		$created = iw26_attachment_datetime( $attachment_id );
		$this->assertInstanceOf( DateTimeInterface::class, $created );
		$this->assertSame( 1588586400, $created->getTimestamp() );
	}

	/**
	 * Attachments without a creation time have no date taken.
	 */
	public function test_attachment_datetime_without_exif() {
		$attachment_id = self::factory()->attachment->create_object( 'photo.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		$this->assertFalse( iw26_attachment_datetime( $attachment_id ) );
	}

	/**
	 * Without Tempus Fugit, date archives have no date navigation.
	 */
	public function test_no_date_navigation_without_tempus_fugit() {
		if ( function_exists( 'tempus_get_the_date_navigation' ) ) {
			$this->markTestSkipped( 'Tempus Fugit is active.' );
		}
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( get_year_link( 2020 ) );
		$this->assertTrue( is_year() );
		$this->assertSame( '', iw26_get_date_navigation() );
		ob_start();
		iw26_the_date_navigation();
		$this->assertSame( '', ob_get_clean() );
	}
}
