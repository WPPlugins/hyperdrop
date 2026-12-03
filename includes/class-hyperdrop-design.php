<?php
defined( 'ABSPATH' ) || exit;

/**
 * Look of the unlock card: card style, button color, corners, width.
 *
 * Settings live in the `hyperdrop_design` option (HyperDrop → Design).
 * Add-ons can add settings through the hyperdrop_design_* filters.
 */
class HyperDrop_Design {

	const OPTION = 'hyperdrop_design';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'inline_css' ), 20 );
		add_action( 'admin_post_hyperdrop_design', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
	}

	public static function defaults() {
		return (array) apply_filters(
			'hyperdrop_design_defaults',
			array(
				'style'       => 'theme',   // theme | light | dark | glass.
				'accent'      => '',        // Button color, '' = theme.
				'accent_text' => '#ffffff',
				'radius'      => 10,
				'width'       => 560,
				'icon'        => 'yes',
			)
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function hex( $v, $fallback ) {
		$v = sanitize_hex_color( is_string( $v ) ? $v : '' );
		return $v ? $v : $fallback;
	}

	public static function sanitize( $in ) {
		$d     = self::defaults();
		$clean = array(
			'style'       => isset( $in['style'] ) && in_array( $in['style'], array( 'theme', 'light', 'dark', 'glass' ), true ) ? $in['style'] : 'theme',
			'accent'      => isset( $in['accent'] ) && '' !== $in['accent'] ? self::hex( $in['accent'], '' ) : '',
			'accent_text' => self::hex( isset( $in['accent_text'] ) ? $in['accent_text'] : '', $d['accent_text'] ),
			'radius'      => isset( $in['radius'] ) ? max( 0, min( 40, absint( $in['radius'] ) ) ) : $d['radius'],
			'width'       => isset( $in['width'] ) ? max( 380, min( 900, absint( $in['width'] ) ) ) : $d['width'],
			'icon'        => empty( $in['icon'] ) ? 'no' : 'yes',
		);
		return (array) apply_filters( 'hyperdrop_design_sanitize', $clean, $in );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
		check_admin_referer( 'hyperdrop_design' );
		if ( isset( $_POST['reset'] ) ) {
			delete_option( self::OPTION );
			$msg = __( 'Design reset to defaults.', 'hyperdrop' );
		} else {
			$in = isset( $_POST['design'] ) && is_array( $_POST['design'] ) ? map_deep( wp_unslash( $_POST['design'] ), 'sanitize_text_field' ) : array();
			update_option( self::OPTION, self::sanitize( $in ), false );
			$msg = __( 'Design saved.', 'hyperdrop' );
		}
		HyperDrop_Admin::flash( $msg );
		wp_safe_redirect( HyperDrop_Admin::url( array( 'tab' => 'design' ) ) );
		exit;
	}

	/**
	 * CSS custom properties for the current design (shared by front end and admin preview).
	 */
	public static function vars( $d = null ) {
		$d    = $d ? $d : self::get();
		$vars = array(
			'--hd-radius' => $d['radius'] . 'px',
			'--hd-width'  => $d['width'] . 'px',
		);
		if ( $d['accent'] ) {
			$vars['--hd-accent']      = $d['accent'];
			$vars['--hd-accent-text'] = $d['accent_text'];
		}
		$vars = (array) apply_filters( 'hyperdrop_design_vars', $vars, $d );
		$css  = '';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		return $css;
	}

	public static function inline_css() {
		wp_add_inline_style( 'hyperdrop', '.hyperdrop-gate-main,.hyperdrop-gate,.hyperdrop-box{' . self::vars() . '}' );
	}

	/**
	 * Classes + inline style for a card (and its wrapper).
	 *
	 * @param string $scope     t:ID | p:ID | ''.
	 * @param bool   $full_page Whether the card is the main content of the page.
	 * @return array{ box_class:string, box_style:string, wrap_class:string, wrap_style:string }
	 */
	public static function attrs( $scope, $full_page = false ) {
		$d   = self::get();
		$box = array( 'hd-skin-' . $d['style'] );
		if ( $d['accent'] ) {
			$box[] = 'hd-accent';
		}
		if ( 'no' === $d['icon'] ) {
			$box[] = 'hd-no-icon';
		}
		$a = array(
			'box_class'  => implode( ' ', $box ),
			'box_style'  => '',
			'wrap_class' => '',
			'wrap_style' => '',
		);
		return (array) apply_filters( 'hyperdrop_card_attrs', $a, $scope, $full_page, $d );
	}

	/* ------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	public static function admin_assets() {
		if ( 'hyperdrop-design' !== HyperDrop_Admin::current_page() ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'hyperdrop-design', HYPERDROP_URL . 'assets/design.js', array( 'jquery', 'wp-color-picker' ), hyperdrop_asset_ver( 'assets/design.js' ), true );
		wp_enqueue_style( 'hyperdrop', HYPERDROP_URL . 'assets/hyperdrop.css', array(), hyperdrop_asset_ver( 'assets/hyperdrop.css' ) );
	}

	public static function tab() {
		$d = self::get();
		$a = self::attrs( '', true );
		?>
		<div class="hyperdrop-design">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hyperdrop-design-form" id="hyperdrop-design-form">
				<?php wp_nonce_field( 'hyperdrop_design' ); ?>
				<input type="hidden" name="action" value="hyperdrop_design" />
				<h2><?php esc_html_e( 'Unlock card design', 'hyperdrop' ); ?></h2>
				<p class="description"><?php esc_html_e( 'How the "Enter your access code" card looks on your store. Changes show in the preview right away — click Save to publish them.', 'hyperdrop' ); ?></p>

				<?php do_action( 'hyperdrop_design_fields', $d ); ?>

				<h3><?php esc_html_e( 'Card', 'hyperdrop' ); ?></h3>
				<div class="hyperdrop-design-row hyperdrop-design-styles">
					<?php
					$styles = array(
						'theme' => __( 'Theme', 'hyperdrop' ),
						'light' => __( 'Light', 'hyperdrop' ),
						'dark'  => __( 'Dark', 'hyperdrop' ),
						'glass' => __( 'Glass', 'hyperdrop' ),
					);
					foreach ( $styles as $k => $label ) :
						?>
						<label class="hyperdrop-style-pick hyperdrop-style-pick-<?php echo esc_attr( $k ); ?>"><input type="radio" name="design[style]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $d['style'], $k ); ?> /><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<div class="hyperdrop-design-row">
					<label><?php esc_html_e( 'Button color', 'hyperdrop' ); ?></label>
					<input type="text" name="design[accent]" value="<?php echo esc_attr( $d['accent'] ); ?>" class="hyperdrop-color" />
					<p class="description"><?php esc_html_e( 'Leave empty to use your theme\'s buttons.', 'hyperdrop' ); ?></p>
				</div>
				<div class="hyperdrop-design-row">
					<label><?php esc_html_e( 'Button text', 'hyperdrop' ); ?></label>
					<input type="text" name="design[accent_text]" value="<?php echo esc_attr( $d['accent_text'] ); ?>" class="hyperdrop-color" data-default-color="#ffffff" />
				</div>
				<div class="hyperdrop-design-row">
					<label for="hd_radius"><?php esc_html_e( 'Rounded corners', 'hyperdrop' ); ?> <output data-for="hd_radius" data-unit="px"><?php echo (int) $d['radius']; ?>px</output></label>
					<input type="range" id="hd_radius" name="design[radius]" min="0" max="40" value="<?php echo (int) $d['radius']; ?>" />
				</div>
				<div class="hyperdrop-design-row">
					<label for="hd_width"><?php esc_html_e( 'Card width', 'hyperdrop' ); ?> <output data-for="hd_width" data-unit="px"><?php echo (int) $d['width']; ?>px</output></label>
					<input type="range" id="hd_width" name="design[width]" min="380" max="900" step="10" value="<?php echo (int) $d['width']; ?>" />
				</div>
				<div class="hyperdrop-design-row">
					<label><input type="checkbox" name="design[icon]" value="yes" <?php checked( $d['icon'], 'yes' ); ?> /> <?php esc_html_e( 'Show the 🔒 icon', 'hyperdrop' ); ?></label>
				</div>

				<p class="submit">
					<button class="button button-primary"><?php esc_html_e( 'Save design', 'hyperdrop' ); ?></button>
					<button class="button" name="reset" value="1" data-hyperdrop-confirm="<?php esc_attr_e( 'Reset the card design to the defaults?', 'hyperdrop' ); ?>"><?php esc_html_e( 'Reset to defaults', 'hyperdrop' ); ?></button>
				</p>
			</form>

			<div class="hyperdrop-design-preview">
				<p class="hyperdrop-design-preview-label"><?php esc_html_e( 'Preview', 'hyperdrop' ); ?></p>
				<div class="hyperdrop-design-stage" id="hyperdrop-design-stage">
					<div class="hyperdrop-gate <?php echo esc_attr( $a['wrap_class'] ); ?>" style="<?php echo esc_attr( self::vars() . $a['wrap_style'] ); ?>">
						<div class="hyperdrop-box hyperdrop-box-term <?php echo esc_attr( $a['box_class'] ); ?>" style="<?php echo esc_attr( self::vars() . $a['box_style'] ); ?>">
							<div class="hyperdrop-gate-icon" aria-hidden="true">🔒</div>
							<h1 class="hyperdrop-gate-title"><?php esc_html_e( 'Exclusive', 'hyperdrop' ); ?></h1>
							<p class="hyperdrop-msg"><?php esc_html_e( 'This collection is exclusive. Enter your access code to view it.', 'hyperdrop' ); ?></p>
							<form class="hyperdrop-form" onsubmit="return false">
								<input type="text" name="hyperdrop_code" placeholder="<?php esc_attr_e( 'Access code', 'hyperdrop' ); ?>" />
								<button type="button" class="button alt wp-element-button"><?php esc_html_e( 'Unlock', 'hyperdrop' ); ?></button>
							</form>
							<div class="hyperdrop-request">
								<p class="hyperdrop-spots"><?php esc_html_e( '50 spots left', 'hyperdrop' ); ?></p>
								<p class="hyperdrop-or"><?php esc_html_e( "Don't have a code? Get one by email:", 'hyperdrop' ); ?></p>
								<form class="hyperdrop-form" onsubmit="return false">
									<input type="email" placeholder="you@example.com" />
									<button type="button" class="button wp-element-button"><?php esc_html_e( 'Send my code', 'hyperdrop' ); ?></button>
								</form>
							</div>
						</div>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'Fonts and default button styles come from your theme, so the real card may look slightly different.', 'hyperdrop' ); ?></p>
			</div>
		</div>
		<?php
	}
}
