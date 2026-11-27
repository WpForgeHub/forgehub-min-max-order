<?php
/**
 * Pro features for ForgeHub Minimum/Maximum Order Rules:
 * - Product-level min/max quantity & amount rules
 * - Category-level min/max quantity & amount rules
 * - User role-based order amount & total quantity overrides
 * - Dynamic missing-amount cart & checkout progress banner
 *
 * @package ForgeHub_Min_Max_Order
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_MMO_Pro
 */
class WPFH_MMO_Pro {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_MMO_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_MMO_Pro
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'wpfh_mmo_effective_global_limits', array( $this, 'apply_role_overrides' ), 10, 2 );
		add_filter( 'wpfh_mmo_cart_violations', array( $this, 'evaluate_pro_rules' ), 10, 3 );
		add_action( 'wpfh_mmo_render_pro_settings', array( $this, 'render_pro_settings' ), 10, 2 );
		add_action( 'woocommerce_before_cart', array( $this, 'render_progress_banner' ), 15 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'render_progress_banner' ), 15 );
	}

	/**
	 * Return the active user's role keys (or ['guest'] when logged out).
	 *
	 * @return array
	 */
	private function get_current_user_roles() {
		if ( ! is_user_logged_in() ) {
			return array( 'guest' );
		}
		$user = wp_get_current_user();
		return ( $user && ! empty( $user->roles ) ) ? (array) $user->roles : array( 'customer' );
	}

	/**
	 * Find the first matching role override rule for the current user.
	 *
	 * @param array $settings Plugin settings.
	 * @return array|null
	 */
	private function get_matching_role_rule( $settings ) {
		$role_rules = isset( $settings['role_rules'] ) && is_array( $settings['role_rules'] ) ? $settings['role_rules'] : array();
		if ( empty( $role_rules ) ) {
			return null;
		}

		$user_roles = $this->get_current_user_roles();
		foreach ( $role_rules as $rule ) {
			if ( ! empty( $rule['role'] ) && in_array( $rule['role'], $user_roles, true ) ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Apply user-role override limits on top of global defaults.
	 *
	 * @param array $limits   Default global limits.
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	public function apply_role_overrides( $limits, $settings ) {
		$rule = $this->get_matching_role_rule( $settings );
		if ( ! $rule ) {
			return $limits;
		}

		if ( isset( $rule['min_amount'] ) && (float) $rule['min_amount'] > 0 ) {
			$limits['min_amount'] = (float) $rule['min_amount'];
		}
		if ( isset( $rule['max_amount'] ) && (float) $rule['max_amount'] > 0 ) {
			$limits['max_amount'] = (float) $rule['max_amount'];
		}
		if ( isset( $rule['min_qty'] ) && (int) $rule['min_qty'] > 0 ) {
			$limits['min_qty'] = (int) $rule['min_qty'];
		}
		if ( isset( $rule['max_qty'] ) && (int) $rule['max_qty'] > 0 ) {
			$limits['max_qty'] = (int) $rule['max_qty'];
		}

		return $limits;
	}

	/**
	 * Evaluate Pro role quantity, product-level, and category-level rules.
	 *
	 * @param array          $violations Existing violation messages.
	 * @param array          $settings   Plugin settings.
	 * @param WPFH_MMO_Rules $rules      Rules instance.
	 * @return array
	 */
	public function evaluate_pro_rules( $violations, $settings, $rules ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $violations;
		}

		$cart       = WC()->cart;
		$limits     = $rules->get_effective_global_limits( $settings );
		$total_qty  = (int) $cart->get_cart_contents_count();
		$cart_items = $cart->get_cart();

		// 1. Role-based total cart item quantity rules.
		if ( ! empty( $limits['min_qty'] ) && $total_qty < (int) $limits['min_qty'] ) {
			$missing_qty = (int) $limits['min_qty'] - $total_qty;
			$violations[] = sprintf(
				/* translators: 1: minimum required item count, 2: current item count, 3: remaining items needed. */
				__( 'Your account requires at least %1$d items per order (currently %2$d; please add %3$d more).', 'forgehub-min-max-order' ),
				(int) $limits['min_qty'],
				$total_qty,
				$missing_qty
			);
		}
		if ( ! empty( $limits['max_qty'] ) && $total_qty > (int) $limits['max_qty'] ) {
			$violations[] = sprintf(
				/* translators: 1: maximum allowed item count, 2: current item count. */
				__( 'Your account allows at most %1$d items per order (currently %2$d).', 'forgehub-min-max-order' ),
				(int) $limits['max_qty'],
				$total_qty
			);
		}

		// Pre-aggregate cart totals by product_id and category term_id.
		$product_totals  = array();
		$category_totals = array();

		foreach ( $cart_items as $item ) {
			$pid   = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$qty   = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 0;
			$spend = isset( $item['line_subtotal'] ) ? (float) $item['line_subtotal'] : 0.0;

			if ( $pid <= 0 || $qty <= 0 ) {
				continue;
			}

			if ( ! isset( $product_totals[ $pid ] ) ) {
				$product_totals[ $pid ] = array(
					'qty'    => 0,
					'amount' => 0.0,
				);
			}
			$product_totals[ $pid ]['qty']    += $qty;
			$product_totals[ $pid ]['amount'] += $spend;

			$cat_ids = wc_get_product_term_ids( $pid, 'product_cat' );
			if ( is_array( $cat_ids ) ) {
				foreach ( $cat_ids as $cat_id ) {
					$cat_id = absint( $cat_id );
					if ( ! isset( $category_totals[ $cat_id ] ) ) {
						$category_totals[ $cat_id ] = array(
							'qty'    => 0,
							'amount' => 0.0,
						);
					}
					$category_totals[ $cat_id ]['qty']    += $qty;
					$category_totals[ $cat_id ]['amount'] += $spend;
				}
			}
		}

		// 2. Product-level min/max rules.
		$product_rules = isset( $settings['product_rules'] ) && is_array( $settings['product_rules'] ) ? $settings['product_rules'] : array();
		foreach ( $product_rules as $rule ) {
			$pid = isset( $rule['product_id'] ) ? absint( $rule['product_id'] ) : 0;
			if ( $pid <= 0 || ! isset( $product_totals[ $pid ] ) ) {
				continue;
			}

			$product = wc_get_product( $pid );
			$title   = $product ? $product->get_name() : '#' . $pid;
			$qty     = $product_totals[ $pid ]['qty'];
			$amount  = round( $product_totals[ $pid ]['amount'], 2 );

			if ( ! empty( $rule['min_qty'] ) && $qty < (int) $rule['min_qty'] ) {
				$violations[] = sprintf(
					/* translators: 1: product name, 2: minimum quantity, 3: current quantity. */
					__( '"%1$s" requires a minimum quantity of %2$d (currently %3$d in your cart).', 'forgehub-min-max-order' ),
					$title,
					(int) $rule['min_qty'],
					$qty
				);
			}
			if ( ! empty( $rule['max_qty'] ) && $qty > (int) $rule['max_qty'] ) {
				$violations[] = sprintf(
					/* translators: 1: product name, 2: maximum quantity, 3: current quantity. */
					__( '"%1$s" is limited to a maximum quantity of %2$d per order (currently %3$d in your cart).', 'forgehub-min-max-order' ),
					$title,
					(int) $rule['max_qty'],
					$qty
				);
			}
			if ( ! empty( $rule['min_amount'] ) && $amount < (float) $rule['min_amount'] ) {
				$violations[] = sprintf(
					/* translators: 1: product name, 2: minimum spend amount, 3: remaining amount needed. */
					__( '"%1$s" requires a minimum spend of %2$s (add %3$s more).', 'forgehub-min-max-order' ),
					$title,
					$rules->format_price_plain( $rule['min_amount'] ),
					$rules->format_price_plain( max( 0.0, (float) $rule['min_amount'] - $amount ) )
				);
			}
			if ( ! empty( $rule['max_amount'] ) && $amount > (float) $rule['max_amount'] ) {
				$violations[] = sprintf(
					/* translators: 1: product name, 2: maximum spend amount. */
					__( '"%1$s" exceeds the maximum allowed spend of %2$s per order.', 'forgehub-min-max-order' ),
					$title,
					$rules->format_price_plain( $rule['max_amount'] )
				);
			}
		}

		// 3. Category-level min/max rules.
		$category_rules = isset( $settings['category_rules'] ) && is_array( $settings['category_rules'] ) ? $settings['category_rules'] : array();
		foreach ( $category_rules as $rule ) {
			$cid = isset( $rule['category_id'] ) ? absint( $rule['category_id'] ) : 0;
			if ( $cid <= 0 || ! isset( $category_totals[ $cid ] ) ) {
				continue;
			}

			$term   = get_term( $cid, 'product_cat' );
			$name   = ( $term && ! is_wp_error( $term ) ) ? $term->name : '#' . $cid;
			$qty    = $category_totals[ $cid ]['qty'];
			$amount = round( $category_totals[ $cid ]['amount'], 2 );

			if ( ! empty( $rule['min_qty'] ) && $qty < (int) $rule['min_qty'] ) {
				$violations[] = sprintf(
					/* translators: 1: category name, 2: minimum quantity, 3: current quantity. */
					__( 'Items in category "%1$s" require a minimum quantity of %2$d (currently %3$d).', 'forgehub-min-max-order' ),
					$name,
					(int) $rule['min_qty'],
					$qty
				);
			}
			if ( ! empty( $rule['max_qty'] ) && $qty > (int) $rule['max_qty'] ) {
				$violations[] = sprintf(
					/* translators: 1: category name, 2: maximum quantity, 3: current quantity. */
					__( 'Items in category "%1$s" are limited to at most %2$d per order (currently %3$d).', 'forgehub-min-max-order' ),
					$name,
					(int) $rule['max_qty'],
					$qty
				);
			}
			if ( ! empty( $rule['min_amount'] ) && $amount < (float) $rule['min_amount'] ) {
				$violations[] = sprintf(
					/* translators: 1: category name, 2: minimum spend amount, 3: remaining amount needed. */
					__( 'Category "%1$s" requires a minimum spend of %2$s (add %3$s more).', 'forgehub-min-max-order' ),
					$name,
					$rules->format_price_plain( $rule['min_amount'] ),
					$rules->format_price_plain( max( 0.0, (float) $rule['min_amount'] - $amount ) )
				);
			}
			if ( ! empty( $rule['max_amount'] ) && $amount > (float) $rule['max_amount'] ) {
				$violations[] = sprintf(
					/* translators: 1: category name, 2: maximum spend amount. */
					__( 'Category "%1$s" exceeds the maximum allowed spend of %2$s per order.', 'forgehub-min-max-order' ),
					$name,
					$rules->format_price_plain( $rule['max_amount'] )
				);
			}
		}

		return $violations;
	}

	/**
	 * Render the dynamic missing-amount cart progress banner on Cart & Checkout pages.
	 *
	 * @return void
	 */
	public function render_progress_banner() {
		$settings = WPFH_MMO_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['show_progress_banner'] ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$rules      = WPFH_MMO_Rules::get_instance();
		$limits     = $rules->get_effective_global_limits( $settings );
		$min_amount = (float) $limits['min_amount'];
		if ( $min_amount <= 0 ) {
			return;
		}

		$basis     = isset( $settings['calc_basis'] ) ? $settings['calc_basis'] : 'subtotal';
		$current   = $rules->get_cart_amount( $basis );
		$remaining = max( 0.0, round( $min_amount - $current, 2 ) );
		$percent   = min( 100, max( 0, (int) round( ( $current / $min_amount ) * 100 ) ) );
		$is_met    = $current >= $min_amount;

		$message = $is_met
			? $settings['progress_met_message']
			: $rules->format_notice(
				$settings['progress_message'],
				array(
					'min_amount'       => $min_amount,
					'max_amount'       => (float) $limits['max_amount'],
					'current_amount'   => $current,
					'remaining_amount' => $remaining,
				)
			);
		?>
		<div class="wpfh-mmo-progress-banner <?php echo $is_met ? 'is-met' : 'is-pending'; ?>" role="status" aria-live="polite">
			<div class="wpfh-mmo-progress-header">
				<span class="wpfh-mmo-progress-text"><?php echo esc_html( $message ); ?></span>
				<span class="wpfh-mmo-progress-pct"><?php echo esc_html( (string) $percent ); ?>%</span>
			</div>
			<div class="wpfh-mmo-progress-track" aria-hidden="true">
				<div class="wpfh-mmo-progress-fill" style="width: <?php echo esc_attr( (string) $percent ); ?>%;"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Pro settings cards in wp-admin.
	 *
	 * @param array  $settings Current plugin settings.
	 * @param string $currency WooCommerce currency symbol.
	 * @return void
	 */
	public function render_pro_settings( $settings, $currency ) {
		$products = function_exists( 'wc_get_products' )
			? wc_get_products(
				array(
					'limit'   => 200,
					'status'  => 'publish',
					'orderby' => 'title',
					'order'   => 'ASC',
				)
			)
			: array();

		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $categories ) || ! is_array( $categories ) ) {
			$categories = array();
		}

		$wp_roles = wp_roles();
		$roles    = array( 'guest' => __( 'Guest (Logged-out Visitors)', 'forgehub-min-max-order' ) );
		if ( $wp_roles && is_array( $wp_roles->get_names() ) ) {
			foreach ( $wp_roles->get_names() as $role_key => $role_label ) {
				$roles[ $role_key ] = translate_user_role( $role_label );
			}
		}

		$product_rules  = isset( $settings['product_rules'] ) && is_array( $settings['product_rules'] ) ? $settings['product_rules'] : array();
		$category_rules = isset( $settings['category_rules'] ) && is_array( $settings['category_rules'] ) ? $settings['category_rules'] : array();
		$role_rules     = isset( $settings['role_rules'] ) && is_array( $settings['role_rules'] ) ? $settings['role_rules'] : array();
		?>
		<div class="wpfh-mmo-card wpfh-mmo-pro-card">
			<h2><?php esc_html_e( 'Dynamic Cart Progress Banner (Pro)', 'forgehub-min-max-order' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Show Cart Progress Bar', 'forgehub-min-max-order' ); ?></th>
					<td>
						<label for="wpfh_mmo_show_progress_banner">
							<input type="checkbox" id="wpfh_mmo_show_progress_banner" name="wpfh_mmo_settings[show_progress_banner]" value="1" <?php checked( 1, (int) $settings['show_progress_banner'] ); ?> />
							<?php esc_html_e( 'Display a dynamic progress bar on Cart and Checkout pages calculating the exact remaining amount.', 'forgehub-min-max-order' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpfh_mmo_progress_message"><?php esc_html_e( 'In-Progress Prompt', 'forgehub-min-max-order' ); ?></label></th>
					<td>
						<input type="text" id="wpfh_mmo_progress_message" name="wpfh_mmo_settings[progress_message]" value="<?php echo esc_attr( $settings['progress_message'] ); ?>" class="large-text" />
						<p class="description">
							<?php esc_html_e( 'Placeholders:', 'forgehub-min-max-order' ); ?>
							<code>{remaining_amount}</code> <code>{min_amount}</code> <code>{current_amount}</code>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpfh_mmo_progress_met_message"><?php esc_html_e( 'Requirement Met Message', 'forgehub-min-max-order' ); ?></label></th>
					<td>
						<input type="text" id="wpfh_mmo_progress_met_message" name="wpfh_mmo_settings[progress_met_message]" value="<?php echo esc_attr( $settings['progress_met_message'] ); ?>" class="large-text" />
					</td>
				</tr>
			</table>
		</div>

		<div class="wpfh-mmo-card wpfh-mmo-pro-card">
			<h2><?php esc_html_e( 'Product-Level Min/Max Rules (Pro)', 'forgehub-min-max-order' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Enforce minimum/maximum quantity or spend limits for individual WooCommerce products (0 = no limit).', 'forgehub-min-max-order' ); ?></p>

			<div id="wpfh-mmo-product-rules" class="wpfh-mmo-rules-list">
				<?php foreach ( $product_rules as $idx => $rule ) : ?>
					<div class="wpfh-mmo-rule-row">
						<select name="wpfh_mmo_settings[product_rules][<?php echo esc_attr( (string) $idx ); ?>][product_id]">
							<option value="0"><?php esc_html_e( '— Select Product —', 'forgehub-min-max-order' ); ?></option>
							<?php foreach ( $products as $product ) : ?>
								<option value="<?php echo esc_attr( (string) $product->get_id() ); ?>" <?php selected( (int) $rule['product_id'], (int) $product->get_id() ); ?>>
									<?php echo esc_html( $product->get_name() ); ?> (#<?php echo esc_html( (string) $product->get_id() ); ?>)
								</option>
							<?php endforeach; ?>
						</select>
						<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[product_rules][<?php echo esc_attr( (string) $idx ); ?>][min_qty]" value="<?php echo esc_attr( (string) $rule['min_qty'] ); ?>" class="small-text" /></label>
						<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[product_rules][<?php echo esc_attr( (string) $idx ); ?>][max_qty]" value="<?php echo esc_attr( (string) $rule['max_qty'] ); ?>" class="small-text" /></label>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[product_rules][<?php echo esc_attr( (string) $idx ); ?>][min_amount]" value="<?php echo esc_attr( (string) $rule['min_amount'] ); ?>" class="small-text" />
						</label>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[product_rules][<?php echo esc_attr( (string) $idx ); ?>][max_amount]" value="<?php echo esc_attr( (string) $rule['max_amount'] ); ?>" class="small-text" />
						</label>
						<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="button" id="wpfh-mmo-add-product-rule" class="button"><?php esc_html_e( '+ Add Product Rule', 'forgehub-min-max-order' ); ?></button>

			<template id="wpfh-mmo-product-rule-tpl">
				<div class="wpfh-mmo-rule-row">
					<select name="wpfh_mmo_settings[product_rules][__IDX__][product_id]">
						<option value="0"><?php esc_html_e( '— Select Product —', 'forgehub-min-max-order' ); ?></option>
						<?php foreach ( $products as $product ) : ?>
							<option value="<?php echo esc_attr( (string) $product->get_id() ); ?>">
								<?php echo esc_html( $product->get_name() ); ?> (#<?php echo esc_html( (string) $product->get_id() ); ?>)
							</option>
						<?php endforeach; ?>
					</select>
					<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[product_rules][__IDX__][min_qty]" value="0" class="small-text" /></label>
					<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[product_rules][__IDX__][max_qty]" value="0" class="small-text" /></label>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[product_rules][__IDX__][min_amount]" value="0" class="small-text" />
					</label>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[product_rules][__IDX__][max_amount]" value="0" class="small-text" />
					</label>
					<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
				</div>
			</template>
		</div>

		<div class="wpfh-mmo-card wpfh-mmo-pro-card">
			<h2><?php esc_html_e( 'Category-Level Min/Max Rules (Pro)', 'forgehub-min-max-order' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Enforce minimum/maximum item counts or spend totals across any WooCommerce product category.', 'forgehub-min-max-order' ); ?></p>

			<div id="wpfh-mmo-category-rules" class="wpfh-mmo-rules-list">
				<?php foreach ( $category_rules as $idx => $rule ) : ?>
					<div class="wpfh-mmo-rule-row">
						<select name="wpfh_mmo_settings[category_rules][<?php echo esc_attr( (string) $idx ); ?>][category_id]">
							<option value="0"><?php esc_html_e( '— Select Category —', 'forgehub-min-max-order' ); ?></option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php selected( (int) $rule['category_id'], (int) $cat->term_id ); ?>>
									<?php echo esc_html( $cat->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[category_rules][<?php echo esc_attr( (string) $idx ); ?>][min_qty]" value="<?php echo esc_attr( (string) $rule['min_qty'] ); ?>" class="small-text" /></label>
						<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[category_rules][<?php echo esc_attr( (string) $idx ); ?>][max_qty]" value="<?php echo esc_attr( (string) $rule['max_qty'] ); ?>" class="small-text" /></label>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[category_rules][<?php echo esc_attr( (string) $idx ); ?>][min_amount]" value="<?php echo esc_attr( (string) $rule['min_amount'] ); ?>" class="small-text" />
						</label>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[category_rules][<?php echo esc_attr( (string) $idx ); ?>][max_amount]" value="<?php echo esc_attr( (string) $rule['max_amount'] ); ?>" class="small-text" />
						</label>
						<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="button" id="wpfh-mmo-add-category-rule" class="button"><?php esc_html_e( '+ Add Category Rule', 'forgehub-min-max-order' ); ?></button>

			<template id="wpfh-mmo-category-rule-tpl">
				<div class="wpfh-mmo-rule-row">
					<select name="wpfh_mmo_settings[category_rules][__IDX__][category_id]">
						<option value="0"><?php esc_html_e( '— Select Category —', 'forgehub-min-max-order' ); ?></option>
						<?php foreach ( $categories as $cat ) : ?>
							<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>">
								<?php echo esc_html( $cat->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[category_rules][__IDX__][min_qty]" value="0" class="small-text" /></label>
					<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[category_rules][__IDX__][max_qty]" value="0" class="small-text" /></label>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[category_rules][__IDX__][min_amount]" value="0" class="small-text" />
					</label>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[category_rules][__IDX__][max_amount]" value="0" class="small-text" />
					</label>
					<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
				</div>
			</template>
		</div>

		<div class="wpfh-mmo-card wpfh-mmo-pro-card">
			<h2><?php esc_html_e( 'User Role-Based Overrides (Pro)', 'forgehub-min-max-order' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Override global minimum/maximum order amounts and total cart item counts for specific user roles (e.g., Guest, Customer, Wholesale).', 'forgehub-min-max-order' ); ?></p>

			<div id="wpfh-mmo-role-rules" class="wpfh-mmo-rules-list">
				<?php foreach ( $role_rules as $idx => $rule ) : ?>
					<div class="wpfh-mmo-rule-row">
						<select name="wpfh_mmo_settings[role_rules][<?php echo esc_attr( (string) $idx ); ?>][role]">
							<option value=""><?php esc_html_e( '— Select Role —', 'forgehub-min-max-order' ); ?></option>
							<?php foreach ( $roles as $role_key => $role_label ) : ?>
								<option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( (string) $rule['role'], (string) $role_key ); ?>>
									<?php echo esc_html( $role_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[role_rules][<?php echo esc_attr( (string) $idx ); ?>][min_amount]" value="<?php echo esc_attr( (string) $rule['min_amount'] ); ?>" class="small-text" />
						</label>
						<label>
							<?php
							/* translators: %s: currency symbol. */
							printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
							?>
							<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[role_rules][<?php echo esc_attr( (string) $idx ); ?>][max_amount]" value="<?php echo esc_attr( (string) $rule['max_amount'] ); ?>" class="small-text" />
						</label>
						<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[role_rules][<?php echo esc_attr( (string) $idx ); ?>][min_qty]" value="<?php echo esc_attr( (string) $rule['min_qty'] ); ?>" class="small-text" /></label>
						<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[role_rules][<?php echo esc_attr( (string) $idx ); ?>][max_qty]" value="<?php echo esc_attr( (string) $rule['max_qty'] ); ?>" class="small-text" /></label>
						<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="button" id="wpfh-mmo-add-role-rule" class="button"><?php esc_html_e( '+ Add Role Rule', 'forgehub-min-max-order' ); ?></button>

			<template id="wpfh-mmo-role-rule-tpl">
				<div class="wpfh-mmo-rule-row">
					<select name="wpfh_mmo_settings[role_rules][__IDX__][role]">
						<option value=""><?php esc_html_e( '— Select Role —', 'forgehub-min-max-order' ); ?></option>
						<?php foreach ( $roles as $role_key => $role_label ) : ?>
							<option value="<?php echo esc_attr( $role_key ); ?>">
								<?php echo esc_html( $role_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Min %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[role_rules][__IDX__][min_amount]" value="0" class="small-text" />
					</label>
					<label>
						<?php
						/* translators: %s: currency symbol. */
						printf( esc_html__( 'Max %s', 'forgehub-min-max-order' ), esc_html( $currency ) );
						?>
						<input type="number" step="0.01" min="0" name="wpfh_mmo_settings[role_rules][__IDX__][max_amount]" value="0" class="small-text" />
					</label>
					<label><?php esc_html_e( 'Min Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[role_rules][__IDX__][min_qty]" value="0" class="small-text" /></label>
					<label><?php esc_html_e( 'Max Qty', 'forgehub-min-max-order' ); ?> <input type="number" min="0" name="wpfh_mmo_settings[role_rules][__IDX__][max_qty]" value="0" class="small-text" /></label>
					<button type="button" class="button wpfh-mmo-remove-row"><?php esc_html_e( 'Remove', 'forgehub-min-max-order' ); ?></button>
				</div>
			</template>
		</div>
		<?php
	}
}
