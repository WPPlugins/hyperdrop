<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- HyperDrop's own custom tables; values are cached per request where it matters.

/**
 * HyperDrop admin screens.
 */
class HyperDrop_Admin {

	const CAP = 'manage_woocommerce';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_hyperdrop_generate', array( __CLASS__, 'do_generate' ) );
		add_action( 'admin_post_hyperdrop_code_action', array( __CLASS__, 'do_code_action' ) );
		add_action( 'admin_post_hyperdrop_settings', array( __CLASS__, 'do_settings' ) );
		add_action( 'admin_post_hyperdrop_limits', array( __CLASS__, 'do_limits' ) );
		add_action( 'admin_post_hyperdrop_testing', array( __CLASS__, 'do_testing' ) );
		add_action( 'admin_post_hyperdrop_shopper_view', array( __CLASS__, 'do_shopper_view' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_filter( 'plugin_action_links_' . plugin_basename( HYPERDROP_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( array( 'tab' => 'dashboard' ) ) ) . '">' . esc_html__( 'Dashboard', 'hyperdrop' ) . '</a>' );
		return $links;
	}

	/**
	 * Styles and scripts for HyperDrop's own admin screens only.
	 */
	public static function assets() {
		if ( ! in_array( self::current_page(), self::slugs(), true ) ) {
			return;
		}
		wp_enqueue_style( 'hyperdrop-admin', HYPERDROP_URL . 'assets/admin.css', array(), hyperdrop_asset_ver( 'assets/admin.css' ) );
		wp_enqueue_script( 'hyperdrop-admin', HYPERDROP_URL . 'assets/admin.js', array(), hyperdrop_asset_ver( 'assets/admin.js' ), true );
		if ( 'wizard' === self::current_tab() ) {
			$deps = array();
			if ( current_user_can( 'upload_files' ) ) {
				// Media Library for the category image picker.
				wp_enqueue_media();
				$deps[] = 'media-editor';
			}
			wp_enqueue_script( 'hyperdrop-wizard', HYPERDROP_URL . 'assets/wizard.js', $deps, hyperdrop_asset_ver( 'assets/wizard.js' ), true );
			wp_add_inline_script( 'hyperdrop-wizard', 'window.hyperdropWizard = ' . wp_json_encode( HyperDrop_Wizard::script_data() ) . ';', 'before' );
		}
	}

	/**
	 * "Go live" / "Back to test mode" button for a drop.
	 */
	public static function testing_button( $scope, $to_testing ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline"<?php echo $to_testing ? '' : ' data-hyperdrop-confirm="' . esc_attr__( 'Go live? The drop becomes visible to the public (with its normal locks).', 'hyperdrop' ) . '"'; ?>>
			<?php wp_nonce_field( 'hyperdrop_testing' ); ?>
			<input type="hidden" name="action" value="hyperdrop_testing" />
			<input type="hidden" name="scope" value="<?php echo esc_attr( $scope ); ?>" />
			<input type="hidden" name="testing" value="<?php echo $to_testing ? 'yes' : 'no'; ?>" />
			<button class="button button-small<?php echo $to_testing ? '' : ' button-primary'; ?>"><?php echo $to_testing ? esc_html__( 'Back to test mode', 'hyperdrop' ) : esc_html__( '🚀 Go live', 'hyperdrop' ); ?></button>
		</form>
		<?php
	}

	public static function set_testing( $scope, $on ) {
		list( $type, $id ) = HyperDrop_Limits::split( $scope );
		if ( 't' === $type ) {
			update_term_meta( $id, '_hyperdrop_testing', $on ? 'yes' : 'no' );
		} else {
			update_post_meta( $id, '_hyperdrop_testing', $on ? 'yes' : 'no' );
		}
		HyperDrop_Drop::flush_cache();
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
	}

	public static function do_testing() {
		self::require_cap();
		check_admin_referer( 'hyperdrop_testing' );
		self::$verified_action = 'hyperdrop_testing';
		$scope = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : '';
		$on    = isset( $_POST['testing'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['testing'] ) );
		if ( preg_match( '/^[tp]:\d+$/', $scope ) ) {
			self::set_testing( $scope, $on );
			/* translators: %s: drop name */
			$msg = $on ? sprintf( __( '%s is back in test mode — hidden from the public.', 'hyperdrop' ), HyperDrop_Limits::scope_name( $scope ) ) : sprintf( __( '%s is live! 🚀', 'hyperdrop' ), HyperDrop_Limits::scope_name( $scope ) );
			self::done( $msg, array( 'tab' => 'dashboard' ) );
		}
		self::done( '', array( 'tab' => 'dashboard' ) );
	}

	/**
	 * Admin bar: switch between admin view (see everything) and shopper view (locks apply).
	 */
	public static function do_shopper_view() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
		check_admin_referer( 'hyperdrop_shopper_view' );
		$on = isset( $_GET['on'] ) && '1' === sanitize_key( wp_unslash( $_GET['on'] ) );
		update_user_meta( get_current_user_id(), 'hyperdrop_shopper_view', $on ? 'yes' : 'no' );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : home_url( '/' ) );
		exit;
	}

	/**
	 * @param WP_Admin_Bar $bar
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$shopper = HyperDrop_Drop::shopper_view();
		$testing = count( HyperDrop_Drop::testing_terms() ) + count( HyperDrop_Drop::testing_products() );
		$bar->add_node(
			array(
				'id'    => 'hyperdrop',
				'title' => $shopper ? esc_html__( '👁 HyperDrop: Shopper view', 'hyperdrop' ) : ( $testing ? esc_html__( '🧪 HyperDrop', 'hyperdrop' ) : esc_html__( '🔒 HyperDrop', 'hyperdrop' ) ),
				'href'  => self::url( array( 'tab' => 'dashboard' ) ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'hyperdrop',
				'id'     => 'hyperdrop-view',
				'title'  => $shopper ? esc_html__( 'Back to admin view (see everything)', 'hyperdrop' ) : esc_html__( 'View the store as a shopper (locks apply to me)', 'hyperdrop' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=hyperdrop_shopper_view&on=' . ( $shopper ? '0' : '1' ) ), 'hyperdrop_shopper_view' ),
			)
		);
		if ( $testing ) {
			$bar->add_node(
				array(
					'parent' => 'hyperdrop',
					'id'     => 'hyperdrop-testing',
					/* translators: %d: number of drops */
					'title'  => esc_html( sprintf( _n( '%d drop in test mode (hidden from the public)', '%d drops in test mode (hidden from the public)', $testing, 'hyperdrop' ), $testing ) ),
					'href'   => self::url( array( 'tab' => 'dashboard' ) ),
				)
			);
		}
	}

	/** Admin page slug for each screen. */
	public static function slugs() {
		$slugs = array(
			'dashboard' => 'hyperdrop',
			'wizard'    => 'hyperdrop-new',
			'codes'     => 'hyperdrop-codes',
			'generate'  => 'hyperdrop-create',
			'limits'    => 'hyperdrop-limits',
			'design'    => 'hyperdrop-design',
			'settings'  => 'hyperdrop-settings',
		);
		if ( ! defined( 'HYPERDROP_PRO_VERSION' ) ) {
			$slugs['pro'] = 'hyperdrop-pro';
		}
		/** Add-ons can add screens: key => page slug (render with the hyperdrop_admin_tab_{key} action). */
		return (array) apply_filters( 'hyperdrop_admin_slugs', $slugs );
	}

	/** Tab labels. */
	public static function tab_labels() {
		$labels = array(
			'dashboard' => __( 'Dashboard', 'hyperdrop' ),
			'wizard'    => __( '+ New exclusive drop', 'hyperdrop' ),
			'codes'     => __( 'Codes', 'hyperdrop' ),
			'generate'  => __( 'Create codes', 'hyperdrop' ),
			'limits'    => __( 'Limits', 'hyperdrop' ),
			'design'    => __( 'Design', 'hyperdrop' ),
			'settings'  => __( 'Settings', 'hyperdrop' ),
			'pro'       => __( 'Pro', 'hyperdrop' ),
		);
		return (array) apply_filters( 'hyperdrop_admin_tab_labels', $labels );
	}

	public static function menu() {
		$labels = self::tab_labels();
		/** Add-ons can show a count next to the menu (e.g. sign-ups waiting for review). */
		$count = (int) apply_filters( 'hyperdrop_menu_count', 0 );
		$badge = $count ? ' <span class="awaiting-mod">' . $count . '</span>' : '';

		add_menu_page(
			__( 'HyperDrop', 'hyperdrop' ),
			__( 'HyperDrop', 'hyperdrop' ) . $badge,
			self::CAP,
			'hyperdrop',
			array( __CLASS__, 'page' ),
			'dashicons-lock',
			56 // Right below WooCommerce / Products.
		);
		foreach ( self::slugs() as $tab => $slug ) {
			$label = isset( $labels[ $tab ] ) ? $labels[ $tab ] : $tab;
			add_submenu_page( 'hyperdrop', $label . ' – ' . __( 'HyperDrop', 'hyperdrop' ), $label, self::CAP, $slug, array( __CLASS__, 'page' ) );
		}
	}

	protected static function drop_products() {
		return get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
				'posts_per_page' => 200,
				'meta_key'       => '_hyperdrop_enabled', // phpcs:ignore
				'meta_value'     => 'yes', // phpcs:ignore
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	protected static function protected_terms() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'meta_query' => array( array( 'key' => '_hyperdrop_protected', 'value' => 'yes' ) ), // phpcs:ignore
			)
		);
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Scope strings: '' = everything / any, 'p:ID' = product drop, 't:ID' = protected category.
	 *
	 * @return int[] [ product_id, term_id ]
	 */
	public static function parse_scope( $scope ) {
		if ( preg_match( '/^([pt]):(\d+)$/', (string) $scope, $m ) ) {
			return 'p' === $m[1] ? array( (int) $m[2], 0 ) : array( 0, (int) $m[2] );
		}
		return array( 0, 0 );
	}

	public static function current_scope() {
		$scope = '';
		if ( self::$verified_action ) {
			// Inside an admin action that guard() checked: confirm the same nonce here, then read the form.
			$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
			if ( false !== wp_verify_nonce( $nonce, self::$verified_action ) ) {
				if ( isset( $_REQUEST['scope'] ) ) {
					$scope = sanitize_text_field( wp_unslash( $_REQUEST['scope'] ) );
				} elseif ( ! empty( $_REQUEST['product_id'] ) ) {
					$scope = 'p:' . absint( $_REQUEST['product_id'] );
				}
			}
		} else {
			$scope = self::nav( 'scope' );
			if ( '' === $scope && absint( self::nav( 'product_id' ) ) ) {
				$scope = 'p:' . absint( self::nav( 'product_id' ) );
			}
		}
		// Only "p:<id>" (product) or "t:<id>" (collection) is valid.
		return preg_match( '/^[pt]:\d+$/', $scope ) ? $scope : '';
	}


	public static function scope_options( $selected, $any_label ) {
		echo '<option value="">' . esc_html( $any_label ) . '</option>';
		$terms = self::protected_terms();
		if ( $terms ) {
			echo '<optgroup label="' . esc_attr__( 'Protected categories', 'hyperdrop' ) . '">';
			foreach ( $terms as $t ) {
				echo '<option value="t:' . esc_attr( $t->term_id ) . '" ' . selected( $selected, 't:' . $t->term_id, false ) . '>' . esc_html( $t->name ) . '</option>';
			}
			echo '</optgroup>';
		}
		$drops = self::drop_products();
		if ( $drops ) {
			echo '<optgroup label="' . esc_attr__( 'Product drops', 'hyperdrop' ) . '">';
			foreach ( $drops as $d ) {
				echo '<option value="p:' . esc_attr( $d->ID ) . '" ' . selected( $selected, 'p:' . $d->ID, false ) . '>' . esc_html( $d->post_title ) . '</option>';
			}
			echo '</optgroup>';
		}
	}

	public static function scope_label( $r, $html = true ) {
		if ( (int) $r->term_id ) {
			$t    = get_term( (int) $r->term_id, 'product_cat' );
			$name = ( $t && ! is_wp_error( $t ) ) ? $t->name : '#' . $r->term_id;
			/* translators: %s: category name */
			$label = sprintf( __( 'Category: %s', 'hyperdrop' ), $name );
			$link = $html ? get_edit_term_link( (int) $r->term_id, 'product_cat' ) : '';
			return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>' : ( $html ? esc_html( $label ) : $label );
		}
		if ( (int) $r->product_id ) {
			$name = get_the_title( $r->product_id );
			$link = $html ? get_edit_post_link( $r->product_id ) : '';
			return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : ( $html ? esc_html( $name ) : $name );
		}
		$any = __( 'Any drop or category', 'hyperdrop' );
		return $html ? esc_html( $any ) : $any;
	}

	/**
	 * URL of a screen. args['tab'] picks the screen (default: codes list).
	 */
	public static function url( $args = array() ) {
		$slugs = self::slugs();
		$key   = isset( $args['tab'] ) ? (string) $args['tab'] : 'codes';
		unset( $args['tab'] );
		if ( 'products' === $key ) {
			// The collection products screen lives under the dashboard page.
			$args = array_merge( array( 'tab' => 'products' ), $args );
			$key  = 'dashboard';
		}
		$slug = isset( $slugs[ $key ] ) ? $slugs[ $key ] : $slugs['codes'];
		// Every HyperDrop link carries a navigation nonce, checked in nav().
		$args['_hdnav'] = wp_create_nonce( 'hyperdrop_nav' );
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
	}


	protected static function current_tab() {
		$tab = array_search( self::current_page(), self::slugs(), true );
		if ( 'dashboard' === $tab ) {
			$sub = sanitize_key( self::nav( 'tab' ) );
			if ( 'products' === $sub || ( $sub && isset( self::slugs()[ $sub ] ) ) ) {
				return $sub;
			}
		}
		return $tab ? $tab : 'dashboard';
	}


	/** Nonce action that the current admin-post handler was checked against (see guard()). */
	protected static $verified_action = '';

	/**
	 * Permission + nonce check for HyperDrop's admin actions (admin-post handlers).
	 *
	 * @param string $nonce_action Nonce action of the form or link.
	 */
	public static function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
	}

	/**
	 * Permission + nonce check in one call (kept for add-ons; HyperDrop's own handlers check inline).
	 *
	 * @param string $nonce_action Nonce action of the form or link.
	 */
	public static function guard( $nonce_action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
		check_admin_referer( $nonce_action );
		self::$verified_action = $nonce_action;
	}


	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	public static function page() {
		$tab   = self::current_tab();
		$flash = self::take_flash();
		$msg   = $flash ? $flash[0] : '';
		$type  = $flash ? $flash[1] : 'success';
		if ( 'wizard' === $tab ) {
			echo '<div class="wrap">';
			if ( $msg ) {
				echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $msg ) . '</p></div>';
			}
			HyperDrop_Wizard::render();
			echo '</div>';
			return;
		}
		$tabs = array_intersect_key( self::tab_labels(), self::slugs() );
		unset( $tabs['wizard'] );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline hyperdrop-title"><img src="<?php echo esc_url( HYPERDROP_URL . 'assets/images/hyperdrop-logo.png' ); ?>" width="32" height="32" alt="" /> <?php esc_html_e( 'HyperDrop', 'hyperdrop' ); ?> <small style="font-size:12px;color:#646970;font-weight:400">v<?php echo esc_html( HYPERDROP_VERSION ); ?></small></h1>
			<a href="<?php echo esc_url( self::url( array( 'tab' => 'wizard' ) ) ); ?>" class="page-title-action"><?php esc_html_e( '+ New exclusive drop', 'hyperdrop' ); ?></a>
			<hr class="wp-header-end">
			<?php if ( $msg ) : ?>
				<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>
			<?php self::timezone_notice(); ?>
			<?php if ( HyperDrop_Drop::shopper_view() ) : ?>
				<div class="notice notice-info"><p><?php esc_html_e( '👁 You are viewing the store as a shopper: locks apply to you too (drops in test mode stay visible to you). Switch back from the HyperDrop menu in the admin bar.', 'hyperdrop' ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<a class="nav-tab <?php echo $tab === $k ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => $k ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'products' === $tab ) {
				HyperDrop_Drop_Products::render();
			} elseif ( 'dashboard' === $tab ) {
				self::tab_dashboard();
			} elseif ( 'generate' === $tab ) {
				self::tab_generate();
			} elseif ( 'limits' === $tab ) {
				self::tab_limits();
			} elseif ( 'settings' === $tab ) {
				self::tab_settings();
			} elseif ( 'design' === $tab ) {
				HyperDrop_Design::tab();
			} elseif ( 'pro' === $tab && ! defined( 'HYPERDROP_PRO_VERSION' ) ) {
				self::tab_pro();
			} elseif ( has_action( 'hyperdrop_admin_tab_' . $tab ) ) {
				do_action( 'hyperdrop_admin_tab_' . $tab );
			} else {
				self::tab_codes();
			}
			?>
		</div>
		<?php
	}

	/**
	 * What the optional Pro add-on adds. Information only — nothing here is locked.
	 */
	protected static function tab_pro() {
		$features = array(
			__( 'Discounts on codes', 'hyperdrop' )  => __( 'Give a code a percentage or a fixed amount off each exclusive item.', 'hyperdrop' ),
			__( 'Waitlist you approve', 'hyperdrop' ) => __( 'Shoppers join a list; you pick who gets in, one by one or all at once.', 'hyperdrop' ),
			__( 'Background images', 'hyperdrop' )   => __( 'A photo behind the unlock card, inside it or full width, with a different image per drop.', 'hyperdrop' ),
			__( 'CSV export', 'hyperdrop' )          => __( 'Download your codes and sign-ups.', 'hyperdrop' ),
		);
		?>
		<div class="hyperdrop-card" style="max-width:760px;margin-top:16px">
			<h2><?php esc_html_e( 'HyperDrop Pro', 'hyperdrop' ); ?></h2>
			<p><?php esc_html_e( 'Everything in HyperDrop is free and stays free. HyperDrop Pro is a separate add-on for stores that want more:', 'hyperdrop' ); ?></p>
			<ul class="hyperdrop-pro-list">
				<?php foreach ( $features as $title => $desc ) : ?>
					<li><strong><?php echo esc_html( $title ); ?></strong> — <?php echo esc_html( $desc ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button button-primary" href="https://zyrixcode.com/hyperdrop" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about HyperDrop Pro', 'hyperdrop' ); ?></a></p>
		</div>
		<?php
	}

	protected static function tab_dashboard() {
		global $wpdb;
		$stats = HyperDrop_Codes::stats();
		$reds  = HyperDrop_DB::redemptions_table();
		$orders_total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT order_id) FROM %i WHERE scope <> %s', $reds, '' ) );

		// Exclusive sales: line totals of locked items on those orders (most recent 500 orders).
		$order_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT order_id FROM %i WHERE scope <> %s ORDER BY order_id DESC LIMIT %d', $reds, '', 500 ) );
		$sales     = 0;
		$units     = 0;
		foreach ( $order_ids as $oid ) {
			$o = wc_get_order( $oid );
			if ( ! $o || in_array( $o->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				continue;
			}
			foreach ( $o->get_items() as $item ) {
				if ( $item->get_meta( '_hyperdrop_scopes' ) ) {
					$sales += (float) $item->get_total();
					$units += (int) $item->get_quantity();
				}
			}
		}

		$rows = array();
		foreach ( self::protected_terms() as $t ) {
			$rows[ 't:' . $t->term_id ] = array( $t->name, 'preview' === HyperDrop_Drop::term_settings( $t->term_id )['visibility'] ? __( 'Category (preview)', 'hyperdrop' ) : __( 'Category (hidden)', 'hyperdrop' ), HyperDrop_Drop::term_settings( $t->term_id ), get_edit_term_link( $t->term_id, 'product_cat' ), get_term_link( $t ), HyperDrop_Drop::is_term_gated( $t->term_id ), 0, $t->term_id );
		}
		foreach ( self::drop_products() as $d ) {
			$rows[ 'p:' . $d->ID ] = array( $d->post_title, __( 'Product drop', 'hyperdrop' ), HyperDrop_Drop::settings( $d->ID ), get_edit_post_link( $d->ID ), get_permalink( $d->ID ), HyperDrop_Drop::is_product_gated( $d->ID ), $d->ID, 0 );
		}
		$recent = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source = %s ORDER BY id DESC LIMIT %d', HyperDrop_DB::codes_table(), 'signup', 8 ) );
		?>
		<div class="hyperdrop-stats">
			<div class="hyperdrop-stat"><strong><?php echo esc_html( count( $rows ) ); ?></strong><?php esc_html_e( 'Exclusive collections & drops', 'hyperdrop' ); ?></div>
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $stats['signups'] ); ?></strong><?php esc_html_e( 'Email sign-ups', 'hyperdrop' ); ?></div>
			<?php do_action( 'hyperdrop_dashboard_stats', $stats ); ?>
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $orders_total ); ?></strong><?php esc_html_e( 'Exclusive orders', 'hyperdrop' ); ?></div>
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $units ); ?></strong><?php esc_html_e( 'Items sold', 'hyperdrop' ); ?></div>
			<div class="hyperdrop-stat"><strong><?php echo wp_kses_post( wc_price( $sales ) ); ?></strong><?php esc_html_e( 'Exclusive sales', 'hyperdrop' ); ?></div>
		</div>

		<div class="hyperdrop-dash-grid">
			<div>
				<div class="hyperdrop-card">
					<h2><?php esc_html_e( 'Your exclusive collections & drops', 'hyperdrop' ); ?></h2>
					<?php if ( ! $rows ) : ?>
						<p><?php esc_html_e( 'Nothing is locked yet.', 'hyperdrop' ); ?></p>
						<p><a class="button button-primary button-hero" href="<?php echo esc_url( self::url( array( 'tab' => 'wizard' ) ) ); ?>"><?php esc_html_e( '+ Set up your first exclusive drop', 'hyperdrop' ); ?></a></p>
					<?php else : ?>
					<table class="widefat striped">
						<thead><tr>
							<th><?php esc_html_e( 'Name', 'hyperdrop' ); ?></th>
							<th><?php esc_html_e( 'Status', 'hyperdrop' ); ?></th>
							<th><?php esc_html_e( 'Sign-ups', 'hyperdrop' ); ?></th>
							<th><?php esc_html_e( 'Codes', 'hyperdrop' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'hyperdrop' ); ?></th>
							<th></th>
						</tr></thead>
						<tbody>
						<?php
						foreach ( $rows as $scope => $r ) :
							list( $name, $type, $set, $edit, $view, $locked, $pid, $tid ) = $r;
							$limits  = HyperDrop_Limits::get( $scope );
							$used    = HyperDrop_Limits::signups_used( $scope );
							$codes   = HyperDrop_Codes::query( array( 'product_id' => $pid, 'term_id' => $tid, 'per_page' => 1 ) )['total'];
							$orders  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT order_id) FROM %i WHERE scope = %s', $reds, $scope ) );
							$modes   = HyperDrop_Drop::signup_modes();
							?>
							<tr>
								<td><strong><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $name ); ?></a></strong><br><small><?php
								$hyperdrop_parts = array( $type, isset( $modes[ $set['signup'] ] ) ? $modes[ $set['signup'] ] : '' );
								$hyperdrop_parts = array_filter( (array) apply_filters( 'hyperdrop_drop_summary', $hyperdrop_parts, $scope ) );
								echo esc_html( implode( ' · ', $hyperdrop_parts ) );
								?></small></td>
								<td>
									<?php
									$hyperdrop_ph    = HyperDrop_Schedule::phase( $scope );
									$hyperdrop_icons = array(
										'upcoming' => array( '⏳', 'pending' ),
										'live'     => array( '🔒', 'active' ),
										'public'   => array( '🔓', '' ),
										'ended'    => array( '⛔', 'disabled' ),
									);
									?>
									<?php if ( HyperDrop_Drop::is_testing_scope( $scope ) ) : ?>
										<span class="hyperdrop-status hyperdrop-status-pending"><?php esc_html_e( '🧪 Test mode', 'hyperdrop' ); ?></span>
										<?php self::testing_button( $scope, false ); ?><br>
										<small><?php esc_html_e( 'Hidden from the public. When live:', 'hyperdrop' ); ?></small><br>
									<?php endif; ?>
									<span class="hyperdrop-status hyperdrop-status-<?php echo esc_attr( $hyperdrop_icons[ $hyperdrop_ph ][1] ); ?>"><?php echo esc_html( $hyperdrop_icons[ $hyperdrop_ph ][0] . ' ' . HyperDrop_Schedule::phase_label( $hyperdrop_ph ) ); ?></span>
									<?php $hyperdrop_sum = HyperDrop_Schedule::summary( $scope ); ?>
									<?php if ( $hyperdrop_sum ) : ?><br><small><?php echo esc_html( $hyperdrop_sum ); ?></small><?php endif; ?>
								</td>
								<td><?php echo esc_html( $limits['max_signups'] ? $used . ' / ' . $limits['max_signups'] : $used ); ?></td>
								<td><?php echo esc_html( $codes ); ?></td>
								<td><?php echo esc_html( $orders ); ?></td>
								<td style="white-space:nowrap">
									<?php if ( $tid ) : ?>
										<a href="<?php echo esc_url( HyperDrop_Drop_Products::url( $tid ) ); ?>"><strong><?php /* translators: %d: count */ printf( esc_html__( 'Products (%d)', 'hyperdrop' ), (int) HyperDrop_Drop_Products::count( $tid ) ); ?></strong></a> ·
									<?php else : ?>
										<a href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>"><?php esc_html_e( 'Edit product', 'hyperdrop' ); ?></a> ·
									<?php endif; ?>
									<a href="<?php echo esc_url( self::url( array( 'scope' => $scope ) ) ); ?>"><?php esc_html_e( 'Codes', 'hyperdrop' ); ?></a> ·
									<a href="<?php echo esc_url( self::url( array( 'tab' => 'limits' ) ) ); ?>"><?php esc_html_e( 'Limits', 'hyperdrop' ); ?></a> ·
									<a href="<?php echo esc_url( $view ); ?>" target="_blank"><?php esc_html_e( 'View', 'hyperdrop' ); ?></a>
									<?php if ( ! HyperDrop_Drop::is_testing_scope( $scope ) ) : ?>
										<br><?php self::testing_button( $scope, true ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>
				</div>

				<div class="hyperdrop-card">
					<h2><?php esc_html_e( 'Latest email sign-ups', 'hyperdrop' ); ?></h2>
					<?php if ( ! $recent ) : ?>
						<p><?php esc_html_e( 'No sign-ups yet.', 'hyperdrop' ); ?></p>
					<?php else : ?>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( $recent as $r ) : ?>
							<tr>
								<td><?php echo esc_html( $r->email ); ?></td>
								<td><?php echo wp_kses_post( self::scope_label( $r ) ); ?></td>
								<td><span class="hyperdrop-status hyperdrop-status-<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( self::status_label( $r->status ) ); ?></span></td>
								<td><small><?php
								/* translators: %s: time span, e.g. "5 mins" */
								echo esc_html( sprintf( __( '%s ago', 'hyperdrop' ), human_time_diff( strtotime( $r->created_at ), strtotime( current_time( 'mysql' ) ) ) ) );
								?></small></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'See all codes', 'hyperdrop' ); ?> →</a></p>
					<?php endif; ?>
				</div>
			</div>

			<div>
				<div class="hyperdrop-card hyperdrop-quick">
					<h2><?php esc_html_e( 'Quick actions', 'hyperdrop' ); ?></h2>
					<a class="button button-primary button-hero" style="width:100%;text-align:center;margin-bottom:10px" href="<?php echo esc_url( self::url( array( 'tab' => 'wizard' ) ) ); ?>"><?php esc_html_e( '+ New exclusive drop', 'hyperdrop' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'generate' ) ) ); ?>"><?php esc_html_e( 'Create / email codes', 'hyperdrop' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'limits' ) ) ); ?>"><?php esc_html_e( 'Set limits', 'hyperdrop' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) ); ?>"><?php esc_html_e( 'Protect a category', 'hyperdrop' ); ?></a>
					<?php do_action( 'hyperdrop_quick_actions' ); ?>
				</div>

				<div class="hyperdrop-card">
					<h2><?php esc_html_e( 'Set up an exclusive launch', 'hyperdrop' ); ?></h2>
					<ol class="hyperdrop-steps">
						<li class="<?php echo self::protected_terms() || self::drop_products() ? 'done' : ''; ?>"><?php esc_html_e( 'Products → Categories → edit your "Exclusive" category → tick "Protect this category".', 'hyperdrop' ); ?></li>
						<li><?php esc_html_e( 'Choose how people get codes: instant email or codes from you only.', 'hyperdrop' ); ?></li>
						<li><?php esc_html_e( 'Set limits (per item, per order, orders per customer, sign-up spots).', 'hyperdrop' ); ?></li>
						<li><?php echo wp_kses_post( __( 'Optional: add <code>[hyperdrop category="exclusive"]</code> to the home page.', 'hyperdrop' ) ); ?></li>
						<li class="<?php echo $stats['total'] ? 'done' : ''; ?>"><?php esc_html_e( 'Create codes or email them to your VIP list.', 'hyperdrop' ); ?></li>
					</ol>
				</div>
			</div>
		</div>
		<?php
	}

	protected static function tab_codes() {
		$scope                        = self::current_scope();
		list( $product_id, $term_id ) = self::parse_scope( $scope );
		$status                       = sanitize_key( self::nav( 'status' ) );
		$status                       = in_array( $status, array( 'active', 'pending', 'disabled' ), true ) ? $status : '';
		$search                       = self::nav( 's' );
		$paged                        = max( 1, absint( self::nav( 'paged', '1' ) ) );
		$stats  = HyperDrop_Codes::stats();
		$result = HyperDrop_Codes::query(
			array(
				'product_id' => $product_id,
				'term_id'    => $term_id,
				'status'     => $status,
				'search'     => $search,
				'page'       => $paged,
				'per_page'   => 50,
			)
		);
		$drops  = self::drop_products();
		$pages  = (int) ceil( $result['total'] / 50 );
		?>
		<div class="hyperdrop-stats">
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $stats['total'] ); ?></strong><?php esc_html_e( 'Codes', 'hyperdrop' ); ?></div>
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $stats['signups'] ); ?></strong><?php esc_html_e( 'Email requests', 'hyperdrop' ); ?></div>
			<div class="hyperdrop-stat"><strong><?php echo esc_html( $stats['redeemed'] ); ?></strong><?php esc_html_e( 'Used at checkout', 'hyperdrop' ); ?></div>
		</div>

		<form method="get" style="margin-bottom:10px">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::slugs()['codes'] ); ?>" />
			<?php self::nav_field(); ?>
			<select name="scope">
				<?php self::scope_options( $scope, __( 'All codes', 'hyperdrop' ) ); ?>
			</select>
			<select name="status">
				<option value=""><?php esc_html_e( 'Any status', 'hyperdrop' ); ?></option>
				<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'hyperdrop' ); ?></option>
				<?php if ( $stats['pending'] ) : ?>
					<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Waiting', 'hyperdrop' ); ?></option>
				<?php endif; ?>
				<option value="disabled" <?php selected( $status, 'disabled' ); ?>><?php esc_html_e( 'Disabled', 'hyperdrop' ); ?></option>
			</select>
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Code or email', 'hyperdrop' ); ?>" />
			<button class="button"><?php esc_html_e( 'Filter', 'hyperdrop' ); ?></button>
		</form>

		<?php
		ob_start();
		/** Add-ons can add buttons above the codes table. */
		do_action( 'hyperdrop_codes_toolbar', $scope, $status, $stats );
		$hyperdrop_toolbar = trim( ob_get_clean() );
		if ( $hyperdrop_toolbar ) {
			echo '<p>' . wp_kses( $hyperdrop_toolbar, hyperdrop_allowed_html() ) . '</p>';
		}
		?>

		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Code', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Unlocks', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Email', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Status', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Uses', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Expires', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Emailed', 'hyperdrop' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'hyperdrop' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $result['rows'] ) : ?>
				<tr><td colspan="8"><?php esc_html_e( 'No codes yet. Protect a category or turn on "Exclusive drop" on a product, then create codes or let shoppers request them.', 'hyperdrop' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $result['rows'] as $r ) : ?>
				<tr>
					<td><span class="hyperdrop-code"><?php echo esc_html( $r->code ); ?></span><?php do_action( 'hyperdrop_code_badges', $r ); ?><br><small><?php echo 'signup' === $r->source ? esc_html__( 'Requested by email', 'hyperdrop' ) : esc_html__( 'Created by admin', 'hyperdrop' ); ?></small></td>
					<td><?php echo wp_kses_post( self::scope_label( $r ) ); ?></td>
					<td><?php echo esc_html( $r->email ? $r->email : '–' ); ?></td>
					<?php $hyperdrop_expired = 'active' === $r->status && $r->expires_at && strtotime( $r->expires_at ) < strtotime( current_time( 'mysql' ) ); ?>
					<td><span class="hyperdrop-status hyperdrop-status-<?php echo esc_attr( $hyperdrop_expired ? 'disabled' : $r->status ); ?>"><?php echo esc_html( $hyperdrop_expired ? __( 'Expired', 'hyperdrop' ) : self::status_label( $r->status ) ); ?></span></td>
					<td><?php echo esc_html( $r->uses . ' / ' . ( (int) $r->max_uses ? $r->max_uses : '∞' ) ); ?></td>
					<td><?php echo esc_html( $r->expires_at ? mysql2date( 'M j, Y g:ia', $r->expires_at ) : '–' ); ?></td>
					<td><?php echo esc_html( $r->sent_at ? mysql2date( 'M j g:ia', $r->sent_at ) : '–' ); ?></td>
					<td class="hyperdrop-actions">
						<?php
						do_action( 'hyperdrop_code_row_actions', $r );
						if ( 'active' === $r->status && $r->email ) {
							self::action_button( $r, 'send', $r->sent_at ? __( 'Resend', 'hyperdrop' ) : __( 'Email code', 'hyperdrop' ) );
						}
						if ( 'disabled' === $r->status ) {
							self::action_button( $r, 'enable', __( 'Enable', 'hyperdrop' ) );
						} else {
							self::action_button( $r, 'disable', __( 'Disable', 'hyperdrop' ) );
						}
						self::action_button( $r, 'delete', __( 'Delete', 'hyperdrop' ) );
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
			<p>
			<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
				<?php if ( $i === $paged ) : ?>
					<strong><?php echo esc_html( $i ); ?></strong>
				<?php else : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => 'codes', 'scope' => $scope, 'status' => $status, 's' => $search, 'paged' => $i ) ) ); ?>"><?php echo esc_html( $i ); ?></a>
				<?php endif; ?>
			<?php endfor; ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * "Site time: America/Chicago — now Nov 14, 10:52am".
	 */
	public static function site_time_hint() {
		/* translators: 1: timezone, 2: current site time */
		return '<span class="description">' . esc_html( sprintf( __( 'Site time (%1$s) — now %2$s', 'hyperdrop' ), wp_timezone_string(), wp_date( 'M j, g:ia' ) ) ) . '</span>';
	}

	/**
	 * Warn when the site still runs on UTC — every date in the plugin uses the site clock.
	 */
	public static function timezone_notice() {
		$tz = wp_timezone_string();
		if ( ! in_array( $tz, array( 'UTC', '+00:00', 'UTC+0' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . wp_kses_post(
			sprintf(
				/* translators: 1: current site time, 2: settings link */
				__( '<strong>Your site clock is set to UTC</strong> (it thinks it is %1$s now). Code expiry dates and drop schedules use this clock, so times you enter may be hours off. <a href="%2$s">Set your timezone</a> (pick your city, e.g. Chicago).', 'hyperdrop' ),
				esc_html( wp_date( 'g:ia' ) ),
				esc_url( admin_url( 'options-general.php#timezone_string' ) )
			)
		) . '</p></div>';
	}

	protected static function status_label( $s ) {
		$l = array(
			'active'   => __( 'Active', 'hyperdrop' ),
			'pending'  => __( 'Waiting', 'hyperdrop' ),
			'disabled' => __( 'Disabled', 'hyperdrop' ),
		);
		return isset( $l[ $s ] ) ? $l[ $s ] : $s;
	}

	public static function action_button( $r, $act, $label ) {
		$confirm = 'delete' === $act ? ' data-hyperdrop-confirm="' . esc_attr__( 'Delete this code?', 'hyperdrop' ) . '"' : '';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo $confirm; // phpcs:ignore ?>>
			<?php wp_nonce_field( 'hyperdrop_code_action' ); ?>
			<input type="hidden" name="action" value="hyperdrop_code_action" />
			<input type="hidden" name="id" value="<?php echo esc_attr( $r->id ); ?>" />
			<input type="hidden" name="act" value="<?php echo esc_attr( $act ); ?>" />
			<button class="button-link<?php echo 'delete' === $act ? ' button-link-delete' : ''; ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	protected static function tab_generate() {
		$drops = self::drop_products();
		$pre   = self::current_scope();
		?>
		<?php if ( ! $drops && ! self::protected_terms() ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'Tip: first protect a category (Products → Categories → edit → Exclusive access) or turn on "Exclusive drop" on a product.', 'hyperdrop' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hyperdrop_generate' ); ?>
			<input type="hidden" name="action" value="hyperdrop_generate" />
			<table class="form-table" role="presentation">
				<tr>
					<th><label for="hyperdrop_product"><?php esc_html_e( 'Unlocks', 'hyperdrop' ); ?></label></th>
					<td>
						<select name="scope" id="hyperdrop_product">
							<?php self::scope_options( $pre, __( 'Any drop or protected category', 'hyperdrop' ) ); ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="hyperdrop_emails"><?php esc_html_e( 'Send to emails', 'hyperdrop' ); ?></label></th>
					<td>
						<textarea name="emails" id="hyperdrop_emails" rows="6" class="large-text code" placeholder="vip1@example.com&#10;vip2@example.com"></textarea>
						<p class="description"><?php esc_html_e( 'Optional. One email per line (or comma separated). Each person gets their own code by email. Leave empty to just create codes you share yourself.', 'hyperdrop' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="hyperdrop_count"><?php esc_html_e( 'How many codes', 'hyperdrop' ); ?></label></th>
					<td><input type="number" name="count" id="hyperdrop_count" value="10" min="1" max="1000" class="small-text" />
					<p class="description"><?php esc_html_e( 'Used only when no emails are entered.', 'hyperdrop' ); ?></p></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_custom"><?php esc_html_e( 'Custom code', 'hyperdrop' ); ?></label></th>
					<td><input type="text" name="custom" id="hyperdrop_custom" class="regular-text" placeholder="VIPLAUNCH" />
					<p class="description"><?php esc_html_e( 'Optional. Creates one shared code with this exact text (e.g. for an Instagram story). Pair it with a higher "Max uses".', 'hyperdrop' ); ?></p></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_max_uses"><?php esc_html_e( 'Max uses per code', 'hyperdrop' ); ?></label></th>
					<td><input type="number" name="max_uses" id="hyperdrop_max_uses" value="1" min="0" class="small-text" />
					<p class="description"><?php esc_html_e( 'Product drops: number of orders. Categories: number of times the code can be entered (people/devices). 0 = unlimited.', 'hyperdrop' ); ?></p></td>
				</tr>
				<?php do_action( 'hyperdrop_generate_fields' ); ?>
				<tr>
					<th><label for="hyperdrop_expires"><?php esc_html_e( 'Expires', 'hyperdrop' ); ?></label></th>
					<td><input type="datetime-local" name="expires" id="hyperdrop_expires" /> <?php echo wp_kses_post( self::site_time_hint() ); ?></td>
				</tr>
			</table>
			<?php submit_button( __( 'Create codes', 'hyperdrop' ) ); ?>
		</form>
		<?php
	}

	protected static function tab_settings() {
		$d = HyperDrop_Mailer::defaults();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hyperdrop_settings' ); ?>
			<input type="hidden" name="action" value="hyperdrop_settings" />
			<table class="form-table" role="presentation">
				<tr>
					<th><label for="hyperdrop_prefix"><?php esc_html_e( 'Code prefix', 'hyperdrop' ); ?></label></th>
					<td><input type="text" id="hyperdrop_prefix" name="prefix" value="<?php echo esc_attr( get_option( 'hyperdrop_code_prefix', 'DROP' ) ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Generated codes look like PREFIX-ABCD-2345. Leave empty for no prefix.', 'hyperdrop' ); ?></p></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_subject"><?php esc_html_e( 'Email subject', 'hyperdrop' ); ?></label></th>
					<td><input type="text" id="hyperdrop_subject" name="subject" value="<?php echo esc_attr( get_option( 'hyperdrop_email_subject', '' ) ); ?>" placeholder="<?php echo esc_attr( $d['subject'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_heading"><?php esc_html_e( 'Email heading', 'hyperdrop' ); ?></label></th>
					<td><input type="text" id="hyperdrop_heading" name="heading" value="<?php echo esc_attr( get_option( 'hyperdrop_email_heading', '' ) ); ?>" placeholder="<?php echo esc_attr( $d['heading'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_body"><?php esc_html_e( 'Email message', 'hyperdrop' ); ?></label></th>
					<td><textarea id="hyperdrop_body" name="body" rows="6" class="large-text" placeholder="<?php echo esc_attr( $d['body'] ); ?>"><?php echo esc_textarea( get_option( 'hyperdrop_email_body', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Placeholders: {code}, {product}, {site}, {link}. A one-tap "unlock" button is added below the message automatically.', 'hyperdrop' ); ?></p></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_button"><?php esc_html_e( 'Button text', 'hyperdrop' ); ?></label></th>
					<td><input type="text" id="hyperdrop_button" name="button" value="<?php echo esc_attr( get_option( 'hyperdrop_email_button', '' ) ); ?>" placeholder="<?php echo esc_attr( $d['button'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="hyperdrop_store_language"><?php esc_html_e( 'Store language', 'hyperdrop' ); ?></label></th>
					<td>
						<select id="hyperdrop_store_language" name="store_language">
							<option value="auto" <?php selected( HyperDrop_I18n::setting(), 'auto' ); ?>><?php esc_html_e( 'Same as the site language', 'hyperdrop' ); ?></option>
							<option value="en" <?php selected( HyperDrop_I18n::setting(), 'en' ); ?>>English</option>
							<option value="es" <?php selected( HyperDrop_I18n::setting(), 'es' ); ?>>Español</option>
							<option value="visitor" <?php selected( HyperDrop_I18n::setting(), 'visitor' ); ?>><?php esc_html_e( 'Match each shopper (English or Spanish)', 'hyperdrop' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Language of everything shoppers see: the unlock card, messages, and the code emails. The admin screens follow your own profile language.', 'hyperdrop' ); ?></p>
						<p class="description"><?php esc_html_e( '"Match each shopper": people whose phone or browser is in Spanish see Spanish, everyone else sees English. Their code emails, and the "It\'s live!" email, use the same language. Emails you send from the admin (like a VIP list) use the site language.', 'hyperdrop' ); ?></p>
						<p class="description"><?php esc_html_e( 'Custom email texts saved above are sent exactly as written — leave them empty to use the translated defaults.', 'hyperdrop' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	protected static function limit_cell( $scope, $key, $value, $applies ) {
		list( $type ) = HyperDrop_Limits::split( $scope );
		if ( ! in_array( $type, $applies, true ) ) {
			return '<td>&ndash;</td>';
		}
		$extra = '';
		if ( 'max_signups' === $key ) {
			/* translators: %d: number of sign-ups */
			$extra = '<br><small>' . esc_html( sprintf( _n( '%d signed up', '%d signed up', HyperDrop_Limits::signups_used( $scope ), 'hyperdrop' ), HyperDrop_Limits::signups_used( $scope ) ) ) . '</small>';
		}
		return '<td><input type="number" min="0" step="1" name="limits[' . esc_attr( $scope ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $value ? $value : '' ) . '" placeholder="' . esc_attr__( 'No limit', 'hyperdrop' ) . '" />' . $extra . '</td>';
	}

	protected static function limits_table( $rows, $type, $title, $empty ) {
		$fields = array_filter(
			HyperDrop_Limits::fields(),
			function ( $f ) use ( $type ) {
				return in_array( $type, $f[1], true );
			}
		);
		echo '<h2>' . esc_html( $title ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="description">' . esc_html( $empty ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'hyperdrop' ) . '</th>';
		foreach ( $fields as $f ) {
			echo '<th>' . esc_html( $f[0] ) . '<small>' . esc_html( $f[2] ) . '</small></th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $scope => $r ) {
			$l = HyperDrop_Limits::get( $scope );
			echo '<tr><td><strong><a href="' . esc_url( $r['edit'] ) . '">' . esc_html( $r['name'] ) . '</a></strong><br>';
			echo $r['locked'] ? '<small class="hyperdrop-locked">' . esc_html( HyperDrop_Schedule::phase_label( HyperDrop_Schedule::phase( $scope ) ) ) . ' — ' . esc_html__( 'limits active', 'hyperdrop' ) . '</small>' : '<small class="hyperdrop-open">' . esc_html__( 'Open to everyone — limits paused', 'hyperdrop' ) . '</small>';
			echo '</td>';
			foreach ( $fields as $k => $f ) {
				echo wp_kses( self::limit_cell( $scope, $k, isset( $l[ $k ] ) ? $l[ $k ] : 0, $f[1] ), hyperdrop_allowed_html() );
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	protected static function tab_limits() {
		$cats = array();
		foreach ( self::protected_terms() as $t ) {
			$cats[ 't:' . $t->term_id ] = array(
				'name'   => $t->name,
				'edit'   => get_edit_term_link( $t->term_id, 'product_cat' ),
				'locked' => HyperDrop_Drop::is_term_gated( $t->term_id ),
			);
		}
		$prods = array();
		foreach ( self::drop_products() as $d ) {
			$prods[ 'p:' . $d->ID ] = array(
				'name'   => $d->post_title,
				'edit'   => get_edit_post_link( $d->ID ),
				'locked' => HyperDrop_Drop::is_product_gated( $d->ID ),
			);
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hyperdrop-limits">
			<?php wp_nonce_field( 'hyperdrop_limits' ); ?>
			<input type="hidden" name="action" value="hyperdrop_limits" />
			<p><?php esc_html_e( 'Leave a box empty for no limit. Limits apply while a collection or drop is locked, and are checked when adding to cart and again at checkout.', 'hyperdrop' ); ?></p>

			<?php
			self::limits_table( $cats, 't', __( 'Protected categories', 'hyperdrop' ), __( 'No protected categories yet. Go to Products → Categories, edit one and tick "Protect this category".', 'hyperdrop' ) );
			self::limits_table( $prods, 'p', __( 'Product drops', 'hyperdrop' ), __( 'No product drops yet. Edit a product and turn on "Exclusive drop" in its Exclusive Drop tab.', 'hyperdrop' ) );
			?>

			<h2><?php esc_html_e( 'Codes & security', 'hyperdrop' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( HyperDrop_Limits::globals() as $k => $g ) : ?>
					<tr>
						<th><label for="hyperdrop_g_<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $g[0] ); ?></label></th>
						<td>
							<input type="number" min="0" step="1" class="small-text" id="hyperdrop_g_<?php echo esc_attr( $k ); ?>" name="globals[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( HyperDrop_Limits::global_value( $k ) ); ?>" />
							<p class="description"><?php echo esc_html( $g[2] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p class="description"><?php esc_html_e( '"Orders per customer" matches by store account and by email — including the email the access code was sent to — so using a different billing email won\'t get around it.', 'hyperdrop' ); ?></p>
			<?php submit_button( __( 'Save limits', 'hyperdrop' ) ); ?>
		</form>
		<?php
	}

	public static function do_limits() {
		self::require_cap();
		check_admin_referer( 'hyperdrop_limits' );
		self::$verified_action = 'hyperdrop_limits';
		// Every value is a whole number: sanitize them all now (absint), and validate the keys below.
		$limits  = isset( $_POST['limits'] ) && is_array( $_POST['limits'] ) ? map_deep( wp_unslash( $_POST['limits'] ), 'absint' ) : array();
		$globals = isset( $_POST['globals'] ) && is_array( $_POST['globals'] ) ? map_deep( wp_unslash( $_POST['globals'] ), 'absint' ) : array();
		foreach ( $limits as $scope => $vals ) {
			$scope = sanitize_text_field( (string) $scope );
			// Only "t:<collection id>" or "p:<product id>" that really exist.
			if ( ! preg_match( '/^[tp]:\d+$/', $scope ) || ! is_array( $vals ) ) {
				continue;
			}
			list( $type, $id ) = HyperDrop_Limits::split( $scope );
			$valid             = 't' === $type ? (bool) get_term( $id, 'product_cat' ) : 'product' === get_post_type( $id );
			if ( $valid ) {
				// Only the limit names this kind of drop has; HyperDrop_Limits::set() ignores anything else.
				HyperDrop_Limits::set( $scope, array_intersect_key( $vals, HyperDrop_Limits::defaults( $type ) ) );
			}
		}
		foreach ( array_keys( HyperDrop_Limits::globals() ) as $k ) {
			if ( isset( $globals[ $k ] ) ) {
				update_option( 'hyperdrop_limit_' . $k, absint( $globals[ $k ] ) );
			}
		}
		self::done( __( 'Limits saved.', 'hyperdrop' ), array( 'tab' => 'limits' ) );
	}

	/* ------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------ */

	public static function done( $msg, $args = array() ) {
		self::flash( $msg );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Keep a message for the current user's next HyperDrop screen ("Saved", "3 codes created"…),
	 * instead of passing it in the URL.
	 *
	 * @param string $msg   Message.
	 * @param string $type  success | error.
	 */
	public static function flash( $msg, $type = 'success' ) {
		if ( '' !== (string) $msg ) {
			set_transient( 'hyperdrop_flash_' . get_current_user_id(), array( (string) $msg, 'error' === $type ? 'error' : 'success' ), 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Take (and clear) the current user's pending message.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function take_flash() {
		$key = 'hyperdrop_flash_' . get_current_user_id();
		$f   = get_transient( $key );
		if ( ! is_array( $f ) ) {
			return null;
		}
		delete_transient( $key );
		return array( (string) $f[0], (string) $f[1] );
	}

	/**
	 * The HyperDrop admin page being shown, from WordPress itself (not from the URL).
	 *
	 * @return string Page slug, or ''.
	 */
	public static function current_page() {
		global $plugin_page;
		return is_string( $plugin_page ) ? sanitize_key( $plugin_page ) : '';
	}

	/**
	 * Read a navigation value (tab, drop, filter, search, page number) from a HyperDrop
	 * admin link. Links and filter forms carry a "hyperdrop_nav" nonce (see url() and
	 * nav_field()); without a valid nonce and the right permission, nothing is read.
	 *
	 * @param string $key     Query argument.
	 * @param string $default Value when missing or not verified.
	 * @return string Sanitized text.
	 */
	public static function nav( $key, $default = '' ) {
		static $ok = null;
		if ( null === $ok ) {
			$ok = current_user_can( self::CAP )
				&& isset( $_GET['_hdnav'] )
				&& false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_hdnav'] ) ), 'hyperdrop_nav' );
		}
		if ( ! $ok || ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) {
			return $default;
		}
		return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
	}

	/**
	 * Hidden nonce field for HyperDrop's GET filter forms (search, status filter).
	 */
	public static function nav_field() {
		echo '<input type="hidden" name="_hdnav" value="' . esc_attr( wp_create_nonce( 'hyperdrop_nav' ) ) . '" />';
	}


	protected static function parse_dt( $v ) {
		$v = sanitize_text_field( $v );
		if ( ! $v ) {
			return '';
		}
		$dt = date_create_immutable( $v, wp_timezone() );
		return $dt ? $dt->format( 'Y-m-d H:i:s' ) : '';
	}

	public static function do_generate() {
		self::require_cap();
		check_admin_referer( 'hyperdrop_generate' );
		self::$verified_action = 'hyperdrop_generate';
		$scope      = self::current_scope();
		list( $product_id, $term_id ) = self::parse_scope( $scope );
		$max_uses   = isset( $_POST['max_uses'] ) ? absint( $_POST['max_uses'] ) : 1;
		$expires    = isset( $_POST['expires'] ) ? self::parse_dt( sanitize_text_field( wp_unslash( $_POST['expires'] ) ) ) : '';
		$custom     = isset( $_POST['custom'] ) ? HyperDrop_Codes::normalize( sanitize_text_field( wp_unslash( $_POST['custom'] ) ) ) : '';
		$count      = isset( $_POST['count'] ) ? min( 1000, max( 1, absint( $_POST['count'] ) ) ) : 1;
		if ( $expires && strtotime( $expires ) <= strtotime( current_time( 'mysql' ) ) ) {
			/* translators: %s: current site time */
			self::done( sprintf( __( 'That expiry time has already passed on the site clock (it is %s now). Codes not created.', 'hyperdrop' ), wp_date( 'M j, g:ia' ) ), array( 'tab' => 'generate' ) );
		}
		$emails_raw = isset( $_POST['emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['emails'] ) ) : '';

		$base = array(
			'product_id' => $product_id,
			'term_id'    => $term_id,
			'max_uses'   => $max_uses,
			'expires_at' => $expires,
			'source'     => 'manual',
		);
		/** Add-ons can add their own fields from the "Create codes" form (nonce already checked). */
		$base = (array) apply_filters( 'hyperdrop_generate_args', $base );

		if ( $custom ) {
			$r = HyperDrop_Codes::create( array_merge( $base, array( 'code' => $custom ) ) );
			if ( is_wp_error( $r ) ) {
				self::done( $r->get_error_message(), array( 'tab' => 'generate' ) );
			}
			/* translators: %s: code */
			self::done( sprintf( __( 'Created code %s.', 'hyperdrop' ), $r->code ), array( 'scope' => $scope ) );
		}

		$emails = array_filter( array_unique( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $emails_raw ) ) ), 'is_email' );
		if ( $emails ) {
			$sent = 0;
			foreach ( $emails as $email ) {
				$r = HyperDrop_Codes::create( array_merge( $base, array( 'email' => $email ) ) );
				if ( ! is_wp_error( $r ) && HyperDrop_Mailer::send_code( $r ) ) {
					++$sent;
				}
			}
			/* translators: 1: emails sent, 2: total */
			self::done( sprintf( __( 'Emailed %1$d of %2$d codes.', 'hyperdrop' ), $sent, count( $emails ) ), array( 'scope' => $scope ) );
		}

		$made = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_wp_error( HyperDrop_Codes::create( $base ) ) ) {
				++$made;
			}
		}
		/* translators: %d: number of codes */
		self::done( sprintf( _n( 'Created %d code.', 'Created %d codes.', $made, 'hyperdrop' ), $made ), array( 'scope' => $scope ) );
	}

	public static function do_code_action() {
		self::require_cap();
		check_admin_referer( 'hyperdrop_code_action' );
		self::$verified_action = 'hyperdrop_code_action';
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$act = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$row = HyperDrop_Codes::get( $id );
		if ( ! $row ) {
			self::done( __( 'Code not found.', 'hyperdrop' ) );
		}
		switch ( $act ) {
			case 'send':
				$ok = HyperDrop_Mailer::send_code( $row );
				self::done( $ok ? __( 'Code emailed.', 'hyperdrop' ) : __( 'Email could not be sent. Check your site email setup.', 'hyperdrop' ) );
				break;
			case 'disable':
				HyperDrop_Codes::update( $id, array( 'status' => 'disabled' ) );
				self::done( __( 'Code disabled.', 'hyperdrop' ) );
				break;
			case 'enable':
				HyperDrop_Codes::update( $id, array( 'status' => 'active' ) );
				self::done( __( 'Code enabled.', 'hyperdrop' ) );
				break;
			case 'delete':
				HyperDrop_Codes::delete( $id );
				self::done( __( 'Code deleted.', 'hyperdrop' ) );
				break;
		}
		/** Add-ons handle their own row actions and return a message. */
		self::done( (string) apply_filters( 'hyperdrop_code_action', '', $act, $row ) );
	}

	public static function do_settings() {
		self::require_cap();
		check_admin_referer( 'hyperdrop_settings' );
		self::$verified_action = 'hyperdrop_settings';
		update_option( 'hyperdrop_code_prefix', isset( $_POST['prefix'] ) ? HyperDrop_Codes::normalize( sanitize_text_field( wp_unslash( $_POST['prefix'] ) ) ) : '' );
		foreach ( array( 'subject', 'heading', 'button' ) as $k ) {
			update_option( 'hyperdrop_email_' . $k, isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '' );
		}
		update_option( 'hyperdrop_email_body', isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '' );
		$lang = isset( $_POST['store_language'] ) ? sanitize_key( wp_unslash( $_POST['store_language'] ) ) : 'auto';
		update_option( HyperDrop_I18n::OPTION, in_array( $lang, array( 'auto', 'en', 'es', 'visitor' ), true ) ? $lang : 'auto' );
		self::done( __( 'Settings saved.', 'hyperdrop' ), array( 'tab' => 'settings' ) );
	}
}
