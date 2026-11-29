<?php
/**
 * Twenty Sixteen Customizer functionality
 *
 * @package IW26
 * @since 1.0.0
 */

/**
 * Sets up the WordPress core custom header and custom background features.
 *
 * @since 1.0.0
 *
 * @see iw26_header_style()
 */
function iw26_custom_header_and_background() {
	/**
	 * Filter the arguments used when adding 'custom-header' support in Twenty Sixteen.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     An array of custom-header support arguments.
	 *
	 *     @type string $default-text-color Default color of the header text.
	 *     @type int      $width            Width in pixels of the custom header image. Default 1200.
	 *     @type int      $height           Height in pixels of the custom header image. Default 280.
	 *     @type bool     $flex-height      Whether to allow flexible-height header images. Default true.
	 *     @type callable $wp-head-callback Callback function used to style the header image and text
	 *                                      displayed on the blog.
	 * }
	 */
	add_theme_support(
		'custom-header',
		apply_filters(
			'iw26_custom_header_args',
			array(
				'width'                  => 1200,
				'height'                 => 280,
				'flex-height'            => true,
				'wp-head-callback'       => 'iw26_header_style',
			)
		)
	);
}
add_action( 'after_setup_theme', 'iw26_custom_header_and_background' );

if ( ! function_exists( 'iw26_header_style' ) ) :
	/**
	 * Styles the header text displayed on the site.
	 *
	 * Create your own iw26_header_style() function to override in a child theme.
	 *
	 * @since 1.0.0
	 *
	 * @see iw26_custom_header_and_background().
	 */
	function iw26_header_style() {
		// If the header text option is untouched, let's bail.
		if ( display_header_text() ) {
			return;
		}

		// If the header text has been hidden.
		?>
		<style type="text/css" id="iw26-header-css">
		.site-branding {
			margin: 0 auto 0 0;
		}

		.site-branding .site-title,
		.site-description {
			clip: rect(1px, 1px, 1px, 1px);
			position: absolute;
		}
		</style>
		<?php
	}
endif; // End iw26_header_style().

/**
 * Adds postMessage support for site title and description for the Customizer.
 *
 * @since 1.0.0
 *
 * @param WP_Customize_Manager $wp_customize The Customizer object.
 */
function iw26_customize_register( $wp_customize ) {
	$wp_customize->get_setting( 'blogname' )->transport        = 'postMessage';
	$wp_customize->get_setting( 'blogdescription' )->transport = 'postMessage';

	$wp_customize->add_section(
		'iw26_layout',
		array(
			'title'    => __( 'Layout', 'iw26' ),
			'priority' => 120,
		)
	);
	$wp_customize->add_setting(
		'iw26_single_sidebar',
		array(
			'default'           => 'show',
			'sanitize_callback' => 'iw26_sanitize_single_sidebar',
		)
	);
	$wp_customize->add_control(
		'iw26_single_sidebar',
		array(
			'label'       => __( 'Sidebar on single posts', 'iw26' ),
			'description' => __( 'Articles are posts that show a title. With Post Kinds, these are kinds such as article and event.', 'iw26' ),
			'section'     => 'iw26_layout',
			'type'        => 'select',
			'choices'     => iw26_single_sidebar_choices(),
		)
	);

	if ( isset( $wp_customize->selective_refresh ) ) {
		$wp_customize->selective_refresh->add_partial(
			'blogname',
			array(
				'selector'            => '.site-title a',
				'container_inclusive' => false,
				'render_callback'     => 'iw26_customize_partial_blogname',
			)
		);
		$wp_customize->selective_refresh->add_partial(
			'blogdescription',
			array(
				'selector'            => '.site-description',
				'container_inclusive' => false,
				'render_callback'     => 'iw26_customize_partial_blogdescription',
			)
		);
	}
}
add_action( 'customize_register', 'iw26_customize_register', 11 );

/**
 * Render the site title for the selective refresh partial.
 *
 * @since 1.0.0
 * @see iw26_customize_register()
 *
 * @return void
 */
function iw26_customize_partial_blogname() {
	bloginfo( 'name' );
}

/**
 * Render the site tagline for the selective refresh partial.
 *
 * @since 1.0.0
 * @see iw26_customize_register()
 *
 * @return void
 */
function iw26_customize_partial_blogdescription() {
	bloginfo( 'description' );
}

/**
 * Returns the choices for the "Sidebar on single posts" setting.
 *
 * @since 1.0.0
 *
 * @return string[] Labels, keyed by value.
 */
function iw26_single_sidebar_choices() {
	return array(
		'show'     => __( 'Show', 'iw26' ),
		'articles' => __( 'Hide on articles', 'iw26' ),
		'hide'     => __( 'Hide', 'iw26' ),
	);
}

/**
 * Sanitizes the "Sidebar on single posts" setting.
 *
 * @since 1.0.0
 *
 * @param string $value Submitted value.
 * @return string One of the choices, or 'show'.
 */
function iw26_sanitize_single_sidebar( $value ) {
	return array_key_exists( $value, iw26_single_sidebar_choices() ) ? $value : 'show';
}
