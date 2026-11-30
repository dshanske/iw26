<?php
/**
 * Tests for inc/template-functions.php.
 *
 * @package IW26
 */

/**
 * Tests the filters and helpers that add microformats and markup.
 */
class Test_IW26_Template_Functions extends WP_UnitTestCase {

	/**
	 * Archives are marked as h-feed.
	 */
	public function test_body_classes_archive() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$classes = iw26_body_classes( array() );
		$this->assertContains( 'h-feed', $classes );
		$this->assertContains( 'hfeed', $classes );
		$this->assertNotContains( 'h-entry', $classes );
	}

	/**
	 * On single posts the h-entry is <main>, not the body, so the sidebar stays out of it.
	 */
	public function test_single_post_h_entry_is_main() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$classes = iw26_body_classes( array() );
		$this->assertNotContains( 'h-entry', $classes );
		$this->assertNotContains( 'h-feed', $classes );
		$this->assertSame( 'site-main h-entry hentry', iw26_get_main_class() );
	}

	/**
	 * Pages and archives have a plain <main>.
	 */
	public function test_main_class_elsewhere() {
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );
		$this->assertSame( 'site-main', iw26_get_main_class() );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'site-main', iw26_get_main_class() );
	}

	/**
	 * Pages get neither h-entry nor h-feed.
	 */
	public function test_body_classes_page() {
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );
		$classes = iw26_body_classes( array() );
		$this->assertNotContains( 'h-entry', $classes );
		$this->assertNotContains( 'h-feed', $classes );
		$this->assertContains( 'no-sidebar', $classes );
	}

	/**
	 * Posts in a list are marked as h-entry, keeping the classic hentry class too.
	 */
	public function test_post_classes_in_list() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->the_post_in_loop();
		$classes = iw26_post_classes( array( 'post', 'hentry' ) );
		$this->assertContains( 'h-entry', $classes );
		$this->assertSame( 1, count( array_keys( $classes, 'hentry', true ) ) );
	}

	/**
	 * On single posts the h-entry is on the body, so the article gets none.
	 */
	public function test_post_classes_single() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$classes = iw26_post_classes( array( 'post', 'hentry' ) );
		$this->assertNotContains( 'h-entry', $classes );
		$this->assertNotContains( 'hentry', $classes );
	}

	/**
	 * Avatars get u-photo.
	 */
	public function test_get_avatar_data_adds_u_photo() {
		$args = iw26_get_avatar_data( array(), 1 );
		$this->assertSame( array( 'u-photo' ), $args['class'] );
	}

	/**
	 * Avatars already marked u-featured don't also get u-photo.
	 */
	public function test_get_avatar_data_respects_u_featured() {
		$args = iw26_get_avatar_data( array( 'class' => array( 'u-featured' ) ), 1 );
		$this->assertSame( array( 'u-featured' ), $args['class'] );
	}

	/**
	 * Content is wrapped in e-content, with blank lines so wpautop adds the first paragraph.
	 */
	public function test_the_content_wraps_e_content() {
		$this->assertSame(
			"<div class=\"entry-content e-content\">\n\nHello\n\n</div>",
			iw26_the_content( 'Hello' )
		);
	}

	/**
	 * Empty content is not wrapped.
	 */
	public function test_the_content_empty() {
		$this->assertSame( '', iw26_the_content( '' ) );
	}

	/**
	 * After wpautop, the first paragraph has its opening tag inside e-content.
	 */
	public function test_the_content_with_wpautop() {
		$output = wpautop( iw26_the_content( "First\n\nSecond" ) );
		$this->assertStringContainsString( '<div class="entry-content e-content">', $output );
		$this->assertStringContainsString( '<p>First</p>', $output );
		$this->assertStringContainsString( '<p>Second</p>', $output );
	}

	/**
	 * Feeds are not wrapped.
	 */
	public function test_the_content_feed() {
		self::factory()->post->create();
		$this->go_to( get_feed_link() );
		$this->assertSame( 'Hello', iw26_the_content( 'Hello' ) );
	}

	/**
	 * Excerpts are wrapped in p-summary.
	 */
	public function test_the_excerpt_wraps_p_summary() {
		$this->assertSame( '<div class="entry-summary p-summary">Hello</div>', iw26_the_excerpt( 'Hello' ) );
	}

	/**
	 * Empty excerpts are not wrapped.
	 */
	public function test_the_excerpt_empty() {
		$this->assertSame( '', iw26_the_excerpt( '' ) );
	}

	/**
	 * Feeds are not wrapped.
	 */
	public function test_the_excerpt_feed() {
		self::factory()->post->create();
		$this->go_to( get_feed_link() );
		$this->assertSame( 'Hello', iw26_the_excerpt( 'Hello' ) );
	}

	/**
	 * Requests for a single object are recognised.
	 */
	public function test_is_404_singular() {
		$this->go_to( home_url( '/?name=does-not-exist' ) );
		$this->assertTrue( iw26_is_404_singular() );
		$this->assertFalse( iw26_is_404_date() );
	}

	/**
	 * Requests for a date are recognised.
	 */
	public function test_is_404_date() {
		$this->go_to( home_url( '/?year=1999&monthnum=1' ) );
		$this->assertTrue( iw26_is_404_date() );
		$this->assertFalse( iw26_is_404_singular() );
	}

	/**
	 * Tempus Fugit widgets get an icon before their title.
	 */
	public function test_widget_title_tempus_widgets() {
		$this->assertSame( iw26_get_icon( 'week' ) . 'This Week', iw26_widget_title( 'This Week', array(), 'tempus_thisweek_widget' ) );
		$this->assertSame( iw26_get_icon( 'day' ) . 'On This Day', iw26_widget_title( 'On This Day', array(), 'tempus_onthisday_widget' ) );
	}

	/**
	 * Other widget titles are unchanged.
	 */
	public function test_widget_title_other_widgets() {
		$this->assertSame( 'Archives', iw26_widget_title( 'Archives', array(), 'archives' ) );
	}

	/**
	 * The reply link text becomes an icon with screen-reader text.
	 */
	public function test_comment_reply_link_args() {
		$args = iw26_comment_reply_link_args( array( 'reply_text' => 'Reply' ), null, null );
		$this->assertSame( iw26_get_icon( 'reply' ) . '<span class="screen-reader-text">Reply</span>', $args['reply_text'] );
	}

	/**
	 * Posts link rels are added to the pagination links.
	 */
	public function test_posts_link_attributes() {
		$this->assertSame( 'rel="prev"', iw26_previous_posts_link_attributes( '' ) );
		$this->assertSame( 'class="x" rel="next"', iw26_next_posts_link_attributes( 'class="x"' ) );
	}

	/**
	 * Adjacent posts with a title are left to core.
	 */
	public function test_adjacent_post_link_titled() {
		$post = get_post( self::factory()->post->create( array( 'post_title' => 'Titled' ) ) );
		$this->assertSame( 'original', iw26_adjacent_post_link( 'original', '%link', '%title', $post, 'next' ) );
	}

	/**
	 * Untitled adjacent posts use their content, trimmed, as the link text.
	 */
	public function test_adjacent_post_link_untitled_uses_content() {
		if ( function_exists( 'kind_get_the_title' ) ) {
			$this->markTestSkipped( 'Post Kinds replaces the link text.' );
		}
		$post   = get_post(
			self::factory()->post->create(
				array(
					'post_title'   => '',
					'post_excerpt' => '',
					'post_content' => 'A note without a title',
				)
			)
		);
		$output = iw26_adjacent_post_link( '', '%link', '%title', $post, 'previous' );
		$this->assertSame( '<a href="' . get_permalink( $post ) . '" rel="prev">A note without a title</a>', $output );
	}

	/**
	 * Long untitled posts aren't cut mid-word: the navigation's CSS clamps them to two lines.
	 */
	public function test_adjacent_post_link_untitled_long() {
		if ( function_exists( 'kind_get_the_title' ) ) {
			$this->markTestSkipped( 'Post Kinds builds the link text.' );
		}
		$content = 'Walked the length of the boardwalk this morning while the fog lifted off the water';
		$post    = get_post(
			self::factory()->post->create(
				array(
					'post_title'   => '',
					'post_excerpt' => '',
					'post_content' => $content,
				)
			)
		);
		$this->assertStringContainsString( '>' . $content . '</a>', iw26_adjacent_post_link( '', '%link', '%title', $post, 'next' ) );
	}

	/**
	 * Post Kinds' generated title text is left alone without Post Kinds' kinds.
	 */
	public function test_kind_title_summary_other_posts() {
		$post = get_post( self::factory()->post->create( array( 'post_content' => 'Some text' ) ) );
		if ( function_exists( 'set_post_kind' ) ) {
			set_post_kind( $post->ID, 'reply' );
		}
		$this->assertSame( 'Cited page', iw26_kind_title_summary( 'Cited page', $post ) );
	}

	/**
	 * Untitled notes get their whole summary, without shortcodes, instead of Post Kinds'
	 * 40-character cut.
	 *
	 * @group plugins
	 */
	public function test_kind_title_summary_note() {
		if ( ! function_exists( 'set_post_kind' ) ) {
			$this->markTestSkipped( 'Needs Post Kinds.' );
		}
		$content = '[gallery ids="1"] Walked the length of the boardwalk this morning & watched the boats';
		$post    = get_post(
			self::factory()->post->create(
				array(
					'post_title'   => '',
					'post_excerpt' => '',
					'post_content' => $content,
				)
			)
		);
		set_post_kind( $post->ID, 'note' );
		$this->assertSame( 'Walked the length of the boardwalk this morning &amp; watched the boats', iw26_kind_title_summary( 'Walked the length of the bo...', $post ) );

		$link = iw26_adjacent_post_link( '', '%link', '%title', $post, 'next' );
		$this->assertStringContainsString( 'watched the boats', $link );
		$this->assertStringNotContainsString( '[gallery', $link );
		$this->assertFalse( has_filter( 'kind_get_the_title_content', 'iw26_kind_title_summary' ), 'Only while building the link.' );
	}

	/**
	 * Without an adjacent post, the output is unchanged.
	 */
	public function test_adjacent_post_link_no_post() {
		$this->assertSame( '', iw26_adjacent_post_link( '', '%link', '%title', null, 'next' ) );
	}

	/**
	 * The first term name of a taxonomy is returned.
	 */
	public function test_get_single_post_term_name() {
		$post_id = self::factory()->post->create();
		$term_id = self::factory()->category->create( array( 'name' => 'Example' ) );
		wp_set_post_categories( $post_id, array( $term_id ) );
		$this->assertSame( 'Example', iw26_get_single_post_term_name( 'category', $post_id ) );
	}

	/**
	 * Posts without terms, or an invalid taxonomy, return false.
	 */
	public function test_get_single_post_term_name_none() {
		$post_id = self::factory()->post->create();
		$this->assertFalse( iw26_get_single_post_term_name( 'post_tag', $post_id ) );
		$this->assertFalse( iw26_get_single_post_term_name( 'not_a_taxonomy', $post_id ) );
	}

	/**
	 * The privacy link uses the privacy page title.
	 */
	public function test_privacy_link() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Privacy',
			)
		);
		update_option( 'wp_page_for_privacy_policy', $page_id );
		$link = iw26_privacy_link( '', '' );
		$this->assertStringContainsString( 'rel="privacy-policy"', $link );
		$this->assertStringContainsString( '>Privacy</a>', $link );
	}

	/**
	 * Without a privacy page, the link is unchanged.
	 */
	public function test_privacy_link_without_page() {
		delete_option( 'wp_page_for_privacy_policy' );
		$this->assertSame( 'original', iw26_privacy_link( 'original', '' ) );
	}

	/**
	 * Sets up the first post of the current query.
	 *
	 * @return void
	 */
	private function the_post_in_loop() {
		global $wp_query;
		$wp_query->the_post();
	}
}
