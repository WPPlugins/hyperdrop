<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Protect this category" settings on Products → Categories.
 */
class HyperDrop_Term_Admin {

	public static function init() {
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'add_fields' ), 20 );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'edit_fields' ), 20 );
		add_action( 'created_product_cat', array( __CLASS__, 'save' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'save' ) );
		add_filter( 'manage_edit-product_cat_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_product_cat_custom_column', array( __CLASS__, 'column_value' ), 10, 3 );
	}

	protected static function fields( $s, $wrap, $term_id = 0 ) {
		$modes = '';
		foreach ( HyperDrop_Drop::signup_modes() as $k => $label ) {
			$modes .= '<option value="' . esc_attr( $k ) . '" ' . selected( $s['signup'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$rows = array(
			array(
				'label' => __( 'Exclusive access', 'hyperdrop' ),
				'html'  => '<label><input type="checkbox" name="hyperdrop_protected" value="yes" ' . checked( $s['enabled'], true, false ) . ' /> ' . esc_html__( 'Protect this category — only people with an access code can shop it', 'hyperdrop' ) . '</label>'
					. '<p class="description">' . esc_html__( 'Products here (and in child categories) are hidden from the shop, search and home page until the visitor unlocks the category. Shop managers always see everything.', 'hyperdrop' ) . '</p>',
			),
			array(
				'label' => __( 'Test mode', 'hyperdrop' ),
				'html'  => '<label><input type="checkbox" name="hyperdrop_testing" value="yes" ' . checked( $term_id && HyperDrop_Drop::is_testing_scope( 't:' . $term_id ), true, false ) . ' /> ' . esc_html__( '🧪 Only admins can see this drop (visitors get "page not found"). Untick to go live.', 'hyperdrop' ) . '</label>',
			),
			array(
				'label' => __( 'Before unlocking, visitors…', 'hyperdrop' ),
				'html'  => '<label style="display:block;margin-bottom:6px"><input type="radio" name="hyperdrop_visibility" value="hidden" ' . checked( $s['visibility'], 'hidden', false ) . ' /> ' . esc_html__( "can't see it — the category page and its products are hidden", 'hyperdrop' ) . '</label>'
					. '<label style="display:block;margin-bottom:6px"><input type="radio" name="hyperdrop_visibility" value="preview" ' . checked( $s['visibility'], 'preview', false ) . ' /> ' . esc_html__( 'can see it (preview) — category and products are public, buying needs a code', 'hyperdrop' ) . '</label>'
					. '<label style="display:block;margin:6px 0 0 22px"><input type="checkbox" name="hyperdrop_hide_price" value="yes" ' . checked( $s['hide_price'], true, false ) . ' /> ' . esc_html__( 'Preview: hide prices until unlocked', 'hyperdrop' ) . '</label>'
					. '<p class="description">' . esc_html__( 'Use preview if your theme hides empty categories (the category tile disappears for visitors in "hidden" mode).', 'hyperdrop' ) . '</p>',
			),
			array(
				'label' => __( 'Code requests', 'hyperdrop' ),
				'html'  => '<select name="hyperdrop_signup">' . $modes . '</select>',
			),
			array(
				'label' => __( 'Devices per emailed code', 'hyperdrop' ),
				'html'  => '<input type="number" min="0" step="1" name="hyperdrop_activations" value="' . esc_attr( $s['activations'] ) . '" class="small-text" />'
					. '<p class="description">' . esc_html__( 'How many times a code someone requests by email can be entered (e.g. phone + laptop). Limits sharing. 0 = unlimited.', 'hyperdrop' ) . '</p>',
			),
			array(
				'label' => __( 'Locked message', 'hyperdrop' ),
				'html'  => '<textarea name="hyperdrop_message" rows="3" class="large-text" placeholder="' . esc_attr__( 'This collection is exclusive. Enter your access code to view it.', 'hyperdrop' ) . '">' . esc_textarea( $s['message'] ) . '</textarea>',
			),
		);
		/**
		 * Add-ons can add rows ( label + escaped html ) to the category drop settings.
		 */
		$rows = (array) apply_filters( 'hyperdrop_term_fields', $rows, $term_id, $s );

		foreach ( $rows as $r ) {
			if ( 'table' === $wrap ) {
				echo '<tr class="form-field"><th scope="row"><label>' . esc_html( $r['label'] ) . '</label></th><td>' . wp_kses( $r['html'], hyperdrop_allowed_html() ) . '</td></tr>';
			} else {
				echo '<div class="form-field"><label>' . esc_html( $r['label'] ) . '</label>' . wp_kses( $r['html'], hyperdrop_allowed_html() ) . '</div>';
			}
		}
		echo wp_kses( HyperDrop_Schedule::fields_html( 'hyperdrop_sch_', $term_id ? 't:' . $term_id : '', $wrap ), hyperdrop_allowed_html() );
		wp_nonce_field( 'hyperdrop_term_save', 'hyperdrop_term_nonce' );
	}

	public static function add_fields() {
		echo '<h3>' . esc_html__( 'Exclusive access', 'hyperdrop' ) . '</h3>';
		self::fields( HyperDrop_Drop::term_settings( 0 ), 'div' );
	}

	public static function edit_fields( $term ) {
		echo '<tr><th colspan="2"><h2>' . esc_html__( 'Exclusive access', 'hyperdrop' ) . '</h2></th></tr>';
		self::fields( HyperDrop_Drop::term_settings( $term->term_id ), 'table', $term->term_id );
		echo '<tr class="form-field"><th></th><td><a class="button" href="' . esc_url( HyperDrop_Drop_Products::url( $term->term_id ) ) . '">' . esc_html__( 'Manage products in this drop', 'hyperdrop' ) . '</a> <a class="button" href="' . esc_url( HyperDrop_Admin::url( array( 'scope' => 't:' . $term->term_id ) ) ) . '">' . esc_html__( 'Manage codes for this category', 'hyperdrop' ) . '</a></td></tr>';
	}

	public static function save( $term_id ) {
		if ( ! isset( $_POST['hyperdrop_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['hyperdrop_term_nonce'] ) ), 'hyperdrop_term_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		update_term_meta( $term_id, '_hyperdrop_protected', isset( $_POST['hyperdrop_protected'] ) ? 'yes' : 'no' );
		update_term_meta( $term_id, '_hyperdrop_testing', isset( $_POST['hyperdrop_testing'] ) ? 'yes' : 'no' );
		update_term_meta( $term_id, '_hyperdrop_visibility', isset( $_POST['hyperdrop_visibility'] ) && 'preview' === sanitize_key( wp_unslash( $_POST['hyperdrop_visibility'] ) ) ? 'preview' : 'hidden' );
		update_term_meta( $term_id, '_hyperdrop_hide_price', isset( $_POST['hyperdrop_hide_price'] ) ? 'yes' : 'no' );

		$signup = isset( $_POST['hyperdrop_signup'] ) ? sanitize_key( wp_unslash( $_POST['hyperdrop_signup'] ) ) : 'auto';
		update_term_meta( $term_id, '_hyperdrop_signup', array_key_exists( $signup, HyperDrop_Drop::signup_modes() ) ? $signup : 'auto' );
		update_term_meta( $term_id, '_hyperdrop_activations', isset( $_POST['hyperdrop_activations'] ) ? absint( $_POST['hyperdrop_activations'] ) : 3 );

		$sch = HyperDrop_Schedule::from_input(
			isset( $_POST['hyperdrop_sch_start'] ) ? sanitize_text_field( wp_unslash( $_POST['hyperdrop_sch_start'] ) ) : '',
			isset( $_POST['hyperdrop_sch_release'] ) ? sanitize_text_field( wp_unslash( $_POST['hyperdrop_sch_release'] ) ) : '',
			isset( $_POST['hyperdrop_sch_end'] ) ? sanitize_text_field( wp_unslash( $_POST['hyperdrop_sch_end'] ) ) : '',
			! empty( $_POST['hyperdrop_sch_notify'] )
		);
		if ( is_array( $sch ) ) {
			HyperDrop_Schedule::set( 't:' . $term_id, $sch[0], $sch[1], $sch[2], $sch[3] );
		} else {
			HyperDrop_Schedule::flash_error( $sch );
		}
		update_term_meta( $term_id, '_hyperdrop_message', isset( $_POST['hyperdrop_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['hyperdrop_message'] ) ) : '' );
		/** Add-ons save their own fields here (the nonce is already verified). */
		do_action( 'hyperdrop_save_term', $term_id );
		HyperDrop_Drop::flush_cache();
	}

	public static function column( $cols ) {
		$cols['hyperdrop'] = __( 'Access', 'hyperdrop' );
		return $cols;
	}

	public static function column_value( $out, $col, $term_id ) {
		if ( 'hyperdrop' !== $col ) {
			return $out;
		}
		$s = HyperDrop_Drop::term_settings( $term_id );
		if ( ! $s['enabled'] ) {
			return HyperDrop_Drop::is_term_gated( $term_id ) ? '<span title="' . esc_attr__( 'Protected by a parent category', 'hyperdrop' ) . '">🔒↑</span>' : '&ndash;';
		}
		$ph = HyperDrop_Schedule::phase( 't:' . $term_id );
		if ( 'upcoming' === $ph ) {
			return '<span title="' . esc_attr( HyperDrop_Schedule::summary( 't:' . $term_id ) ) . '">⏳</span>';
		}
		if ( 'ended' === $ph ) {
			return '<span title="' . esc_attr__( 'Drop ended', 'hyperdrop' ) . '">⛔</span>';
		}
		return HyperDrop_Drop::is_term_gated( $term_id )
			? '<span title="' . esc_attr__( 'Protected', 'hyperdrop' ) . '">🔒</span>'
			: '<span title="' . esc_attr__( 'Released to the public', 'hyperdrop' ) . '">🔓</span>';
	}
}
