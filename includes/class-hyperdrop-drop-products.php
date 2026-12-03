<?php
defined( 'ABSPATH' ) || exit;

/**
 * HyperDrop → Dashboard → "Products": manage which products are in a collection drop.
 * Adding/removing just adds/removes the product's category, so it stays in sync with WooCommerce.
 */
class HyperDrop_Drop_Products {

	public static function init() {
		add_action( 'admin_post_hyperdrop_drop_products', array( __CLASS__, 'handle' ) );
	}

	public static function url( $term_id, $args = array() ) {
		return HyperDrop_Admin::url( array_merge( array( 'tab' => 'products', 'term' => (int) $term_id ), $args ) );
	}

	protected static function product_ids_in( $term_id, $children = false ) {
		return get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
				'hyperdrop_skip'       => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy'         => 'product_cat',
						'field'            => 'term_id',
						'terms'            => (int) $term_id,
						'include_children' => $children,
					),
				),
			)
		);
	}

	public static function count( $term_id ) {
		return count( self::product_ids_in( $term_id, true ) );
	}

	protected static function row( $p, $term_id, $mode, $via = '' ) {
		$id    = $p->get_id();
		$cats  = array();
		foreach ( wc_get_product_cat_ids( $id ) as $cid ) {
			if ( (int) $cid !== (int) $term_id ) {
				$t = get_term( $cid, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) {
					$cats[] = $t->name;
				}
			}
		}
		$stock = $p->managing_stock() ? sprintf( /* translators: %d: stock */ __( '%d in stock', 'hyperdrop' ), (int) $p->get_stock_quantity() ) : ( $p->is_in_stock() ? __( 'In stock', 'hyperdrop' ) : __( 'Out of stock', 'hyperdrop' ) );
		?>
		<tr class="hdp-row" data-name="<?php echo esc_attr( strtolower( $p->get_name() . ' ' . $p->get_sku() ) ); ?>">
			<th class="check-column"><?php if ( ! $via ) : ?><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $id ); ?>" /><?php endif; ?></th>
			<td class="hdp-thumb"><?php echo wp_kses_post( $p->get_image( array( 44, 44 ) ) ); ?></td>
			<td>
				<strong><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( $p->get_name() ); ?></a></strong>
				<?php if ( 'publish' !== $p->get_status() ) : ?><span class="hyperdrop-status"><?php echo esc_html( ucfirst( $p->get_status() ) ); ?></span><?php endif; ?>
				<?php if ( $p->get_sku() ) : ?><br><small><?php echo esc_html( 'SKU: ' . $p->get_sku() ); ?></small><?php endif; ?>
			</td>
			<td><?php echo wp_kses_post( $p->get_price_html() ? $p->get_price_html() : '–' ); ?></td>
			<td><small><?php echo esc_html( $stock ); ?></small></td>
			<td><small><?php echo esc_html( $cats ? implode( ', ', $cats ) : '–' ); ?></small></td>
			<td class="hdp-act">
				<?php if ( 'in' === $mode && $via ) : ?>
					<small title="<?php esc_attr_e( 'In a subcategory of this drop. Edit the product to change its categories.', 'hyperdrop' ); ?>"><?php /* translators: %s: subcategory */ printf( esc_html__( 'via %s', 'hyperdrop' ), esc_html( $via ) ); ?></small>
				<?php elseif ( 'in' === $mode ) : ?>
					<button type="submit" name="single" value="<?php echo esc_attr( $id ); ?>" class="button-link hdp-remove" title="<?php esc_attr_e( 'Remove from drop', 'hyperdrop' ); ?>">✕ <?php esc_html_e( 'Remove', 'hyperdrop' ); ?></button>
				<?php else : ?>
					<button type="submit" name="single" value="<?php echo esc_attr( $id ); ?>" class="button button-small"><?php esc_html_e( '+ Add', 'hyperdrop' ); ?></button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function render() {
		$term_id = absint( HyperDrop_Admin::nav( 'term' ) );
		$term    = $term_id ? get_term( $term_id, 'product_cat' ) : null;
		if ( ! $term || is_wp_error( $term ) ) {
			echo '<p>' . esc_html__( 'Collection not found.', 'hyperdrop' ) . '</p>';
			return;
		}
		$direct  = self::product_ids_in( $term_id );
		$in_ids  = self::product_ids_in( $term_id, true );
		$all_ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'posts_per_page' => 1000,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
				'hyperdrop_skip'       => true,
			)
		);
		$out_ids = array_values( array_diff( $all_ids, $in_ids ) );
		$view    = get_term_link( $term );
		?>
		<div class="hdp">
			<p><a href="<?php echo esc_url( HyperDrop_Admin::url( array( 'tab' => 'dashboard' ) ) ); ?>">← <?php esc_html_e( 'Dashboard', 'hyperdrop' ); ?></a></p>
			<h2 class="hdp-title">
				<?php
				/* translators: %s: collection name */
				printf( esc_html__( 'Products in %s', 'hyperdrop' ), esc_html( $term->name ) );
				?>
				<span class="hdp-count"><?php echo esc_html( count( $in_ids ) ); ?></span>
				<a class="button" href="<?php echo esc_url( is_wp_error( $view ) ? home_url( '/' ) : $view ); ?>" target="_blank"><?php esc_html_e( 'View on store', 'hyperdrop' ); ?></a>
				<a class="button" href="<?php echo esc_url( get_edit_term_link( $term_id, 'product_cat' ) ); ?>"><?php esc_html_e( 'Drop settings', 'hyperdrop' ); ?></a>
			</h2>
			<p class="description"><?php esc_html_e( 'Removing a product only takes it out of this collection (its other categories stay) — it becomes a normal product again.', 'hyperdrop' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hdp-card">
				<?php wp_nonce_field( 'hyperdrop_drop_products' ); ?>
				<input type="hidden" name="action" value="hyperdrop_drop_products" />
				<input type="hidden" name="term" value="<?php echo esc_attr( $term_id ); ?>" />
				<input type="hidden" name="op" value="remove" />
				<?php if ( ! $in_ids ) : ?>
					<p class="hdp-empty"><?php esc_html_e( 'No products in this drop yet — add some below.', 'hyperdrop' ); ?></p>
				<?php else : ?>
					<div class="hdp-tools">
						<input type="search" class="hdp-search" placeholder="<?php esc_attr_e( 'Filter…', 'hyperdrop' ); ?>" />
						<button type="submit" class="button" data-hyperdrop-confirm="<?php echo esc_attr__( 'Remove the ticked products from this drop?', 'hyperdrop' ); ?>"><?php esc_html_e( 'Remove selected', 'hyperdrop' ); ?></button>
					</div>
					<table class="widefat striped">
						<thead><tr><td class="check-column"><input type="checkbox" class="hdp-all" /></td><th></th><th><?php esc_html_e( 'Product', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Price', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Stock', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Also in', 'hyperdrop' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php
						foreach ( $in_ids as $pid ) {
							$p = wc_get_product( $pid );
							if ( ! $p ) {
								continue;
							}
							$via = '';
							if ( ! in_array( $pid, $direct, true ) ) {
								foreach ( wc_get_product_cat_ids( $pid ) as $cid ) {
									if ( term_is_ancestor_of( $term_id, $cid, 'product_cat' ) ) {
										$via = get_term( $cid, 'product_cat' )->name;
										break;
									}
								}
							}
							self::row( $p, $term_id, 'in', $via );
						}
						?>
						</tbody>
					</table>
				<?php endif; ?>
			</form>

			<h2 class="hdp-title"><?php esc_html_e( 'Add products', 'hyperdrop' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hdp-card">
				<?php wp_nonce_field( 'hyperdrop_drop_products' ); ?>
				<input type="hidden" name="action" value="hyperdrop_drop_products" />
				<input type="hidden" name="term" value="<?php echo esc_attr( $term_id ); ?>" />
				<input type="hidden" name="op" value="add" />
				<?php if ( ! $out_ids ) : ?>
					<p class="hdp-empty"><?php esc_html_e( 'Every product is already in this drop.', 'hyperdrop' ); ?></p>
				<?php else : ?>
					<div class="hdp-tools">
						<input type="search" class="hdp-search" placeholder="<?php esc_attr_e( 'Search products by name or SKU…', 'hyperdrop' ); ?>" />
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Add selected to drop', 'hyperdrop' ); ?></button>
					</div>
					<div class="hdp-scroll">
					<table class="widefat striped">
						<thead><tr><td class="check-column"><input type="checkbox" class="hdp-all" /></td><th></th><th><?php esc_html_e( 'Product', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Price', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Stock', 'hyperdrop' ); ?></th><th><?php esc_html_e( 'Categories', 'hyperdrop' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php
						foreach ( $out_ids as $pid ) {
							$p = wc_get_product( $pid );
							if ( $p ) {
								self::row( $p, $term_id, 'out' );
							}
						}
						?>
						</tbody>
					</table>
					</div>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
		check_admin_referer( 'hyperdrop_drop_products' );
		$term_id = isset( $_POST['term'] ) ? absint( $_POST['term'] ) : 0;
		$op      = isset( $_POST['op'] ) && 'add' === sanitize_key( wp_unslash( $_POST['op'] ) ) ? 'add' : 'remove';
		$ids     = ! empty( $_POST['single'] ) ? array( absint( $_POST['single'] ) ) : ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? map_deep( wp_unslash( $_POST['ids'] ), 'absint' ) : array() );
		$ids     = array_filter( $ids );
		$term = get_term( $term_id, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			wp_safe_redirect( HyperDrop_Admin::url( array( 'tab' => 'dashboard' ) ) );
			exit;
		}
		$n = 0;
		foreach ( array_filter( $ids ) as $pid ) {
			if ( 'product' !== get_post_type( $pid ) ) {
				continue;
			}
			if ( 'add' === $op ) {
				wp_set_object_terms( $pid, $term_id, 'product_cat', true );
			} else {
				wp_remove_object_terms( $pid, $term_id, 'product_cat' );
				// WooCommerce needs at least one category; fall back to the default one.
				if ( ! wc_get_product_cat_ids( $pid ) ) {
					$default = (int) get_option( 'default_product_cat', 0 );
					if ( $default ) {
						wp_set_object_terms( $pid, $default, 'product_cat' );
					}
				}
			}
			clean_post_cache( $pid );
			++$n;
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
		HyperDrop_Drop::flush_cache();
		$msg = 'add' === $op
			/* translators: %d: count */
			? sprintf( _n( 'Added %d product to the drop.', 'Added %d products to the drop.', $n, 'hyperdrop' ), $n )
			/* translators: %d: count */
			: sprintf( _n( 'Removed %d product from the drop.', 'Removed %d products from the drop.', $n, 'hyperdrop' ), $n );
		if ( ! $n ) {
			$msg = __( 'Nothing selected.', 'hyperdrop' );
		}
		HyperDrop_Admin::flash( $msg );
		wp_safe_redirect( self::url( $term_id ) );
		exit;
	}
}
