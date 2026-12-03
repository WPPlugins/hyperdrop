<?php
defined( 'ABSPATH' ) || exit;

/**
 * Step-by-step "New exclusive drop" setup.
 * One form, steps shown one at a time with JS; everything is saved at the end.
 */
class HyperDrop_Wizard {

	public static function init() {
		add_action( 'admin_post_hyperdrop_wizard', array( __CLASS__, 'handle' ) );
	}

	protected static function products() {
		return get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Render
	 * ------------------------------------------------------------------ */

	public static function render() {
		// The finish screen shows right after a drop was saved (its result is kept for this user).
		if ( get_transient( 'hyperdrop_wizard_done_' . get_current_user_id() ) ) {
			self::render_done();
			return;
		}
		$cats     = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		$cats     = is_wp_error( $cats ) ? array() : $cats;
		$products = self::products();
		$steps    = array(
			__( 'What to lock', 'hyperdrop' ),
			__( 'Products', 'hyperdrop' ),
			__( 'Access', 'hyperdrop' ),
			__( 'Limits', 'hyperdrop' ),
			__( 'Codes', 'hyperdrop' ),
			__( 'Review', 'hyperdrop' ),
		);
		$steps    = (array) apply_filters( 'hyperdrop_wizard_steps', $steps );
		?>
		<div class="hdw">
			<div class="hdw-head">
				<h1 class="hyperdrop-title"><img src="<?php echo esc_url( HYPERDROP_URL . 'assets/images/hyperdrop-logo.png' ); ?>" width="32" height="32" alt="" /> <?php esc_html_e( 'New exclusive drop', 'hyperdrop' ); ?></h1>
				<a href="<?php echo esc_url( HyperDrop_Admin::url( array( 'tab' => 'dashboard' ) ) ); ?>" class="hdw-exit"><?php esc_html_e( 'Exit', 'hyperdrop' ); ?></a>
			</div>

			<ol class="hdw-progress">
				<?php foreach ( $steps as $i => $label ) : ?>
					<li data-step="<?php echo esc_attr( $i ); ?>"><span><?php echo esc_html( $i + 1 ); ?></span><?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ol>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="hdw-form" novalidate>
				<?php wp_nonce_field( 'hyperdrop_wizard' ); ?>
				<input type="hidden" name="action" value="hyperdrop_wizard" />

				<!-- 1. What to lock -->
				<section class="hdw-step" data-step="0">
					<h2><?php esc_html_e( 'What do you want to make exclusive?', 'hyperdrop' ); ?></h2>
					<p class="hdw-sub"><?php esc_html_e( 'You can change everything later.', 'hyperdrop' ); ?></p>
					<div class="hdw-choices">
						<label class="hdw-choice">
							<input type="radio" name="kind" value="new_cat" checked />
							<span class="hdw-ico">✨</span>
							<strong><?php esc_html_e( 'A new exclusive collection', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Creates a category. Its page and products are hidden until people unlock it.', 'hyperdrop' ); ?></small>
						</label>
						<label class="hdw-choice">
							<input type="radio" name="kind" value="existing_cat" <?php disabled( ! $cats ); ?> />
							<span class="hdw-ico">📁</span>
							<strong><?php esc_html_e( 'An existing category', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Lock a category you already have, like "Exclusive".', 'hyperdrop' ); ?></small>
						</label>
						<label class="hdw-choice">
							<input type="radio" name="kind" value="product" <?php disabled( ! $products ); ?> />
							<span class="hdw-ico">🏷️</span>
							<strong><?php esc_html_e( 'A single product', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Product stays visible, but only people with a code can buy it.', 'hyperdrop' ); ?></small>
						</label>
					</div>

					<div class="hdw-field" data-show="new_cat">
						<label for="hdw_cat_name"><?php esc_html_e( 'Collection name', 'hyperdrop' ); ?></label>
						<input type="text" id="hdw_cat_name" name="cat_name" placeholder="<?php esc_attr_e( 'e.g. Exclusive', 'hyperdrop' ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Shown on the unlock page and in the menu.', 'hyperdrop' ); ?></p>
					</div>
					<div class="hdw-field" data-show="existing_cat">
						<label for="hdw_cat_id"><?php esc_html_e( 'Category', 'hyperdrop' ); ?></label>
						<select id="hdw_cat_id" name="cat_id">
							<?php foreach ( $cats as $c ) : ?>
								<option value="<?php echo esc_attr( $c->term_id ); ?>" <?php selected( 'exclusive', $c->slug ); ?> <?php $hyperdrop_img = self::image_data( $c->term_id ); ?> data-image="<?php echo esc_attr( $hyperdrop_img[0] ); ?>" data-image-url="<?php echo esc_url( $hyperdrop_img[1] ); ?>" data-settings="<?php echo esc_attr( wp_json_encode( self::current_settings( $c->term_id ) ) ); ?>"><?php echo esc_html( $c->name . ( HyperDrop_Drop::term_settings( $c->term_id )['enabled'] ? ' 🔒' : '' ) . ' (' . $c->count . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<?php if ( current_user_can( 'upload_files' ) ) : ?>
						<div class="hdw-field hdw-image" data-show="new_cat existing_cat">
							<label><?php esc_html_e( 'Category image', 'hyperdrop' ); ?> <span class="hdw-optional"><?php esc_html_e( '(optional)', 'hyperdrop' ); ?></span></label>
							<div class="hdw-image-row">
								<div class="hdw-image-preview" aria-hidden="true"><img alt="" hidden /><span class="dashicons dashicons-format-image"></span></div>
								<div>
									<div class="hdw-image-btns">
									<button type="button" class="button hdw-image-pick" data-choose="<?php esc_attr_e( 'Choose image', 'hyperdrop' ); ?>" data-change="<?php esc_attr_e( 'Change image', 'hyperdrop' ); ?>"><?php esc_html_e( 'Choose image', 'hyperdrop' ); ?></button>
									<button type="button" class="button-link hdw-image-remove" hidden><?php esc_html_e( 'Remove', 'hyperdrop' ); ?></button>
									</div>
									<p class="description"><?php esc_html_e( 'Upload a new picture or pick one from your Media Library. Shown on the category tile and page, depending on your theme.', 'hyperdrop' ); ?></p>
								</div>
							</div>
							<input type="hidden" name="cat_image" value="" />
							<input type="hidden" name="cat_image_set" value="" />
						</div>
					<?php endif; ?>
				</section>

				<!-- 2. Products -->
				<section class="hdw-step" data-step="1">
					<h2 data-show="new_cat existing_cat"><?php esc_html_e( 'Which products go in this collection?', 'hyperdrop' ); ?></h2>
					<h2 data-show="product"><?php esc_html_e( 'Which product is the exclusive drop?', 'hyperdrop' ); ?></h2>
					<p class="hdw-sub" data-show="new_cat existing_cat"><?php esc_html_e( 'Ticked products are added to the collection (they keep their other categories). Products already in the category stay in it.', 'hyperdrop' ); ?></p>
					<input type="search" class="hdw-search" placeholder="<?php esc_attr_e( 'Search products…', 'hyperdrop' ); ?>" />
					<div class="hdw-products">
						<?php foreach ( $products as $p ) : ?>
							<?php
							$wc  = wc_get_product( $p->ID );
							$img = $wc ? $wc->get_image( array( 40, 40 ) ) : '';
							$cat = $wc ? wp_strip_all_tags( wc_get_product_category_list( $p->ID, ', ' ) ) : '';
							?>
							<label class="hdw-product" data-name="<?php echo esc_attr( strtolower( $p->post_title ) ); ?>" data-cats="<?php echo esc_attr( implode( ',', wc_get_product_cat_ids( $p->ID ) ) ); ?>">
								<input type="checkbox" name="products[]" value="<?php echo esc_attr( $p->ID ); ?>" class="hdw-multi" />
								<input type="radio" name="product_id" value="<?php echo esc_attr( $p->ID ); ?>" class="hdw-single" />
								<?php echo wp_kses_post( $img ); ?>
								<span><strong><?php echo esc_html( $p->post_title ); ?></strong><small><?php echo esc_html( ( $wc ? wp_strip_all_tags( wc_price( $wc->get_price() ) ) : '' ) . ( $cat ? ' · ' . $cat : '' ) ); ?></small></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="hdw-count" data-show="new_cat existing_cat"></p>
				</section>

				<!-- 3. Access -->
				<section class="hdw-step" data-step="2">
					<h2><?php esc_html_e( 'How do people get access?', 'hyperdrop' ); ?></h2>
					<div class="hdw-choices">
						<label class="hdw-choice">
							<input type="radio" name="signup" value="auto" checked />
							<span class="hdw-ico">⚡</span>
							<strong><?php esc_html_e( 'Instant', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Shoppers enter their email and get a code right away.', 'hyperdrop' ); ?></small>
						</label>
						<?php do_action( 'hyperdrop_wizard_signup_choices' ); ?>
						<label class="hdw-choice">
							<input type="radio" name="signup" value="off" />
							<span class="hdw-ico">🔑</span>
							<strong><?php esc_html_e( 'Codes from me only', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'No sign-up form. You hand out codes (VIP list, Instagram, etc).', 'hyperdrop' ); ?></small>
						</label>
					</div>

					<h3 class="hdw-h3"><?php esc_html_e( 'When does it launch?', 'hyperdrop' ); ?></h3>
					<div class="hdw-choices hdw-choices-2 hdw-choices-compact">
						<label class="hdw-choice">
							<input type="radio" name="launch" value="now" id="hdw_launch_now" checked />
							<strong><span class="hdw-ico-s">🚀</span> <?php esc_html_e( 'Right away', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Opens as soon as you go live.', 'hyperdrop' ); ?></small>
						</label>
						<label class="hdw-choice">
							<input type="radio" name="launch" value="later" id="hdw_has_start" />
							<strong><span class="hdw-ico-s">⏰</span> <?php esc_html_e( 'At a set time', 'hyperdrop' ); ?></strong>
							<small><?php esc_html_e( 'Shows "Coming soon" with a countdown until then.', 'hyperdrop' ); ?></small>
						</label>
					</div>
					<div class="hdw-field hdw-when-box" data-for="hdw_has_start" hidden>
						<label for="hdw_sch_start"><?php esc_html_e( 'Launch time', 'hyperdrop' ); ?> <?php echo wp_kses_post( HyperDrop_Admin::site_time_hint() ); ?></label>
						<?php HyperDrop_Admin::timezone_notice(); ?>
						<input type="datetime-local" id="hdw_sch_start" name="sch_start" />
						<p class="description"><?php esc_html_e( 'People can sign up and enter codes early.', 'hyperdrop' ); ?></p>
						<label class="hdw-inline"><input type="checkbox" name="sch_notify" value="1" checked /> <?php esc_html_e( 'Email everyone with a code when it starts ("It\'s live!")', 'hyperdrop' ); ?></label>
					</div>

					<details class="hdw-advanced">
						<summary><?php esc_html_e( 'Advanced settings', 'hyperdrop' ); ?> <small><?php esc_html_e( 'Optional — the defaults work for most drops', 'hyperdrop' ); ?></small></summary>
						<div class="hdw-advanced-body">
							<div data-show="new_cat existing_cat">
								<h3 class="hdw-h3"><?php esc_html_e( 'Before unlocking, what can visitors see?', 'hyperdrop' ); ?></h3>
								<div class="hdw-choices hdw-choices-2 hdw-choices-compact">
									<label class="hdw-choice">
										<input type="radio" name="visibility" value="hidden" checked />
										<strong><span class="hdw-ico-s">🙈</span> <?php esc_html_e( 'Nothing — keep it secret', 'hyperdrop' ); ?></strong>
										<small><?php esc_html_e( 'Category page and products are hidden everywhere until unlocked. Some themes also hide the category tile.', 'hyperdrop' ); ?></small>
									</label>
									<label class="hdw-choice">
										<input type="radio" name="visibility" value="preview" />
										<strong><span class="hdw-ico-s">👀</span> <?php esc_html_e( 'A preview — show it off', 'hyperdrop' ); ?></strong>
										<small><?php esc_html_e( 'Category and products are visible (home page, shop, menus). Buying needs a code.', 'hyperdrop' ); ?></small>
									</label>
								</div>
								<div class="hdw-field" data-vis="preview" hidden>
									<label class="hdw-inline"><input type="checkbox" name="hide_price" value="yes" checked /> <?php esc_html_e( 'Hide prices until unlocked', 'hyperdrop' ); ?></label>
								</div>
							</div>
							<div class="hdw-field">
								<label for="hdw_message"><?php esc_html_e( 'Message on the locked page', 'hyperdrop' ); ?></label>
								<textarea id="hdw_message" name="message" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'This collection is exclusive. Enter your access code to view it.', 'hyperdrop' ); ?>"></textarea>
							</div>
							<div class="hdw-field">
								<label class="hdw-inline"><input type="checkbox" id="hdw_has_release" /> <?php esc_html_e( 'Open it to everyone at a set time', 'hyperdrop' ); ?></label>
								<div class="hdw-when" data-for="hdw_has_release" hidden>
									<input type="datetime-local" name="sch_release" />
									<p class="description"><?php esc_html_e( 'After this, no code is needed.', 'hyperdrop' ); ?></p>
								</div>
							</div>
							<div class="hdw-field">
								<label class="hdw-inline"><input type="checkbox" id="hdw_has_end" /> <?php esc_html_e( 'End the drop at a set time', 'hyperdrop' ); ?></label>
								<div class="hdw-when" data-for="hdw_has_end" hidden>
									<input type="datetime-local" name="sch_end" />
									<p class="description"><?php esc_html_e( 'After this nobody can buy, and the page says the drop has ended.', 'hyperdrop' ); ?></p>
								</div>
							</div>
						</div>
					</details>
				</section>

				<!-- 4. Limits -->
				<section class="hdw-step" data-step="3">
					<div class="hdw-step-head">
						<div>
							<h2><?php esc_html_e( 'Set limits', 'hyperdrop' ); ?> <span class="hdw-optional"><?php esc_html_e( '(optional)', 'hyperdrop' ); ?></span></h2>
							<p class="hdw-sub"><?php esc_html_e( 'Keep it fair and stop resellers. Turn on only what you need.', 'hyperdrop' ); ?></p>
						</div>
						<button type="button" class="button hdw-limits-preset"><?php esc_html_e( '✨ Use recommended', 'hyperdrop' ); ?></button>
					</div>
					<p class="hdw-preset-note" hidden><?php esc_html_e( 'Recommended for hype drops: 1 of each item per order, and 1 order per customer.', 'hyperdrop' ); ?></p>
					<div class="hdw-limits">
						<?php
						self::limit_row( 'max_qty', '🛍️', __( 'Each item, per order', 'hyperdrop' ), __( 'Stops one person buying a whole stack of the same item.', 'hyperdrop' ), 2 );
						self::limit_row( 'max_orders', '👤', __( 'Orders per customer', 'hyperdrop' ), __( 'How many times one person can buy from this drop. Matched by account and email.', 'hyperdrop' ), 1 );
						self::limit_row( 'max_signups', '🎟️', __( 'Sign-up spots', 'hyperdrop' ), __( 'Only the first people to sign up get a code. Shows "spots left".', 'hyperdrop' ), 100, array( 'data-signup-not' => 'off' ) );
						?>
					</div>
					<details class="hdw-advanced">
						<summary><?php esc_html_e( 'Advanced settings', 'hyperdrop' ); ?> <small><?php esc_html_e( 'Optional — the defaults work for most drops', 'hyperdrop' ); ?></small></summary>
						<div class="hdw-advanced-body hdw-limits">
							<?php
							self::limit_row( 'max_items', '📦', __( 'Exclusive items per order', 'hyperdrop' ), __( 'Total from the whole collection in one order.', 'hyperdrop' ), 3, array( 'data-show' => 'new_cat existing_cat' ) );
							self::limit_row( 'activations', '📱', __( 'Devices per emailed code', 'hyperdrop' ), __( 'Phone + laptop = 2. Stops people sharing their code.', 'hyperdrop' ), 2, array( 'data-show' => 'new_cat existing_cat' ), 2 );
							self::limit_row( 'code_uses', '🔁', __( 'Orders per emailed code', 'hyperdrop' ), __( 'How many orders one emailed code can be used on.', 'hyperdrop' ), 1, array( 'data-show' => 'product' ), 1 );
							?>
						</div>
					</details>
				</section>

				<!-- 5. Codes -->
				<section class="hdw-step" data-step="4">
					<h2><?php esc_html_e( 'Your drop code', 'hyperdrop' ); ?></h2>
					<p class="hdw-sub" data-signup-only="off"><?php esc_html_e( 'This is how people get in. Email it below, or post it on Instagram or in a newsletter.', 'hyperdrop' ); ?></p>
					<p class="hdw-sub" data-signup-not="off"><?php esc_html_e( 'One code for everyone: email it, post it, or add a discount to it. Shoppers who sign up still get their own code by email too.', 'hyperdrop' ); ?></p>

					<input type="hidden" name="shared_on" value="1" />
					<div class="hdw-codecard">
						<div class="hdw-codecard-main">
							<label for="hdw_shared_code"><?php esc_html_e( 'Code', 'hyperdrop' ); ?></label>
							<div class="hdw-code-input">
								<input type="text" id="hdw_shared_code" name="shared_code" value="<?php echo esc_attr( HyperDrop_Codes::random_code() ); ?>" maxlength="40" autocomplete="off" spellcheck="false" required />
								<button type="button" class="button hdw-gen-code" title="<?php esc_attr_e( 'Make a new random code', 'hyperdrop' ); ?>">🎲 <?php esc_html_e( 'Generate', 'hyperdrop' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'Use the random one or type your own, like VIPLAUNCH. Letters, numbers and dashes.', 'hyperdrop' ); ?></p>
						</div>
						<div class="hdw-codecard-uses">
							<label for="hdw_shared_uses"><?php esc_html_e( 'How many people can use it', 'hyperdrop' ); ?></label>
							<input type="number" id="hdw_shared_uses" min="0" name="shared_uses" value="100" />
							<p class="description"><?php esc_html_e( '0 = no limit', 'hyperdrop' ); ?></p>
						</div>
					</div>

					<h3 class="hdw-h3"><?php esc_html_e( 'Share it', 'hyperdrop' ); ?> <span class="hdw-optional"><?php esc_html_e( '(optional)', 'hyperdrop' ); ?></span></h3>
					<div class="hdw-opts">
						<div class="hdw-box hdw-opt">
							<label class="hdw-toggle">
								<input type="checkbox" name="vip_on" value="1" />
								<span class="hdw-opt-ico" aria-hidden="true">✉️</span>
								<span class="hdw-opt-text"><strong><?php esc_html_e( 'Email it to people', 'hyperdrop' ); ?></strong><small><?php esc_html_e( 'Your VIP list, past customers or friends. Each email has a one-tap unlock link.', 'hyperdrop' ); ?></small></span>
							</label>
							<div class="hdw-sub-fields" hidden>
								<label for="hdw_vip_emails" class="screen-reader-text"><?php esc_html_e( 'Email addresses', 'hyperdrop' ); ?></label>
								<textarea id="hdw_vip_emails" name="vip_emails" rows="4" class="large-text code" placeholder="vip1@example.com&#10;vip2@example.com"></textarea>
								<p class="description"><span class="hdw-vip-count"></span> <?php esc_html_e( 'One per line or comma separated.', 'hyperdrop' ); ?></p>
								<div class="hdw-radio-row">
									<label><input type="radio" name="vip_mode" value="shared" checked /> <?php esc_html_e( 'Send everyone this code', 'hyperdrop' ); ?></label>
									<label><input type="radio" name="vip_mode" value="personal" /> <?php esc_html_e( 'Send each person their own code', 'hyperdrop' ); ?> <span class="hdw-optional"><?php esc_html_e( '— safer, can\'t be passed around', 'hyperdrop' ); ?></span></label>
								</div>
							</div>
						</div>
					</div>

					<?php if ( has_action( 'hyperdrop_wizard_codes_fields' ) ) : ?>
						<h3 class="hdw-h3"><?php esc_html_e( 'Discount', 'hyperdrop' ); ?> <span class="hdw-optional"><?php esc_html_e( '(optional)', 'hyperdrop' ); ?></span></h3>
						<div class="hdw-opts hdw-extras">
							<?php do_action( 'hyperdrop_wizard_codes_fields' ); ?>
						</div>
					<?php endif; ?>
				</section>

				<!-- 6. Review -->
				<section class="hdw-step" data-step="5">
					<h2><?php esc_html_e( 'Review & launch', 'hyperdrop' ); ?></h2>
					<dl class="hdw-review"></dl>
					<label class="hdw-box hdw-testing" style="display:block">
						<input type="checkbox" name="testing" value="yes" checked />
						<strong><?php esc_html_e( '🧪 Launch in test mode', 'hyperdrop' ); ?></strong><br>
						<small><?php esc_html_e( 'Only admins can see and test the drop. Visitors see nothing until you click "Go live" on the dashboard. Use "View the store as a shopper" in the admin bar to try the full shopper experience.', 'hyperdrop' ); ?></small>
					</label>

				</section>

				<div class="hdw-nav">
					<button type="button" class="button button-large hdw-back"><?php esc_html_e( '← Back', 'hyperdrop' ); ?></button>
					<span class="hdw-error" role="alert"></span>
					<button type="button" class="button button-primary button-large hdw-next"><?php esc_html_e( 'Next →', 'hyperdrop' ); ?></button>
					<button type="submit" class="button button-primary button-hero hdw-launch"><?php esc_html_e( '🚀 Launch exclusive drop', 'hyperdrop' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * A category's current WooCommerce thumbnail, for the image picker.
	 *
	 * @param int $term_id Category ID.
	 * @return array{0:int|string,1:string} Attachment ID (or '') and thumbnail URL (or '').
	 */
	protected static function image_data( $term_id ) {
		$id  = (int) get_term_meta( $term_id, 'thumbnail_id', true );
		$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return $url ? array( $id, (string) $url ) : array( '', '' );
	}


	/**
	 * Save the category image picked in step 1. Only acts when the picker was used,
	 * so a category's existing image is never cleared by accident.
	 *
	 * @param int  $term_id Category ID.
	 * @param bool $changed Whether the picker was used (form value, read in handle()).
	 * @param int  $image   Attachment ID, 0 to remove.
	 * @return string Summary line, or ''.
	 */
	protected static function save_image( $term_id, $changed, $image ) {
		if ( ! $changed || ! current_user_can( 'upload_files' ) ) {
			return '';
		}
		$id = absint( $image );
		if ( $id && wp_attachment_is_image( $id ) ) {
			update_term_meta( $term_id, 'thumbnail_id', $id );
			return __( 'Category image updated', 'hyperdrop' );
		}
		if ( ! $id ) {
			delete_term_meta( $term_id, 'thumbnail_id' );
			return __( 'Category image removed', 'hyperdrop' );
		}
		return '';
	}


	/**
	 * One limit in step 4: an on/off switch, and a number box shown while it is on.
	 * Off sends an empty value, which means no limit.
	 *
	 * @param string $key     Limit key (limits[$key]).
	 * @param string $icon    Emoji shown on the left.
	 * @param string $title   Label.
	 * @param string $desc    One-line explanation.
	 * @param int    $suggest Number filled in when the switch is turned on.
	 * @param array  $attrs   Extra attributes for the row, name => value (data-show etc.).
	 * @param int    $value   Starting value; 0 = off.
	 */
	protected static function limit_row( $key, $icon, $title, $desc, $suggest, $attrs = array(), $value = 0 ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		$id = 'hdw_lim_' . $key;
		?>
		<div class="hdw-limit<?php echo $value ? ' is-on' : ''; ?>" <?php foreach ( $attrs as $hyperdrop_attr => $hyperdrop_val ) { echo ' ' . esc_attr( $hyperdrop_attr ) . '="' . esc_attr( $hyperdrop_val ) . '"'; } ?>>
			<span class="hdw-limit-ico" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
			<label class="hdw-limit-text" for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $title ); ?></strong><small><?php echo esc_html( $desc ); ?></small></label>
			<div class="hdw-limit-ctrl">
				<span class="hdw-stepper" <?php echo $value ? '' : 'hidden'; ?>>
					<button type="button" class="hdw-step-btn" data-d="-1" aria-label="<?php esc_attr_e( 'Less', 'hyperdrop' ); ?>">−</button>
					<input type="number" min="1" step="1" name="limits[<?php echo esc_attr( $key ); ?>]" value="<?php echo $value ? esc_attr( $value ) : ''; ?>" aria-label="<?php echo esc_attr( $title ); ?>" />
					<button type="button" class="hdw-step-btn" data-d="1" aria-label="<?php esc_attr_e( 'More', 'hyperdrop' ); ?>">+</button>
				</span>
				<span class="hdw-nolimit" <?php echo $value ? 'hidden' : ''; ?>><?php esc_html_e( 'No limit', 'hyperdrop' ); ?></span>
				<label class="hdw-switch"><input type="checkbox" id="<?php echo esc_attr( $id ); ?>" class="hdw-limit-on" data-suggest="<?php echo esc_attr( $suggest ); ?>" <?php checked( (bool) $value ); ?> /><span class="hdw-switch-ui" aria-hidden="true"></span></label>
			</div>
		</div>
		<?php
	}

	protected static function styles() {
		?>
		<?php
	}

	/**
	 * A protected category's current settings, so re-running the wizard on it
	 * starts from what is saved instead of wiping it.
	 */
	protected static function current_settings( $term_id ) {
		$s = HyperDrop_Drop::term_settings( $term_id );
		if ( ! $s['enabled'] ) {
			return null;
		}
		$scope = 't:' . $term_id;
		$sch   = HyperDrop_Schedule::get( $scope );
		$out   = array(
			'visibility' => $s['visibility'],
			'hide_price' => $s['hide_price'],
			'signup'     => $s['signup'],
			'message'    => $s['message'],
			'start'      => HyperDrop_Schedule::input_value( $sch['start'] ),
			'release'    => HyperDrop_Schedule::input_value( $sch['release'] ),
			'end'        => HyperDrop_Schedule::input_value( $sch['end'] ),
			'notify'     => $sch['notify'],
			'limits'     => HyperDrop_Limits::get( $scope ),
			'testing'    => HyperDrop_Drop::is_testing_scope( $scope ),
		);
		return (array) apply_filters( 'hyperdrop_wizard_settings', $out, $scope );
	}

	/**
	 * Translated strings for assets/wizard.js.
	 */
	public static function script_data() {
		$i18n = array(
			'pickProducts' => __( 'Pick at least one product.', 'hyperdrop' ),
			'pickProduct'  => __( 'Pick the product for this drop.', 'hyperdrop' ),
			'catName'      => __( 'Give your collection a name.', 'hyperdrop' ),
			'codeBad'      => __( 'The code needs at least 4 letters or numbers.', 'hyperdrop' ),
			/* translators: 1: how many people can use the code, 2: number of emails */
			'usesLow'      => __( 'The code can be used by %1$d people, but you are emailing %2$d. Raise the number, or set it to 0 for no limit.', 'hyperdrop' ),
			'alphabet'     => HyperDrop_Codes::ALPHABET,
			/* translators: %d: number of email addresses */
			'vipCount'     => __( '%d emails.', 'hyperdrop' ),
			'vipOne'       => __( '1 email.', 'hyperdrop' ),
			'limitNum'     => __( 'Enter a number for each limit that is on, or turn it off.', 'hyperdrop' ),
			'noMedia'      => __( 'The Media Library could not load. Reload the page and try again.', 'hyperdrop' ),
			'mediaTitle'   => __( 'Choose a category image', 'hyperdrop' ),
			'mediaButton'  => __( 'Use this image', 'hyperdrop' ),
			/* translators: %s/%d: value filled in by the wizard (name, number or date). */
			'selected'     => __( '%d selected', 'hyperdrop' ),
			'code'         => __( 'Enter the shared code.', 'hyperdrop' ),
			'emails'       => __( 'Add at least one email, or untick the VIP list.', 'hyperdrop' ),
			'pickDate'     => __( 'Pick a date and time, or untick that option.', 'hyperdrop' ),
			'order1'       => __( 'Opening to everyone must be after the start.', 'hyperdrop' ),
			'order2'       => __( 'The end must be after the start.', 'hyperdrop' ),
			'order3'       => __( 'The end must be after opening to everyone.', 'hyperdrop' ),
			'review'       => array(
				'what'     => __( 'Exclusive', 'hyperdrop' ),
				'products' => __( 'Products', 'hyperdrop' ),
				'image'    => __( 'Category image', 'hyperdrop' ),
				/* translators: %d: number of people */
				'mailShared' => __( 'emailed to %d people', 'hyperdrop' ),
				/* translators: %d: number of people */
				'mailOwn'    => __( 'personal codes emailed to %d people', 'hyperdrop' ),
				'auto'       => __( 'sign-ups get their own code by email', 'hyperdrop' ),
				'imgNew'   => __( 'New image', 'hyperdrop' ),
				'imgNone'  => __( 'Removed', 'hyperdrop' ),
				'access'   => __( 'Access', 'hyperdrop' ),
				'visible'  => __( 'Before unlocking', 'hyperdrop' ),
				'vHidden'  => __( 'Hidden — secret until unlocked', 'hyperdrop' ),
				'vPreview' => __( 'Preview — visible, buying needs a code', 'hyperdrop' ),
				'vNoPrice' => __( ', prices hidden', 'hyperdrop' ),
				'release'  => __( 'Opens to everyone', 'hyperdrop' ),
				'start'    => __( 'Drop starts', 'hyperdrop' ),
				'end'      => __( 'Drop ends', 'hyperdrop' ),
				'now'      => __( 'Right away', 'hyperdrop' ),
				'notify'   => __( '"It\'s live!" email', 'hyperdrop' ),
				'limits'   => __( 'Limits', 'hyperdrop' ),
				'codes'    => __( 'Codes', 'hyperdrop' ),
				'none'     => __( 'None', 'hyperdrop' ),
				'never'    => __( 'Not scheduled (stays exclusive)', 'hyperdrop' ),
				'newCol'   => __( 'New collection: ', 'hyperdrop' ),
				'cat'      => __( 'Category: ', 'hyperdrop' ),
				'prod'     => __( 'Product: ', 'hyperdrop' ),
				/* translators: 1: first value, 2: second value (filled in by the wizard). */
				'shared'   => __( 'Shared code %1$s (%2$s people)', 'hyperdrop' ),
				'signup'   => HyperDrop_Drop::signup_modes(),
				'lim'      => array(
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'max_qty'     => __( '%s of each item per order', 'hyperdrop' ),
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'max_items'   => __( '%s exclusive items per order', 'hyperdrop' ),
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'max_orders'  => __( '%s orders per customer', 'hyperdrop' ),
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'max_signups' => __( '%s sign-up spots', 'hyperdrop' ),
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'activations' => __( '%s devices per code', 'hyperdrop' ),
					/* translators: %s/%d: value filled in by the wizard (name, number or date). */
					'code_uses'   => __( '%s orders per code', 'hyperdrop' ),
				),
				// Wording when the number is 1.
				'lim1'     => array(
					'max_items'   => __( '1 exclusive item per order', 'hyperdrop' ),
					'max_orders'  => __( '1 order per customer', 'hyperdrop' ),
					'max_signups' => __( '1 sign-up spot', 'hyperdrop' ),
					'activations' => __( '1 device per code', 'hyperdrop' ),
					'code_uses'   => __( '1 order per code', 'hyperdrop' ),
				),
			),
		);
		return (array) apply_filters( 'hyperdrop_wizard_script_data', $i18n );
	}

	/* ------------------------------------------------------------------
	 * Save
	 * ------------------------------------------------------------------ */

	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hyperdrop' ) );
		}
		check_admin_referer( 'hyperdrop_wizard' );
		$back = HyperDrop_Admin::url( array( 'tab' => 'wizard' ) );

		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$signup  = isset( $_POST['signup'] ) ? sanitize_key( wp_unslash( $_POST['signup'] ) ) : 'auto';
		$signup  = array_key_exists( $signup, HyperDrop_Drop::signup_modes() ) ? $signup : 'auto';
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$sch = HyperDrop_Schedule::from_input(
			isset( $_POST['sch_start'] ) ? sanitize_text_field( wp_unslash( $_POST['sch_start'] ) ) : '',
			isset( $_POST['sch_release'] ) ? sanitize_text_field( wp_unslash( $_POST['sch_release'] ) ) : '',
			isset( $_POST['sch_end'] ) ? sanitize_text_field( wp_unslash( $_POST['sch_end'] ) ) : '',
			! empty( $_POST['sch_notify'] )
		);
		if ( ! is_array( $sch ) ) {
			HyperDrop_Admin::flash( $sch, 'error' );
			wp_safe_redirect( $back );
			exit;
		}
		// Whole numbers only, for the limit names HyperDrop knows.
		$limits = isset( $_POST['limits'] ) && is_array( $_POST['limits'] ) ? map_deep( wp_unslash( $_POST['limits'] ), 'absint' ) : array();
		$limits = array_intersect_key( $limits, array_merge( HyperDrop_Limits::defaults( 't' ), HyperDrop_Limits::defaults( 'p' ) ) );

		$summary = array();

		if ( 'product' === $kind ) {
			$pid     = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$product = $pid ? wc_get_product( $pid ) : null;
			if ( ! $product ) {
				HyperDrop_Admin::flash( __( 'Please pick a product.', 'hyperdrop' ), 'error' );
				wp_safe_redirect( $back );
				exit;
			}
			$product->update_meta_data( '_hyperdrop_enabled', 'yes' );
			$product->update_meta_data( '_hyperdrop_testing', empty( $_POST['testing'] ) ? 'no' : 'yes' );
			$product->update_meta_data( '_hyperdrop_signup', $signup );
			$product->update_meta_data( '_hyperdrop_message', $message );
			$product->save();
			$scope = 'p:' . $pid;
			$name  = $product->get_name();
			$view  = get_permalink( $pid );
			$edit  = get_edit_post_link( $pid, 'raw' );
		} else {
			if ( 'new_cat' === $kind ) {
				$cat_name = isset( $_POST['cat_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cat_name'] ) ) : '';
				if ( '' === $cat_name ) {
					HyperDrop_Admin::flash( __( 'Please name the collection.', 'hyperdrop' ), 'error' );
					wp_safe_redirect( $back );
					exit;
				}
				$existing = get_term_by( 'name', $cat_name, 'product_cat' );
				if ( $existing ) {
					$term_id = (int) $existing->term_id;
				} else {
					$res = wp_insert_term( $cat_name, 'product_cat' );
					if ( is_wp_error( $res ) ) {
						HyperDrop_Admin::flash( $res->get_error_message(), 'error' );
						wp_safe_redirect( $back );
						exit;
					}
					$term_id = (int) $res['term_id'];
				}
			} else {
				$term_id = isset( $_POST['cat_id'] ) ? absint( $_POST['cat_id'] ) : 0;
			}
			$term = get_term( $term_id, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				HyperDrop_Admin::flash( __( 'Category not found.', 'hyperdrop' ), 'error' );
				wp_safe_redirect( $back );
				exit;
			}
			update_term_meta( $term_id, '_hyperdrop_protected', 'yes' );
			update_term_meta( $term_id, '_hyperdrop_testing', empty( $_POST['testing'] ) ? 'no' : 'yes' );
			update_term_meta( $term_id, '_hyperdrop_visibility', isset( $_POST['visibility'] ) && 'preview' === sanitize_key( wp_unslash( $_POST['visibility'] ) ) ? 'preview' : 'hidden' );
			update_term_meta( $term_id, '_hyperdrop_hide_price', ! empty( $_POST['hide_price'] ) && isset( $_POST['visibility'] ) && 'preview' === sanitize_key( wp_unslash( $_POST['visibility'] ) ) ? 'yes' : 'no' );
			update_term_meta( $term_id, '_hyperdrop_signup', $signup );
			update_term_meta( $term_id, '_hyperdrop_message', $message );
			$img_note = self::save_image( $term_id, ! empty( $_POST['cat_image_set'] ), isset( $_POST['cat_image'] ) ? absint( $_POST['cat_image'] ) : 0 );

			$pids  = isset( $_POST['products'] ) && is_array( $_POST['products'] ) ? array_filter( map_deep( wp_unslash( $_POST['products'] ), 'absint' ) ) : array();
			$added = 0;
			foreach ( array_filter( $pids ) as $pid ) {
				if ( 'product' === get_post_type( $pid ) ) {
					wp_set_object_terms( $pid, $term_id, 'product_cat', true );
					++$added;
				}
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients();
			}
			HyperDrop_Drop::flush_cache();
			$scope     = 't:' . $term_id;
			$name      = $term->name;
			$view      = get_term_link( $term );
			$edit      = get_edit_term_link( $term_id, 'product_cat' );
			/* translators: %d: number of products */
			$summary[] = sprintf( _n( '%d product in the collection', '%d products in the collection', $added, 'hyperdrop' ), $added );
			if ( $img_note ) {
				$summary[] = $img_note;
			}
		}

		HyperDrop_Schedule::set( $scope, $sch[0], $sch[1], $sch[2], $sch[3] );
		if ( $sch[0] && $sch[0] > time() ) {
			/* translators: %s: date */
			$summary[] = sprintf( __( 'Drop starts %s', 'hyperdrop' ), HyperDrop_Schedule::fmt( $sch[0] ) ) . ( $sch[3] ? ' — ' . __( '"It\'s live!" email scheduled', 'hyperdrop' ) : '' );
		}
		if ( $sch[2] ) {
			/* translators: %s: date */
			$summary[] = sprintf( __( 'Drop ends %s', 'hyperdrop' ), HyperDrop_Schedule::fmt( $sch[2] ) );
		}
		HyperDrop_Limits::set( $scope, $limits );
		/**
		 * Add-ons save their wizard fields here, before any codes are created.
		 * Messages they return are added to the summary.
		 */
		$summary               = (array) apply_filters( 'hyperdrop_wizard_saved', $summary, $scope );
		list( $s_type, $s_id ) = HyperDrop_Limits::split( $scope );
		$base                  = array(
			'product_id' => 'p' === $s_type ? $s_id : 0,
			'term_id'    => 't' === $s_type ? $s_id : 0,
			'source'     => 'manual',
		);

		// Every drop gets one shared code. If the code typed is taken, make a random one instead.
		$shared     = '';
		$shared_row = null;
		$want       = isset( $_POST['shared_code'] ) ? HyperDrop_Codes::normalize( sanitize_text_field( wp_unslash( $_POST['shared_code'] ) ) ) : '';
		$uses       = isset( $_POST['shared_uses'] ) ? absint( $_POST['shared_uses'] ) : 0;
		$r          = HyperDrop_Codes::create( array_merge( $base, array( 'code' => strlen( $want ) >= 4 ? $want : '', 'max_uses' => $uses ) ) );
		if ( is_wp_error( $r ) && 'hyperdrop_exists' === $r->get_error_code() ) {
			$r = HyperDrop_Codes::create( array_merge( $base, array( 'max_uses' => $uses ) ) );
			if ( ! is_wp_error( $r ) ) {
				/* translators: 1: code that was taken, 2: new code */
				$summary[] = '!' . sprintf( __( '%1$s was already taken, so your drop code is %2$s', 'hyperdrop' ), $want, $r->code );
			}
		}
		if ( is_wp_error( $r ) ) {
			/* translators: %s: error */
			$summary[] = '!' . sprintf( __( 'Shared code not created: %s', 'hyperdrop' ), $r->get_error_message() );
		} else {
			$shared_row = $r;
			$shared     = $r->code;
			/* translators: %s: code */
			$summary[] = sprintf( __( 'Shared code %s created', 'hyperdrop' ), $r->code );
		}

		if ( ! empty( $_POST['vip_on'] ) && ! empty( $_POST['vip_emails'] ) ) {
			$raw      = sanitize_textarea_field( wp_unslash( $_POST['vip_emails'] ) );
			$emails   = array_values( array_filter( array_unique( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $raw ) ) ), 'is_email' ) );
			$personal = ! ( isset( $_POST['vip_mode'] ) && 'shared' === sanitize_key( wp_unslash( $_POST['vip_mode'] ) ) && $shared_row );
			$sent     = 0;
			$per_uses = 't' === $s_type ? HyperDrop_Limits::get( $scope )['activations'] : HyperDrop_Limits::get( $scope )['code_uses'];
			foreach ( $emails as $email ) {
				if ( $personal ) {
					$row = HyperDrop_Codes::create( array_merge( $base, array( 'email' => $email, 'max_uses' => $per_uses ) ) );
				} else {
					// Same shared code, addressed to this person.
					$row        = clone $shared_row;
					$row->email = $email;
				}
				if ( ! is_wp_error( $row ) && HyperDrop_Mailer::send_code( $row ) ) {
					++$sent;
				}
			}
			$summary[] = $personal
				/* translators: 1: sent, 2: total */
				? sprintf( __( 'Emailed personal codes to %1$d of %2$d people', 'hyperdrop' ), $sent, count( $emails ) )
				/* translators: 1: code, 2: sent, 3: total */
				: sprintf( __( 'Emailed %1$s to %2$d of %3$d people', 'hyperdrop' ), $shared, $sent, count( $emails ) );
			if ( ! $personal && $uses && count( $emails ) > $uses ) {
				/* translators: 1: number of people who can use the code, 2: number emailed */
				$summary[] = '!' . sprintf( __( 'Heads up: the code works for %1$d people but you emailed %2$d.', 'hyperdrop' ), $uses, count( $emails ) );
			}
		}

		if ( ! empty( $_POST['testing'] ) ) {
			$summary[] = __( '🧪 In test mode — only admins can see it. Click "Go live" on the dashboard when ready.', 'hyperdrop' );
		}
		set_transient(
			'hyperdrop_wizard_done_' . get_current_user_id(),
			array(
				'name'    => $name,
				'scope'   => $scope,
				'view'    => is_wp_error( $view ) ? home_url( '/' ) : $view,
				'edit'    => $edit,
				'slug'    => 't' === $s_type ? get_term( $s_id, 'product_cat' )->slug : '',
				'shared'  => $shared,
				'summary' => $summary,
			),
			HOUR_IN_SECONDS
		);
		wp_safe_redirect( HyperDrop_Admin::url( array( 'tab' => 'wizard' ) ) );
		exit;
	}

	protected static function render_done() {
		$d = get_transient( 'hyperdrop_wizard_done_' . get_current_user_id() );
		// Show the finish screen once; opening the wizard again starts a new drop.
		delete_transient( 'hyperdrop_wizard_done_' . get_current_user_id() );
		if ( ! $d ) {
			echo '<div class="hdw"><p><a href="' . esc_url( HyperDrop_Admin::url( array( 'tab' => 'wizard' ) ) ) . '">' . esc_html__( 'Start a new exclusive drop', 'hyperdrop' ) . '</a></p></div>';
			return;
		}
		$shortcode = $d['slug'] ? '[hyperdrop category="' . $d['slug'] . '"]' : '';
		?>
		<div class="hdw">
			<div id="hdw-form" class="hdw-done">
				<div class="hdw-big">🎉</div>
				<h2>
					<?php
					/* translators: %s: name */
					printf( esc_html__( '%s is now exclusive!', 'hyperdrop' ), esc_html( $d['name'] ) );
					?>
				</h2>
				<?php if ( $d['summary'] ) : ?>
					<ul>
						<?php foreach ( $d['summary'] as $line ) : ?>
							<li><?php echo '!' === substr( $line, 0, 1 ) ? '⚠️ ' . esc_html( substr( $line, 1 ) ) : '✔ ' . esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( ! empty( $d['shared'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Your drop code', 'hyperdrop' ); ?></strong><br><?php esc_html_e( 'Post it, or send it to the people you want to let in:', 'hyperdrop' ); ?></p>
					<div class="hdw-copy">
						<code id="hdw-code" class="hdw-big-code"><?php echo esc_html( $d['shared'] ); ?></code>
						<button type="button" class="button" data-hyperdrop-copy="#hdw-code" data-hyperdrop-copied="<?php echo esc_attr__( 'Copied!', 'hyperdrop' ); ?>"><?php esc_html_e( 'Copy', 'hyperdrop' ); ?></button>
					</div>
				<?php endif; ?>

				<?php if ( $shortcode ) : ?>
					<p><strong><?php esc_html_e( 'Want the unlock box on your home page?', 'hyperdrop' ); ?></strong><br><?php esc_html_e( 'Paste this into a Shortcode block on the home page:', 'hyperdrop' ); ?></p>
					<div class="hdw-copy">
						<code id="hdw-sc"><?php echo esc_html( $shortcode ); ?></code>
						<button type="button" class="button" data-hyperdrop-copy="#hdw-sc" data-hyperdrop-copied="<?php echo esc_attr__( 'Copied!', 'hyperdrop' ); ?>"><?php esc_html_e( 'Copy', 'hyperdrop' ); ?></button>
					</div>
				<?php endif; ?>

				<p class="description"><?php esc_html_e( 'Tip: you are logged in as an admin, so you see everything. Open the store in a private window to see what shoppers see.', 'hyperdrop' ); ?></p>

				<div class="hdw-actions">
					<a class="button button-primary button-large" href="<?php echo esc_url( $d['view'] ); ?>" target="_blank"><?php esc_html_e( 'View it on the store', 'hyperdrop' ); ?></a>
					<a class="button button-large" href="<?php echo esc_url( HyperDrop_Admin::url( array( 'scope' => $d['scope'] ) ) ); ?>"><?php esc_html_e( 'See codes', 'hyperdrop' ); ?></a>
					<a class="button button-large" href="<?php echo esc_url( HyperDrop_Admin::url( array( 'tab' => 'dashboard' ) ) ); ?>"><?php esc_html_e( 'Go to dashboard', 'hyperdrop' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}
}
