<?php
/**
 * Full-page gate for a protected category. Works with block themes and classic themes.
 *
 * Theme override: copy to yourtheme/hyperdrop/gate.php
 */
defined( 'ABSPATH' ) || exit;

$hyperdrop_override = locate_template( 'hyperdrop/gate.php' );
if ( $hyperdrop_override ) {
	include $hyperdrop_override;
	return;
}

$hyperdrop_box = HyperDrop_Frontend::term_box( HyperDrop_Gate::$term, HyperDrop_Gate::$return );

if ( wp_is_block_theme() ) {
	// Render the header/footer parts once before wp_head() so their block styles are queued
	// in <head>; the output is discarded and the parts print themselves below.
	ob_start();
	block_template_part( 'header' );
	block_template_part( 'footer' );
	ob_end_clean();
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php block_template_part( 'header' ); ?>
	<main id="main" class="hyperdrop-gate-main"><?php echo wp_kses( $hyperdrop_box, hyperdrop_allowed_html() ); ?></main>
	<?php block_template_part( 'footer' ); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
	<?php
} else {
	get_header( 'shop' );
	?>
	<main id="main" class="hyperdrop-gate-main"><?php echo wp_kses( $hyperdrop_box, hyperdrop_allowed_html() ); ?></main>
	<?php
	get_footer( 'shop' );
}
