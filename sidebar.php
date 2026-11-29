<?php
/**
 * The template for the sidebar containing the main widget area
 *
 * @package IW26
 * @since 1.0.0
 */

?>
<?php
if ( iw26_has_sidebar() ) {
	?>
	<aside id="secondary" class="sidebar widget-area" role="complementary">
		<?php dynamic_sidebar( 'sidebar-1' ); ?>
	</aside><!-- .sidebar .widget-area -->
	<?php
}
?>
