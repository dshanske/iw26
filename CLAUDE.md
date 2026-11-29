# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

IW26 is a classic (non-block) WordPress theme: an IndieWeb fork of Twenty Sixteen. Its purpose is to emit Microformats 2 markup (h-entry, h-card, e-content, p-summary, etc.) and integrate with the IndieWeb plugin ecosystem: Post Kinds, Simple Location, Syndication Links, Semantic Linkbacks. It is also tested on ClassicPress. The theme is deployed live from this checkout (`wp-content/themes/iw26` on a dev site), and there is no test suite.

## Commands

All tooling is Composer/PHP; there is no npm. Run `composer install` first (`vendor/` is gitignored).

- Build CSS: `composer build` compiles `sass/default.scss` with scssphp (`bin/build-css.php`) into `css/default.css` (expanded, with source map) and `css/default.min.css`. `composer build:dev` writes only the expanded file. Commit the compiled CSS with any SCSS change.
- PHP lint (WPCS 3 + PHPCompatibilityWP via `phpcs.xml`): `composer lint`, or `vendor/bin/phpcs path/to/file.php` for one file. `composer lint:fix` runs phpcbf.
- Translations: `composer makepot` (needs WP-CLI) regenerates `languages/iw26.pot`.
- Tests: `composer test` runs PHPUnit; `vendor/bin/phpunit --filter test_name` runs one test. `WP_TESTS_DIR` must point at a test library:
  - ClassicPress (local, primary): `bin/install-cp-tests.sh <db> <user> <pass> [host] [cp-version] true`. On the cpdev site, tests use the `cpdev` database with the `cptests_` table prefix (the site's own tables are `cpdev_`), so pass `true` to skip database creation.
  - WordPress: `bin/install-wp-tests.sh` with the same arguments (it uses the `wptests_` prefix). CI uses this. Run both locally before pushing: WordPress's test case removes html5 theme support after every test, and other global resets differ, so tests can pass on ClassicPress and fail on WordPress.
- Plugin tests: `bin/install-test-plugins.sh <dir>` downloads the latest IndieWeb, Webmention, Simple Location, Syndication Links, Post Kinds and Tempus Fugit from WordPress.org; `IW26_TEST_PLUGINS_DIR=<dir> composer test:plugins` runs the whole suite with them active, plus tests in `@group plugins` (excluded from the default run). Tests that only apply without a plugin skip themselves.
- CI (`.github/workflows/ci.yml`) runs on pull requests only, and every job blocks: phpcs (`phpcs.xml`, WPCS 3), CPCS (ClassicPress' review ruleset, adapted to WPCS 3), Theme Check on the release archive (`git archive`, honouring `.gitattributes` export-ignore; `bin/check-theme-check.php` decides what fails), a check that `css/` matches `composer build`, PHPUnit on PHP 7.4–8.5 against the latest WordPress, and the plugin run on PHP 8.3.
- Code must pass phpcs with no errors or warnings. Every function and file has a docblock (`@package IW26`, `@since 1.0.0` for existing code). Theme helpers that return already-escaped HTML are listed under `customAutoEscapedFunctions` in `phpcs.xml`; templates print icons with `iw26_the_icon()` so CPCS, which doesn't know that list, passes too.
- Build tools need PHP 8.1+ (scssphp 2), so `composer.json` pins `config.platform.php` to 8.1. The theme itself supports PHP 7.4.

Prefer HTML5 and CSS over JavaScript (semantic elements, native lazy loading, CSS grid and flexbox, `:hover`/`:focus-within`, `@media (hover: none)`). Where JavaScript is unavoidable, use plain JavaScript, as little as possible: no jQuery or libraries. (`js/functions.js` and `js/keyboard-image-navigation.js` still depend on jQuery.)

Every helper function needs a PHPUnit test in `tests/test-*.php`. Tests for known bugs are marked incomplete with the issue number.

`readme.txt` and `readme.md` are maintained separately; keep them in sync by hand.

## Architecture

**Styles.** The front end loads `css/default.min.css`, compiled from `sass/` (partials grouped into `content/`, `media/`, `navigation/`, `queries/`). There are no block editor styles or features: ClassicPress has no block editor. The root `style.css` holds only the theme header and is not enqueued. After any SCSS change, rebuild both compiled outputs and commit them.

**Versions.** Headers declare `Requires CP: 2.7`, `Requires at least: 6.2` (ClassicPress reports WordPress 6.2.x, so never raise it) and `Requires PHP: 7.4`. `iw26_add_html5_support()` registers HTML5 only on WordPress 6.3+; ClassicPress always uses HTML5 and warns if a theme declares it.

**PHP layout.** `functions.php` handles theme setup, enqueues, and widgets, and requires the files in `inc/`:
- `template-functions.php`: filters on WordPress output. This is where most microformats work lives: body/post classes, wrapping `the_content` in `div.entry-content.e-content`, wrapping `the_excerpt` in `p-summary`, avatar data, adjacent-post and pagination markup, and SVG icon helpers.
- `template-tags.php`: template tags called from templates, such as `iw26_post_thumbnail()` and entry meta.
- `plugin-support.php`: helpers for each supported plugin (h-cards, comments, locations and venues, syndication links, post kinds, week archives). Plugins that offer it are told the theme places their output itself through `add_theme_support()` in `iw26_setup()` (`simple-location`, `syndication-links`).
- `customizer.php`; `class-iw26-comment-walker.php`.

**h-cards.** `iw26_get_author_hcard()` / `iw26_the_author_hcard()` (`inc/plugin-support.php`) render the IndieWeb plugin's `\Indieweb\Hcard\User::hcard()`, falling back to `template-parts/biography.php`. `iw26_get_representative_author_id()` picks the front page's author. Some posts have `post_author` 0 (Micropub), which core's `is_multi_author()` counts as an author.

**Microformats root.** Lists of posts put `h-feed hfeed` on `<body>`. Single posts and attachments put `h-entry hentry` on `<main>` (`iw26_get_main_class()`), venues `h-card`: `<main>` holds the post, its comments and navigation but not the sidebar, whose widgets would otherwise parse as properties. Single pages and a static front page link to the main feed with `<link rel="alternate" type="text/mf2+html">` (`iw26_feed_header()`, `iw26_get_h_feed_url()`) for h-feed discovery. `tests/test-mf2.php` renders templates and checks the parsed structure with php-mf2; extend it with any markup change.

**Sidebar.** `iw26_has_sidebar()` decides whether the sidebar shows: never without widgets or on pages other than the front page; on single posts, per the Customizer's "Sidebar on single posts" setting (`iw26_single_sidebar`: show, hide on articles, hide). The `no-sidebar` body class (which widens the layout) and `sidebar.php` both use it; filter `iw26_has_sidebar`.

**Photo grids.** `iw26_the_photo_grid()` renders Post Kinds' photo archives as justified rows (each `li` carries `--ratio`; CSS only). `/kind/photo/` (`taxonomy-kind-photo.php`, mode `post`): an h-feed of h-entry, one photo per post as its u-photo. `/photos/` (`kind-photos.php`, mode `all`): a photo feed, an h-feed of h-item, one per photo, with u-photo, u-url to its post, p-name, dt-published and p-location. Tiles pass `kind-photo-thumbnail` so Post Kinds doesn't add its own u-photo.

**Comments.** `IW26_Comment_Walker` (`inc/class-iw26-comment-walker.php`) is set on `wp_list_comments_args` at priority 10, after the Webmention plugin sets its walker at 5. It extends `\Webmention\Comment_Walker` when that plugin is active (the parent class is chosen when the file loads), leaves comments with `protocol` meta `webmention` to it, and marks up all other comments as `h-cite p-comment`. `iw26_get_comments_count()` leaves out reactions the plugin shows separately as facepiles.

**Templates are kind-driven.** List templates (`index.php`, `archive.php`, `author.php`, `front-page.php`) call `get_template_part( 'template-parts/content', get_post_kind() )` when Post Kinds is active. They fall back to post formats, or to plain `content` when it isn't. Custom templates exist for the kind-photo taxonomy (`kind-photos.php`, `taxonomy-kind-photo.php`), Simple Location venues (`single-venue.php`, `template-parts/content-venue.php`, `page-location.php`), and `hcard.php`. Always guard plugin calls with `class_exists` / `function_exists`, because each plugin is optional.

**`the_content` filter priority is load-bearing.** `iw26_the_content` runs at priority 1 so that plugin additions such as Post Kinds response context, maps, and syndication links end up *outside* `e-content`. The `\n\n` padding around the content exists so that `wpautop` (priority 10) still produces the first `<p>`. Recent commits iterated on exactly this, so check rendered output whenever you change priorities here.

**Icons.** Inline SVGs are read from `svg/<name>.svg` via `iw26_get_icon( $name )` (Genericons Neue).

**Naming.** New functions use the `iw26_` prefix and the `iw26` text domain. Some inherited Twenty Sixteen names and docblocks (`@since Twenty Sixteen`) remain.
