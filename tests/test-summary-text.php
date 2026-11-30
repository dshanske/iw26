<?php
/**
 * Tests for summary text built from posts.
 *
 * @package IW26
 */

/**
 * Tests iw26_get_summary_text() and the places that use it.
 */
class Test_IW26_Summary_Text extends WP_UnitTestCase {

	/**
	 * Shortcodes are removed from the content before it is summarised.
	 */
	public function test_shortcodes_removed() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => 'Morning at the beach. [gallery link="file" ids="1,2,3"] What a view.',
			)
		);
		$this->assertSame( 'Morning at the beach. What a view.', iw26_get_summary_text( $post_id ) );
	}

	/**
	 * A post that is only a gallery has no summary.
	 */
	public function test_gallery_only_post() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => '[gallery size="medium" ids="9360,9359,9358"]',
			)
		);
		$this->assertSame( '', iw26_get_summary_text( $post_id ) );
	}

	/**
	 * A manual excerpt is used, without shortcodes.
	 */
	public function test_excerpt_used_without_shortcodes() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'A hand-written summary [gallery ids="1"]',
				'post_content' => 'The content.',
			)
		);
		$this->assertSame( 'A hand-written summary', iw26_get_summary_text( $post_id ) );
	}

	/**
	 * Tags and block comments are removed, whitespace collapsed and long text trimmed.
	 */
	public function test_tags_blocks_and_length() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => "<!-- wp:paragraph -->\n<p>One <strong>two</strong>\n\nthree four five</p>\n<!-- /wp:paragraph -->",
			)
		);
		$this->assertSame( 'One two three&hellip;', iw26_get_summary_text( $post_id, 3 ) );
		$this->assertSame( '', iw26_get_summary_text( PHP_INT_MAX ) );
	}

	/**
	 * Photo captions never show shortcode text; a gallery-only post's caption has just its date.
	 */
	public function test_photo_caption_without_shortcodes() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => '',
				'post_content' => '[gallery link="file" ids="9896,9897"]',
			)
		);
		foreach ( array( 'entry', 'item' ) as $mf2 ) {
			$caption = iw26_get_photo_caption( $post_id, $mf2 );
			$this->assertStringNotContainsString( '[gallery', $caption );
			$this->assertStringNotContainsString( 'photogrid-summary', $caption );
			$this->assertStringContainsString( 'dt-published', $caption );
		}
	}

	/**
	 * Links to untitled posts use the summary without shortcodes, or the date.
	 */
	public function test_post_link_without_shortcodes() {
		if ( class_exists( 'Kind_Post' ) ) {
			$this->markTestSkipped( 'Post Kinds changes the link text.' );
		}
		$with_text = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => '',
				'post_content' => '[gallery ids="1"] Sunset',
			)
		);
		$this->assertStringContainsString( '>Sunset</a>', iw26_post_link( $with_text ) );
		$gallery_only = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => '',
				'post_content' => '[gallery ids="1"]',
			)
		);
		$this->assertStringNotContainsString( '[gallery', iw26_post_link( $gallery_only ) );
	}
}
