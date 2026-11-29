<?php
/**
 * Tests for inc/template-tags.php.
 *
 * @package IW26
 */

/**
 * Tests the template tag helpers.
 */
class Test_IW26_Template_Tags extends WP_UnitTestCase {

	/**
	 * Sets predictable date and time formats.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
	}

	/**
	 * Single posts show the date and time.
	 */
	public function test_date_format_single_post() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame( 'F j, Y g:i a', iw26_date_format() );
	}

	/**
	 * Single posts in another time zone also show the time zone.
	 */
	public function test_date_format_single_post_other_timezone() {
		update_option( 'timezone_string', 'America/New_York' );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'geo_timezone', 'Asia/Tokyo' );
		$this->go_to( get_permalink( $post_id ) );
		$this->assertSame( 'F j, Y g:i a T', iw26_date_format() );
	}

	/**
	 * Non-date archives use the site date format.
	 */
	public function test_date_format_home() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'F j, Y', iw26_date_format() );
	}

	/**
	 * Day archives show the time.
	 */
	public function test_date_format_day_archive() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$this->assertSame( 'g:i a', iw26_date_format() );
	}

	/**
	 * Day archives show the time with plain permalinks too (?m=YYYYMMDD).
	 */
	public function test_date_format_day_archive_plain_permalinks() {
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$this->assertSame( 'g:i a', iw26_date_format() );
	}

	/**
	 * Month and year archives show the month and day.
	 */
	public function test_date_format_month_and_year_archives() {
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( get_month_link( 2020, 5 ) );
		$this->assertSame( 'M d', iw26_date_format() );
		$this->go_to( get_year_link( 2020 ) );
		$this->assertSame( 'M d', iw26_date_format() );
	}

	/**
	 * Date archives get a matching icon before the title.
	 */
	public function test_archive_title_date_archives() {
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( get_day_link( 2020, 5, 4 ) );
		$this->assertSame( iw26_get_icon( 'day' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
		$this->go_to( get_month_link( 2020, 5 ) );
		$this->assertSame( iw26_get_icon( 'month' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
		$this->go_to( get_year_link( 2020 ) );
		$this->assertSame( iw26_get_icon( 'time' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
	}

	/**
	 * Tag, category and author archives get a matching icon.
	 */
	public function test_archive_title_taxonomy_and_author_archives() {
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		$tag     = self::factory()->tag->create_and_get();
		$cat     = self::factory()->category->create_and_get();
		wp_set_post_tags( $post_id, array( $tag->name ) );
		wp_set_post_categories( $post_id, array( $cat->term_id ) );

		$this->go_to( get_tag_link( $tag ) );
		$this->assertSame( iw26_get_icon( 'tag' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
		$this->go_to( get_category_link( $cat ) );
		$this->assertSame( iw26_get_icon( 'category' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
		$this->go_to( get_author_posts_url( $user_id ) );
		$this->assertSame( iw26_get_icon( 'user' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
	}

	/**
	 * The Post Kinds photos archive gets the image icon.
	 */
	public function test_archive_title_kind_photos() {
		set_query_var( 'kind_photos', '1' );
		$this->assertSame( iw26_get_icon( 'image' ) . 'T', iw26_archive_title( 'T', 'T', '' ) );
		set_query_var( 'kind_photos', '' );
	}

	/**
	 * Other archives are unchanged.
	 */
	public function test_archive_title_other() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'T', iw26_archive_title( 'T', 'T', '' ) );
	}

	/**
	 * A titled post links with its title as p-name.
	 */
	public function test_post_link_titled() {
		if ( class_exists( 'Kind_Post' ) ) {
			$this->markTestSkipped( 'Post Kinds changes the link text.' );
		}
		$post_id = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$this->assertSame(
			'<a href="' . get_permalink( $post_id ) . '" class="p-name" rel="bookmark">Hello</a>',
			iw26_post_link( $post_id )
		);
	}

	/**
	 * An untitled post uses its excerpt, then its trimmed content.
	 */
	public function test_post_link_untitled() {
		if ( class_exists( 'Kind_Post' ) ) {
			$this->markTestSkipped( 'Post Kinds changes the link text.' );
		}
		$with_excerpt = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => 'The excerpt',
			)
		);
		$this->assertStringContainsString( '>The excerpt</a>', iw26_post_link( $with_excerpt ) );

		$long_content = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_excerpt' => '',
				'post_content' => str_repeat( 'word ', 20 ),
			)
		);
		$this->assertStringContainsString( '...</a>', iw26_post_link( $long_content ) );
	}

	/**
	 * The blog is categorized only when more than one category is in use.
	 */
	public function test_categorized_blog() {
		delete_transient( 'iw26_categories' );
		$this->assertFalse( iw26_categorized_blog() );

		$post_id = self::factory()->post->create();
		$cat     = self::factory()->category->create();
		wp_set_post_categories( $post_id, array( $cat ) );
		self::factory()->post->create();
		delete_transient( 'iw26_categories' );
		$this->assertTrue( iw26_categorized_blog() );
	}

	/**
	 * Without Tempus Fugit, core's week archives (?w=) are week archives, with the week icon.
	 */
	public function test_core_week_archive() {
		self::factory()->post->create( array( 'post_date' => '2020-05-04 10:00:00' ) );
		$this->go_to( home_url( '/?year=2020&w=19' ) );
		$this->assertTrue( iw26_is_week_archive() );
		$this->assertStringStartsWith( iw26_get_icon( 'week' ), iw26_archive_title( 'T', 'T', '' ) );
		$this->assertSame( 'M d', iw26_date_format() );
	}
}
