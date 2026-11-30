<?php
/**
 * Integration tests: render the theme's templates and parse them with php-mf2.
 *
 * @package IW26
 */

/**
 * Checks the Microformats 2 structure of rendered pages.
 */
class Test_IW26_Mf2 extends WP_UnitTestCase {

	/**
	 * Author of the test posts.
	 *
	 * @var int
	 */
	private $author_id;

	/**
	 * Template parts that get_header(), get_sidebar() and get_footer() include once only.
	 *
	 * @var string[]
	 */
	private static $parts = array( 'header.php', 'sidebar.php', 'sidebar-content-bottom.php', 'footer.php' );

	/**
	 * Includes the header, sidebars and footer once, discarding the output.
	 *
	 * Core includes them with require_once, so after the first page they would never
	 * render again. With them already included, the actions added in set_up() render
	 * a fresh copy for every page instead.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		ob_start();
		foreach ( self::$parts as $part ) {
			require_once get_stylesheet_directory() . '/' . $part;
		}
		ob_end_clean();
	}

	/**
	 * Renders the header, sidebar or footer each time a template asks for it.
	 */
	private function render_parts_every_time() {
		$load = static function ( $file ) {
			if ( file_exists( get_template_directory() . '/' . $file ) ) {
				load_template( get_template_directory() . '/' . $file, false );
			}
		};
		add_action(
			'get_header',
			static function () use ( $load ) {
				$load( 'header.php' );
			}
		);
		add_action(
			'get_sidebar',
			static function ( $name ) use ( $load ) {
				$load( $name ? "sidebar-{$name}.php" : 'sidebar.php' );
			}
		);
		add_action(
			'get_footer',
			static function () use ( $load ) {
				$load( 'footer.php' );
			}
		);
	}

	/**
	 * Uses pretty permalinks and creates an author with a URL.
	 */
	public function set_up() {
		parent::set_up();
		$this->render_parts_every_time();
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		create_initial_taxonomies();
		flush_rewrite_rules( false );
		$this->author_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Jo Example',
				'user_url'     => 'https://jo.example/',
			)
		);
		// The IndieWeb plugin turns single-author mode on by default.
		update_option( 'iw_single_author', 0 );
	}

	/**
	 * Puts widgets in the main sidebar.
	 *
	 * @param string[] $widget_ids Widget IDs, such as 'text-2'.
	 */
	private function set_sidebar_widgets( $widget_ids ) {
		// Instances are registered on widgets_init from the options as they were then.
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			$widget->_register();
		}
		wp_set_sidebars_widgets( array( 'sidebar-1' => $widget_ids ) );
		$GLOBALS['_wp_sidebars_widgets'] = array(); // Cached by wp_get_sidebars_widgets().
	}

	/**
	 * Renders a template file for the current query.
	 *
	 * @param string $file Template file, relative to the theme.
	 * @return string HTML.
	 */
	private function render( $file ) {
		$GLOBALS['wp_stylesheet_path'] = get_stylesheet_directory();
		$GLOBALS['wp_template_path']   = get_template_directory();
		remove_all_actions( 'wp_footer' );
		ob_start();
		load_template( get_template_directory() . '/' . $file, false );
		return ob_get_clean();
	}

	/**
	 * Visits a URL, renders a template and parses it.
	 *
	 * @param string $url  URL to visit.
	 * @param string $file Template file.
	 * @return array Parsed microformats.
	 */
	private function parse( $url, $file ) {
		$this->go_to( $url );
		return Mf2\parse( $this->render( $file ), $url );
	}

	/**
	 * Returns the top-level items of one type.
	 *
	 * @param array  $mf2  Parsed microformats.
	 * @param string $type Type, such as 'h-entry'.
	 * @return array[]
	 */
	private function items_of_type( $mf2, $type ) {
		return array_values(
			array_filter(
				$mf2['items'],
				static function ( $item ) use ( $type ) {
					return in_array( $type, $item['type'], true );
				}
			)
		);
	}

	/**
	 * Creates a published post by the test author.
	 *
	 * @param array $args Post arguments.
	 * @return int Post ID.
	 */
	private function create_post( $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_author'  => $this->author_id,
					'post_date'    => '2020-05-04 10:00:00',
					'post_content' => 'Post content here.',
				),
				$args
			)
		);
	}

	/**
	 * A single post is one h-entry with url, published, author and content.
	 */
	public function test_single_post_h_entry() {
		$post_id = $this->create_post( array( 'post_title' => 'An article' ) );
		if ( function_exists( 'get_post_kind_slug' ) ) {
			wp_set_object_terms( $post_id, 'article', 'kind' );
		}
		$mf2     = $this->parse( get_permalink( $post_id ), 'single.php' );
		$entries = $this->items_of_type( $mf2, 'h-entry' );

		$this->assertCount( 1, $entries );
		$props = $entries[0]['properties'];
		$this->assertSame( array( 'An article' ), $props['name'] );
		$this->assertContains( get_permalink( $post_id ), $props['url'] );
		$this->assertStringStartsWith( '2020-05-04', $props['published'][0] );
		$this->assertSame( 'Post content here.', trim( $props['content'][0]['value'] ) );
		$this->assertStringNotContainsString( 'Posted on', $props['content'][0]['html'], 'Entry meta is outside e-content.' );
		$this->assertSame( array( 'h-card' ), $props['author'][0]['type'] );
		$this->assertSame( array( 'Jo Example' ), $props['author'][0]['properties']['name'] );
	}

	/**
	 * Untitled posts, such as notes, have no name, so they aren't parsed as articles.
	 */
	public function test_untitled_post_has_no_name() {
		$post_id = $this->create_post( array( 'post_title' => '' ) );
		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertCount( 1, $entries );
		$this->assertArrayNotHasKey( 'name', $entries[0]['properties'] );
	}

	/**
	 * Comments are p-comment h-cite properties of the post's h-entry.
	 */
	public function test_comments_are_h_cite() {
		$post_id = $this->create_post( array( 'post_title' => 'With a comment' ) );
		self::factory()->comment->create(
			array(
				'comment_post_ID'    => $post_id,
				'comment_author'     => 'Commenter',
				'comment_author_url' => 'https://commenter.example/',
				'comment_content'    => 'Nice post',
			)
		);
		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertCount( 1, $entries );
		$comments = $entries[0]['properties']['comment'];
		$this->assertCount( 1, $comments );
		$this->assertSame( array( 'h-cite' ), $comments[0]['type'] );
		$this->assertSame( array( 'Commenter' ), $comments[0]['properties']['author'][0]['properties']['name'] );
		$this->assertSame( 'Nice post', trim( $comments[0]['properties']['content'][0]['value'] ) );
		$this->assertArrayHasKey( 'published', $comments[0]['properties'] );
	}

	/**
	 * The sidebar isn't part of a single post's h-entry.
	 */
	public function test_sidebar_outside_h_entry() {
		update_option( 'widget_text', array( 2 => array( 'text' => '<div class="h-card"><a class="u-url p-name" href="https://sidebar.example/">Sidebar card</a></div>' ) ) );
		$this->set_sidebar_widgets( array( 'text-2' ) );
		$post_id = $this->create_post( array( 'post_title' => 'Sidebar test' ) );
		$mf2     = $this->parse( get_permalink( $post_id ), 'single.php' );
		$entries = $this->items_of_type( $mf2, 'h-entry' );
		$this->assertCount( 1, $entries );
		$this->assertStringNotContainsString( 'sidebar.example', wp_json_encode( $entries[0] ) );
		$this->assertCount( 1, $this->items_of_type( $mf2, 'h-card' ), 'The sidebar card is its own top-level item.' );
	}

	/**
	 * An archive is an h-feed of h-entry children.
	 */
	public function test_archive_h_feed() {
		$this->create_post( array( 'post_title' => 'First' ) );
		$this->create_post( array( 'post_title' => 'Second' ) );
		$feeds = $this->items_of_type( $this->parse( get_year_link( 2020 ), 'archive.php' ), 'h-feed' );
		$this->assertCount( 1, $feeds );
		$entries = array_filter(
			$feeds[0]['children'],
			static function ( $child ) {
				return in_array( 'h-entry', $child['type'], true );
			}
		);
		$this->assertCount( 2, $entries );
		foreach ( $entries as $entry ) {
			$this->assertArrayHasKey( 'url', $entry['properties'] );
			$this->assertArrayHasKey( 'published', $entry['properties'] );
		}
	}

	/**
	 * The front page is an h-feed of recent posts, with the representative h-card as its author.
	 */
	public function test_front_page_h_feed() {
		$this->create_post( array( 'post_title' => 'Recent' ) );
		$feeds = $this->items_of_type( $this->parse( home_url( '/' ), 'front-page.php' ), 'h-feed' );
		$this->assertCount( 1, $feeds );
		$this->assertCount( 1, $feeds[0]['children'] );
		$this->assertSame( array( 'h-entry' ), $feeds[0]['children'][0]['type'] );
		$author = $feeds[0]['properties']['author'][0];
		$this->assertSame( array( 'h-card' ), $author['type'] );
		$this->assertSame( array( 'Jo Example' ), $author['properties']['name'] );
	}

	/**
	 * Syndication links are u-syndication of the h-entry, outside its content.
	 *
	 * @group plugins
	 */
	public function test_syndication_links() {
		$post_id = $this->create_post( array( 'post_title' => 'Syndicated' ) );
		update_post_meta( $post_id, 'mf2_syndication', array( 'https://social.example/@jo/1' ) );
		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertContains( 'https://social.example/@jo/1', $entries[0]['properties']['syndication'] );
		$this->assertStringNotContainsString( 'social.example', $entries[0]['properties']['content'][0]['html'] );
	}

	/**
	 * A post's location is its p-location h-adr.
	 *
	 * @group plugins
	 */
	public function test_post_location() {
		$post_id = $this->create_post( array( 'post_title' => 'Located' ) );
		set_post_geodata( $post_id, 'latitude', 40.7128 );
		set_post_geodata( $post_id, 'longitude', -74.0060 );
		set_post_geodata( $post_id, 'address', 'New York, NY' );
		set_post_geodata( $post_id, 'visibility', 'public' );
		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertSame( array( 'h-adr' ), $entries[0]['properties']['location'][0]['type'] );
	}

	/**
	 * A venue page is one h-card with name and url, and the sidebar author widget isn't part of it.
	 *
	 * @group plugins
	 */
	public function test_venue_h_card() {
		update_option( 'widget_hcard_widget', array( 2 => array() ) );
		$this->set_sidebar_widgets( array( 'hcard_widget-2' ) );
		update_option( 'iw_single_author', 1 );
		update_option( 'iw_default_author', $this->author_id );
		$venue_id = self::factory()->post->create(
			array(
				'post_type'  => 'venue',
				'post_title' => 'Corner Cafe',
			)
		);
		update_post_meta( $venue_id, 'venue_url', 'https://cafe.example/' );
		$cards = $this->items_of_type( $this->parse( get_permalink( $venue_id ), 'single-venue.php' ), 'h-card' );
		$this->assertCount( 2, $cards, 'The venue and, separately, the author widget.' );
		$venue = array_values(
			array_filter(
				$cards,
				static function ( $card ) {
					return in_array( 'Corner Cafe', $card['properties']['name'] ?? array(), true );
				}
			)
		);
		$this->assertCount( 1, $venue );
		$this->assertContains( 'https://cafe.example/', $venue[0]['properties']['url'] );
		$this->assertArrayNotHasKey( 'author', $venue[0]['properties'] );
	}

	/**
	 * A reply's in-reply-to is a property of the h-entry, outside its content.
	 *
	 * @group plugins
	 */
	public function test_reply_context() {
		$post_id = $this->create_post( array( 'post_title' => '' ) );
		wp_set_object_terms( $post_id, 'reply', 'kind' );
		$kind_post = new Kind_Post( $post_id );
		$kind_post->set(
			'in-reply-to',
			array(
				'url'  => 'https://other.example/post',
				'name' => 'Their post',
			)
		);
		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertCount( 1, $entries );
		$this->assertSame( array( 'https://other.example/post' ), $entries[0]['properties']['in-reply-to'][0]['properties']['url'] );
		$this->assertStringNotContainsString( 'other.example', $entries[0]['properties']['content'][0]['html'] );
	}

	/**
	 * Returns the URLs a page points to with rel="alternate" type="text/mf2+html".
	 *
	 * @param array $mf2 Parsed page.
	 * @return string[]
	 */
	private function mf2_alternates( $mf2 ) {
		$urls = array();
		foreach ( $mf2['rel-urls'] as $url => $info ) {
			if ( in_array( 'alternate', $info['rels'], true ) && 'text/mf2+html' === ( $info['type'] ?? '' ) ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Finds the h-feed for a page as a consumer would (https://microformats.org/wiki/h-feed#Discovery):
	 * follow rel=alternate text/mf2+html links, else look at the page's own top-level items.
	 *
	 * @param string $url  Page URL.
	 * @param string $file Template for the page.
	 * @return array|null The first h-feed found, with the URL it was found at, or null.
	 */
	private function discover_h_feed( $url, $file ) {
		$mf2 = $this->parse( $url, $file );
		foreach ( $this->mf2_alternates( $mf2 ) as $alternate ) {
			$this->go_to( $alternate );
			$template = is_front_page() ? 'front-page.php' : 'index.php';
			$feeds    = $this->items_of_type( Mf2\parse( $this->render( $template ), $alternate ), 'h-feed' );
			if ( $feeds ) {
				return array( 'url' => $alternate ) + $feeds[0];
			}
		}
		$feeds = $this->items_of_type( $mf2, 'h-feed' );
		return $feeds ? array( 'url' => $url ) + $feeds[0] : null;
	}

	/**
	 * From a single post, the home page's h-feed is found, named after the site.
	 */
	public function test_h_feed_discovery_from_post() {
		$post_id = $this->create_post( array( 'post_title' => 'Discover my feed' ) );
		$feed    = $this->discover_h_feed( get_permalink( $post_id ), 'single.php' );
		$this->assertNotNull( $feed );
		$this->assertSame( home_url( '/' ), $feed['url'] );
		$this->assertSame( array( get_bloginfo( 'name' ) ), $feed['properties']['name'] );
		$this->assertSame( array( home_url( '/' ) ), $feed['properties']['url'] );
		$this->assertNotEmpty( $feed['children'] );
	}

	/**
	 * With a static front page, posts and the front page point to the posts page, which is the h-feed.
	 */
	public function test_h_feed_discovery_with_posts_page() {
		$front = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Welcome',
			)
		);
		$posts = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Blog',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $posts );
		$post_id = $this->create_post( array( 'post_title' => 'On the blog' ) );

		$this->assertSame( get_permalink( $posts ), iw26_get_h_feed_url() );
		$this->assertSame( array( get_permalink( $posts ) ), $this->mf2_alternates( $this->parse( home_url( '/' ), 'front-page.php' ) ) );

		$feed = $this->discover_h_feed( get_permalink( $post_id ), 'single.php' );
		$this->assertNotNull( $feed );
		$this->assertSame( get_permalink( $posts ), $feed['url'] );
		$this->assertSame( array( get_permalink( $posts ) ), $feed['properties']['url'] );
	}

	/**
	 * Archives are their own h-feed, with a name and URL, and need no alternate link.
	 */
	public function test_archive_is_its_own_h_feed() {
		$this->create_post( array( 'post_title' => 'Archived' ) );
		$mf2 = $this->parse( get_year_link( 2020 ), 'archive.php' );
		$this->assertSame( array(), $this->mf2_alternates( $mf2 ) );
		$feed = $this->discover_h_feed( get_year_link( 2020 ), 'archive.php' );
		$this->assertSame( get_year_link( 2020 ), $feed['url'] );
		$this->assertArrayHasKey( 'name', $feed['properties'] );
		$this->assertSame( array( get_year_link( 2020 ) ), $feed['properties']['url'] );
	}

	/**
	 * The author archive's h-feed has a name and URL, though it shows an h-card instead of a title.
	 */
	public function test_author_archive_h_feed() {
		$this->create_post( array( 'post_title' => 'By Jo' ) );
		$feeds = $this->items_of_type( $this->parse( get_author_posts_url( $this->author_id ), 'author.php' ), 'h-feed' );
		$this->assertCount( 1, $feeds );
		$this->assertStringContainsString( 'Jo Example', $feeds[0]['properties']['name'][0] );
		$this->assertSame( array( get_author_posts_url( $this->author_id ) ), $feeds[0]['properties']['url'] );
		$this->assertSame( array( 'h-entry' ), $feeds[0]['children'][0]['type'] );
	}

	/**
	 * Later pages of an archive name the archive's first page as the feed URL.
	 */
	public function test_paged_archive_feed_url() {
		update_option( 'posts_per_page', 1 );
		$this->create_post( array( 'post_title' => 'One' ) );
		$this->create_post( array( 'post_title' => 'Two' ) );
		$this->go_to( get_year_link( 2020 ) . 'page/2/' );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );
		$this->assertSame( get_year_link( 2020 ), iw26_get_archive_url() );
	}

	/**
	 * Creates a published post with photos, for Post Kinds' photo archives.
	 *
	 * @param string $kind   Kind slug.
	 * @param int    $photos Optional. Number of photos. Default 1.
	 * @return int Post ID.
	 */
	private function create_photo_post( $kind, $photos = 1 ) {
		$post_id = $this->create_post( array( 'post_title' => '' ) );
		$urls    = array();
		for ( $i = 0; $i < $photos; $i++ ) {
			$urls[] = wp_get_attachment_url( self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id ) );
		}
		wp_set_object_terms( $post_id, $kind, 'kind' );
		update_post_meta( $post_id, 'mf2_photo', $urls );
		update_post_meta( $post_id, '_kind_has_photo', 1 );
		return $post_id;
	}

	/**
	 * The photo kind archive is an h-feed of h-entry posts, each with its photo as u-photo.
	 *
	 * @group plugins
	 */
	public function test_photo_kind_archive() {
		$this->create_photo_post( 'photo' );
		$this->create_photo_post( 'photo' );
		$feeds = $this->items_of_type( $this->parse( get_term_link( 'photo', 'kind' ), 'taxonomy-kind-photo.php' ), 'h-feed' );
		$this->assertCount( 1, $feeds );
		$this->assertCount( 2, $feeds[0]['children'] );
		foreach ( $feeds[0]['children'] as $entry ) {
			$this->assertSame( array( 'h-entry' ), $entry['type'] );
			$this->assertCount( 1, $entry['properties']['photo'] );
			$this->assertArrayHasKey( 'url', $entry['properties'] );
			$this->assertArrayHasKey( 'published', $entry['properties'] );
			$this->assertArrayNotHasKey( 'name', $entry['properties'], 'Photo posts have no title, so no name is implied from the caption.' );
		}
	}

	/**
	 * The archive of every photo is a photo feed: an h-feed of h-item photos, one per photo.
	 *
	 * @group plugins
	 */
	public function test_photos_archive_is_photo_feed() {
		$post_id = $this->create_photo_post( 'note', 2 );
		$this->create_photo_post( 'photo' );
		$this->go_to( home_url( '/?kind_photos=1' ) );
		$mf2   = Mf2\parse( $this->render( 'kind-photos.php' ), home_url( '/?kind_photos=1' ) );
		$feeds = $this->items_of_type( $mf2, 'h-feed' );
		$this->assertCount( 1, $feeds );
		$this->assertSame( array( 'Photos' ), $feeds[0]['properties']['name'] );
		$this->assertCount( 3, $feeds[0]['children'] );
		foreach ( $feeds[0]['children'] as $item ) {
			$this->assertSame( array( 'h-item' ), $item['type'] );
			$this->assertCount( 1, $item['properties']['photo'] );
			$this->assertArrayHasKey( 'name', $item['properties'] );
			$this->assertArrayHasKey( 'published', $item['properties'] );
		}
		$urls = array_map(
			static function ( $item ) {
				return $item['properties']['url'][0];
			},
			$feeds[0]['children']
		);
		$this->assertSame( 2, count( array_keys( $urls, get_permalink( $post_id ), true ) ), 'Both photos link to their post.' );
	}

	/**
	 * Single posts show previous and next right after the post, before comments, and the
	 * links add nothing to the h-entry.
	 */
	public function test_post_navigation_before_comments() {
		$older_id = self::factory()->post->create(
			array(
				'post_author' => $this->author_id,
				'post_title'  => 'An older post',
				'post_date'   => '2020-05-03 10:00:00',
			)
		);
		$post_id  = self::factory()->post->create(
			array(
				'post_author'    => $this->author_id,
				'post_title'     => 'The current post',
				'post_date'      => '2020-05-04 10:00:00',
				'comment_status' => 'open',
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		$html = $this->render( 'single.php' );
		$nav  = strpos( $html, 'class="navigation post-navigation"' );

		$this->assertNotFalse( $nav );
		$this->assertLessThan( strpos( $html, 'id="comments"' ), $nav );
		$this->assertGreaterThan( strpos( $html, '</article>' ), $nav );
		$this->assertStringContainsString( '<span class="meta-nav" aria-hidden="true">&larr;&nbsp;', $html );
		$this->assertStringContainsString( '<span class="post-title">An older post</span>', $html );

		$entries = $this->items_of_type( $this->parse( get_permalink( $post_id ), 'single.php' ), 'h-entry' );
		$this->assertCount( 1, $entries );
		$this->assertContains( get_permalink( $post_id ), $entries[0]['properties']['url'] );
		$this->assertNotContains( get_permalink( $older_id ), $entries[0]['properties']['url'] );
	}
}
