<?php
/**
 * Tests for when the sidebar shows, and the "Sidebar on single posts" setting.
 *
 * @package IW26
 */

/**
 * Tests iw26_has_sidebar(), the no-sidebar body class and the setting's sanitizer.
 */
class Test_IW26_Sidebar extends WP_UnitTestCase {

	/**
	 * Puts a widget in the main sidebar.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'widget_search', array( 2 => array( 'title' => '' ) ) );
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			$widget->_register();
		}
		wp_set_sidebars_widgets( array( 'sidebar-1' => array( 'search-2' ) ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();
	}

	/**
	 * Without widgets there is no sidebar.
	 */
	public function test_no_widgets() {
		wp_set_sidebars_widgets( array( 'sidebar-1' => array() ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( iw26_has_sidebar() );
		$this->assertContains( 'no-sidebar', iw26_body_classes( array() ) );
	}

	/**
	 * Archives show the sidebar; pages other than the front page don't.
	 */
	public function test_archives_and_pages() {
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( iw26_has_sidebar() );
		$this->assertNotContains( 'no-sidebar', iw26_body_classes( array() ) );

		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );
		$this->assertFalse( iw26_has_sidebar() );
		$this->assertContains( 'no-sidebar', iw26_body_classes( array() ) );
	}

	/**
	 * By default, single posts show the sidebar.
	 */
	public function test_single_post_default() {
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_title' => 'An article' ) ) ) );
		$this->assertTrue( iw26_has_sidebar() );
	}

	/**
	 * "Hide" hides it on every single post.
	 */
	public function test_single_post_hide() {
		set_theme_mod( 'iw26_single_sidebar', 'hide' );
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_title' => '' ) ) ) );
		$this->assertFalse( iw26_has_sidebar() );
		$this->assertContains( 'no-sidebar', iw26_body_classes( array() ) );
	}

	/**
	 * "Hide on articles" hides it on posts that show a title, and keeps it on the rest.
	 */
	public function test_single_post_hide_on_articles() {
		set_theme_mod( 'iw26_single_sidebar', 'articles' );
		$article = self::factory()->post->create( array( 'post_title' => 'An article' ) );
		$note    = self::factory()->post->create( array( 'post_title' => '' ) );
		if ( function_exists( 'get_post_kind_slug' ) ) {
			wp_set_object_terms( $article, 'article', 'kind' );
			wp_set_object_terms( $note, 'note', 'kind' );
		}
		$this->go_to( get_permalink( $article ) );
		$this->assertFalse( iw26_has_sidebar() );
		$this->go_to( get_permalink( $note ) );
		$this->assertTrue( iw26_has_sidebar() );
	}

	/**
	 * With Post Kinds, a titled note isn't an article, so it keeps the sidebar.
	 *
	 * @group plugins
	 */
	public function test_titled_note_is_not_an_article() {
		set_theme_mod( 'iw26_single_sidebar', 'articles' );
		$note = self::factory()->post->create( array( 'post_title' => 'A note with a title' ) );
		wp_set_object_terms( $note, 'note', 'kind' );
		$this->go_to( get_permalink( $note ) );
		$this->assertTrue( iw26_has_sidebar() );
	}

	/**
	 * The setting doesn't affect archives.
	 */
	public function test_setting_ignores_archives() {
		set_theme_mod( 'iw26_single_sidebar', 'hide' );
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( iw26_has_sidebar() );
	}

	/**
	 * Child themes can override the decision.
	 */
	public function test_filter() {
		add_filter( 'iw26_has_sidebar', '__return_false' );
		self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( iw26_has_sidebar() );
	}

	/**
	 * Only the listed choices are saved.
	 */
	public function test_sanitize_single_sidebar() {
		$this->assertSame( 'articles', iw26_sanitize_single_sidebar( 'articles' ) );
		$this->assertSame( 'hide', iw26_sanitize_single_sidebar( 'hide' ) );
		$this->assertSame( 'show', iw26_sanitize_single_sidebar( 'sometimes' ) );
	}

	/**
	 * Featured images are centred whether or not there is a sidebar.
	 */
	public function test_featured_images_centred() {
		$this->assertStringContainsString( '.post-thumbnail img{display:block;margin:0 auto}', file_get_contents( get_template_directory() . '/css/default.min.css' ) );
	}
}
