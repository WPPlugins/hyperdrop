<?php
/**
 * Plugin Name:          HyperDrop – Exclusive Drops & Access Codes for WooCommerce
 * Plugin URI:           https://zyrixcode.com/hyperdrop
 * Description:          Run exclusive product drops in WooCommerce. Lock a collection or a single product behind access codes, let shoppers request codes by email, schedule the launch and set limits — all enforced through checkout.
 * Version:              1.0.4
 * Author:               Zyrix Technologies LLC
 * Author URI:           https://zyrixcode.com
 * Text Domain:          hyperdrop
 * Domain Path:          /languages
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package HyperDrop
 */

defined( 'ABSPATH' ) || exit;

define( 'HYPERDROP_VERSION', '1.0.4' );
define( 'HYPERDROP_FILE', __FILE__ );
define( 'HYPERDROP_DIR', plugin_dir_path( __FILE__ ) );
define( 'HYPERDROP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Version string for a plugin asset: the plugin version plus the file's last change time.
 * Browsers and caches (e.g. Cloudflare) then always load the current file after an update.
 *
 * @param string $file Path relative to the plugin folder, e.g. 'assets/admin.css'.
 * @return string
 */
function hyperdrop_asset_ver( $file ) {
	$mtime = @filemtime( HYPERDROP_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just falls back to the version.
	return $mtime ? HYPERDROP_VERSION . '.' . $mtime : HYPERDROP_VERSION;
}

/**
 * HTML that HyperDrop prints: WordPress's post HTML plus the form fields used by
 * HyperDrop's unlock / sign-up boxes and admin rows. Used with wp_kses() when echoing.
 *
 * @return array
 */
function hyperdrop_allowed_html() {
	static $allowed = null;
	if ( null !== $allowed ) {
		return $allowed;
	}
	$common = array(
		'class'      => true,
		'id'         => true,
		'style'      => true,
		'title'      => true,
		'hidden'     => true,
		'tabindex'   => true,
		'role'             => true,
		'aria-label'       => true,
		'aria-hidden'      => true,
		'aria-live'        => true,
		'aria-describedby' => true,
		'aria-labelledby'  => true,
		'aria-expanded'    => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'data-*'           => true,
	);
	$field  = array_merge(
		$common,
		array(
			'type'           => true,
			'name'           => true,
			'value'          => true,
			'placeholder'    => true,
			'checked'        => true,
			'selected'       => true,
			'disabled'       => true,
			'readonly'       => true,
			'required'       => true,
			'min'            => true,
			'max'            => true,
			'step'           => true,
			'maxlength'      => true,
			'size'           => true,
			'rows'           => true,
			'cols'           => true,
			'multiple'       => true,
			'autocomplete'   => true,
			'autocapitalize' => true,
			'spellcheck'     => true,
			'inputmode'      => true,
			'pattern'        => true,
			'for'            => true,
			'form'           => true,
		)
	);
	$allowed = array_merge(
		wp_kses_allowed_html( 'post' ),
		array(
			'form'     => array_merge( $common, array( 'action' => true, 'method' => true, 'novalidate' => true, 'enctype' => true ) ),
			'input'    => $field,
			'select'   => $field,
			'option'   => $field,
			'optgroup' => array_merge( $common, array( 'label' => true ) ),
			'textarea' => $field,
			'button'   => $field,
			'label'    => $field,
			'fieldset' => $common,
			'legend'   => $common,
			'time'     => array_merge( $common, array( 'datetime' => true ) ),
			'output'   => $field,
		)
	);
	return $allowed;
}

require_once HYPERDROP_DIR . 'includes/class-hyperdrop-i18n.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-db.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-migrate.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-drop.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-codes.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-limits.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-schedule.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-mailer.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-product-admin.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-term-admin.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-gate.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-frontend.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-design.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-enforce.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-admin.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-wizard.php';
require_once HYPERDROP_DIR . 'includes/class-hyperdrop-drop-products.php';

register_activation_hook( __FILE__, array( 'HyperDrop_DB', 'install' ) );

// Declare HPOS + cart/checkout blocks compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'HyperDrop requires WooCommerce to be active.', 'hyperdrop' ) . '</p></div>';
				}
			);
			return;
		}

		// Previous name still active: stay idle (avoids double-locking) and ask to remove it.
		if ( HyperDrop_Migrate::old_plugin_active() ) {
			add_action( 'admin_notices', array( 'HyperDrop_Migrate', 'admin_notice' ) );
			return;
		}
		HyperDrop_Migrate::maybe_run();

		HyperDrop_DB::maybe_upgrade();
		HyperDrop_Product_Admin::init();
		HyperDrop_Term_Admin::init();
		HyperDrop_Gate::init();
		HyperDrop_I18n::init();
		HyperDrop_Frontend::init();
		HyperDrop_Design::init();
		HyperDrop_Enforce::init();
		HyperDrop_Schedule::init();
		HyperDrop_Admin::init();
		HyperDrop_Wizard::init();
		HyperDrop_Drop_Products::init();
	}
);
