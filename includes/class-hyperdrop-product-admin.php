<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Exclusive Drop" tab on the product edit screen.
 */
class HyperDrop_Product_Admin {

	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
	}

	public static function tab( $tabs ) {
		$tabs['hyperdrop_drop'] = array(
			'label'    => __( 'Exclusive Drop', 'hyperdrop' ),
			'target'   => 'hyperdrop_drop_panel',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	public static function panel() {
		global $post;
		$s       = HyperDrop_Drop::settings( $post->ID );
		?>
		<div id="hyperdrop_drop_panel" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => '_hyperdrop_enabled',
						'label'       => __( 'Exclusive drop', 'hyperdrop' ),
						'description' => __( 'Require an access code to buy this product.', 'hyperdrop' ),
						'value'       => $s['enabled'] ? 'yes' : 'no',
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'          => '_hyperdrop_testing',
						'label'       => __( 'Test mode', 'hyperdrop' ),
						'description' => __( '🧪 Only admins can see this drop (visitors get "page not found"). Untick to go live.', 'hyperdrop' ),
						'value'       => HyperDrop_Drop::is_testing_scope( 'p:' . $post->ID ) ? 'yes' : 'no',
					)
				);
				?>
				<?php echo wp_kses( HyperDrop_Schedule::fields_html( '_hyperdrop_sch_', 'p:' . $post->ID, 'wc' ), hyperdrop_allowed_html() ); ?>
				<?php
				woocommerce_wp_select(
					array(
						'id'          => '_hyperdrop_signup',
						'label'       => __( 'Code requests', 'hyperdrop' ),
						'value'       => $s['signup'],
						'options'     => HyperDrop_Drop::signup_modes(),
						'desc_tip'    => true,
						'description' => __( 'How shoppers without a code can request one from the product page.', 'hyperdrop' ),
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => '_hyperdrop_max_qty',
						'label'             => __( 'Max quantity per code', 'hyperdrop' ),
						'type'              => 'number',
						'value'             => $s['max_qty'] ? $s['max_qty'] : '',
						'placeholder'       => __( 'Unlimited', 'hyperdrop' ),
						'custom_attributes' => array( 'min' => 0, 'step' => 1 ),
						'desc_tip'          => true,
						'description'       => __( 'Limits how many units one code can buy. Helps stop resellers.', 'hyperdrop' ),
					)
				);
				/** Add-ons can print more fields here. */
				do_action( 'hyperdrop_product_fields', $post->ID, $s );
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_hyperdrop_message',
						'label'       => __( 'Locked message', 'hyperdrop' ),
						'value'       => $s['message'],
						'placeholder' => __( 'This is an exclusive drop. Enter your access code to shop.', 'hyperdrop' ),
					)
				);
				?>
			</div>
			<?php do_action( 'hyperdrop_product_panel_after', $post->ID ); ?>
			<?php if ( $post->ID && 'auto-draft' !== $post->post_status ) : ?>
			<div class="options_group">
				<p class="form-field">
					<a class="button" href="<?php echo esc_url( HyperDrop_Admin::url( array( 'scope' => 'p:' . $post->ID ) ) ); ?>"><?php esc_html_e( 'Manage codes for this drop', 'hyperdrop' ); ?></a>
				</p>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param WC_Product $product
	 */
	public static function save( $product ) {
		// WooCommerce checks this nonce before saving; check it here too, with the permission to edit this product.
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$product->update_meta_data( '_hyperdrop_enabled', isset( $_POST['_hyperdrop_enabled'] ) ? 'yes' : 'no' );
		$product->update_meta_data( '_hyperdrop_testing', isset( $_POST['_hyperdrop_testing'] ) ? 'yes' : 'no' );

		$sch = HyperDrop_Schedule::from_input(
			isset( $_POST['_hyperdrop_sch_start'] ) ? sanitize_text_field( wp_unslash( $_POST['_hyperdrop_sch_start'] ) ) : '',
			isset( $_POST['_hyperdrop_sch_release'] ) ? sanitize_text_field( wp_unslash( $_POST['_hyperdrop_sch_release'] ) ) : '',
			isset( $_POST['_hyperdrop_sch_end'] ) ? sanitize_text_field( wp_unslash( $_POST['_hyperdrop_sch_end'] ) ) : '',
			! empty( $_POST['_hyperdrop_sch_notify'] )
		);
		if ( is_array( $sch ) ) {
			$product->update_meta_data( '_hyperdrop_start_at', $sch[0] );
			$product->update_meta_data( '_hyperdrop_release_at', $sch[1] );
			$product->update_meta_data( '_hyperdrop_end_at', $sch[2] );
			$product->update_meta_data( '_hyperdrop_notify_start', $sch[3] ? 'yes' : 'no' );
		} else {
			HyperDrop_Schedule::flash_error( $sch );
		}

		$signup = isset( $_POST['_hyperdrop_signup'] ) ? sanitize_key( wp_unslash( $_POST['_hyperdrop_signup'] ) ) : 'auto';
		$product->update_meta_data( '_hyperdrop_signup', array_key_exists( $signup, HyperDrop_Drop::signup_modes() ) ? $signup : 'auto' );

		$product->update_meta_data( '_hyperdrop_max_qty', isset( $_POST['_hyperdrop_max_qty'] ) ? absint( $_POST['_hyperdrop_max_qty'] ) : 0 );
		$product->update_meta_data( '_hyperdrop_message', isset( $_POST['_hyperdrop_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_hyperdrop_message'] ) ) : '' );
		/** Add-ons save their own fields here (the nonce is already verified). */
		do_action( 'hyperdrop_save_product', $product );
	}

	public static function column( $cols ) {
		$cols['hyperdrop'] = __( 'Drop', 'hyperdrop' );
		return $cols;
	}

	public static function column_value( $col, $post_id ) {
		if ( 'hyperdrop' !== $col ) {
			return;
		}
		$s = HyperDrop_Drop::settings( $post_id );
		if ( ! $s['enabled'] ) {
			echo '&ndash;';
		} elseif ( 'upcoming' === HyperDrop_Schedule::phase( 'p:' . $post_id ) ) {
			echo '<span title="' . esc_attr( HyperDrop_Schedule::summary( 'p:' . $post_id ) ) . '">⏳</span>';
		} elseif ( 'ended' === HyperDrop_Schedule::phase( 'p:' . $post_id ) ) {
			echo '<span title="' . esc_attr__( 'Drop ended', 'hyperdrop' ) . '">⛔</span>';
		} elseif ( HyperDrop_Drop::is_gated( $post_id ) ) {
			echo '<span title="' . esc_attr__( 'Locked behind access codes', 'hyperdrop' ) . '">🔒</span>';
		} else {
			echo '<span title="' . esc_attr__( 'Released to the public', 'hyperdrop' ) . '">🔓</span>';
		}
	}
}
