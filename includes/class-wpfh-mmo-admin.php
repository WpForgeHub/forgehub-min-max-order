<?php
/**
 * Admin settings screen for ForgeHub Minimum/Maximum Order Rules.
 *
 * @package ForgeHub_Min_Max_Order
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_MMO_Admin
 */
class WPFH_MMO_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_MMO_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_MMO_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register Settings > Min/Max Order Rules page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'Minimum/Maximum Order Rules', 'forgehub-min-max-order' ),
			__( 'Min/Max Order Rules', 'forgehub-min-max-order' ),
			'manage_options',
			'forgehub-min-max-order',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register WordPress settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_mmo_settings_group',
			WPFH_MMO_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_MMO_Settings', 'sanitize' ),
				'default'           => WPFH_MMO_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS on the plugin settings screen.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-min-max-order' !== $hook ) {
			return;
		}

		$css_path = WPFH_MMO_PATH . 'assets/css/admin.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_MMO_VERSION;
		wp_enqueue_style( 'wpfh-mmo-admin', WPFH_MMO_URL . 'assets/css/admin.css', array(), $css_ver );

		$js_path = WPFH_MMO_PATH . 'assets/js/admin.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_MMO_VERSION;
		wp_enqueue_script( 'wpfh-mmo-admin', WPFH_MMO_URL . 'assets/js/admin.js', array(), $js_ver, true );
	}

	/**
	 * Render the plugin settings dashboard.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = WPFH_MMO_Settings::get_all();
		$is_pro   = wpfh_mmo_is_pro();
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
		?>
		<div class="wrap wpfh-mmo-wrap">
			<div class="wpfh-mmo-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Minimum/Maximum Order Rules', 'forgehub-min-max-order' ); ?></h1>
					<p class="wpfh-mmo-subtitle">
						<?php esc_html_e( 'Enforce HPOS-compatible WooCommerce minimum and maximum order amounts, customize cart warnings, and lift Average Order Value (AOV).', 'forgehub-min-max-order' ); ?>
					</p>
				</div>
				<span class="wpfh-mmo-badge <?php echo $is_pro ? 'is-pro' : 'is-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-min-max-order' ) : esc_html__( 'Free Edition', 'forgehub-min-max-order' ); ?>
				</span>
			</div>

			<?php if ( ! class_exists( 'WooCommerce' ) ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'WooCommerce is not currently active. Activate WooCommerce to enforce cart and checkout order rules.', 'forgehub-min-max-order' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php" id="wpfh-mmo-settings-form">
				<?php settings_fields( 'wpfh_mmo_settings_group' ); ?>

				<div class="wpfh-mmo-card">
					<h2><?php esc_html_e( 'Global Order Rules (Free)', 'forgehub-min-max-order' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Order Rules', 'forgehub-min-max-order' ); ?></th>
							<td>
								<label for="wpfh_mmo_enabled">
									<input type="checkbox" id="wpfh_mmo_enabled" name="wpfh_mmo_settings[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
									<?php esc_html_e( 'Validate cart and checkout totals against minimum and maximum order limits.', 'forgehub-min-max-order' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="wpfh_mmo_min_order_amount">
									<?php
									/* translators: %s: WooCommerce currency symbol. */
									printf( esc_html__( 'Minimum Order Amount (%s)', 'forgehub-min-max-order' ), esc_html( $currency ) );
									?>
								</label>
							</th>
							<td>
								<input type="number" step="0.01" min="0" id="wpfh_mmo_min_order_amount" name="wpfh_mmo_settings[min_order_amount]" value="<?php echo esc_attr( number_format( (float) $settings['min_order_amount'], 2, '.', '' ) ); ?>" class="small-text" />
								<p class="description">
									<?php esc_html_e( 'Set to 0 to disable the global minimum order amount requirement.', 'forgehub-min-max-order' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="wpfh_mmo_max_order_amount">
									<?php
									/* translators: %s: WooCommerce currency symbol. */
									printf( esc_html__( 'Maximum Order Amount (%s)', 'forgehub-min-max-order' ), esc_html( $currency ) );
									?>
								</label>
							</th>
							<td>
								<input type="number" step="0.01" min="0" id="wpfh_mmo_max_order_amount" name="wpfh_mmo_settings[max_order_amount]" value="<?php echo esc_attr( number_format( (float) $settings['max_order_amount'], 2, '.', '' ) ); ?>" class="small-text" />
								<p class="description">
									<?php esc_html_e( 'Optional store-wide maximum order cap. Leave at 0 for no maximum limit.', 'forgehub-min-max-order' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_mmo_calc_basis"><?php esc_html_e( 'Calculation Basis', 'forgehub-min-max-order' ); ?></label></th>
							<td>
								<select id="wpfh_mmo_calc_basis" name="wpfh_mmo_settings[calc_basis]">
									<option value="subtotal" <?php selected( 'subtotal', $settings['calc_basis'] ); ?>>
										<?php esc_html_e( 'Cart Subtotal (excluding shipping & tax)', 'forgehub-min-max-order' ); ?>
									</option>
									<option value="total" <?php selected( 'total', $settings['calc_basis'] ); ?>>
										<?php esc_html_e( 'Cart Total (including shipping & tax)', 'forgehub-min-max-order' ); ?>
									</option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Checkout Button Guard', 'forgehub-min-max-order' ); ?></th>
							<td>
								<label for="wpfh_mmo_disable_checkout_btn">
									<input type="checkbox" id="wpfh_mmo_disable_checkout_btn" name="wpfh_mmo_settings[disable_checkout_btn]" value="1" <?php checked( 1, (int) $settings['disable_checkout_btn'] ); ?> />
									<?php esc_html_e( 'Disable the Proceed to Checkout button on the Cart page until all active order rules are satisfied.', 'forgehub-min-max-order' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_mmo_min_error_message"><?php esc_html_e( 'Minimum Order Notice', 'forgehub-min-max-order' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_mmo_min_error_message" name="wpfh_mmo_settings[min_error_message]" value="<?php echo esc_attr( $settings['min_error_message'] ); ?>" class="large-text" />
								<p class="description">
									<?php esc_html_e( 'Available placeholders:', 'forgehub-min-max-order' ); ?>
									<code>{min_amount}</code> <code>{current_amount}</code> <code>{remaining_amount}</code>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_mmo_max_error_message"><?php esc_html_e( 'Maximum Order Notice', 'forgehub-min-max-order' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_mmo_max_error_message" name="wpfh_mmo_settings[max_error_message]" value="<?php echo esc_attr( $settings['max_error_message'] ); ?>" class="large-text" />
								<p class="description">
									<?php esc_html_e( 'Available placeholders:', 'forgehub-min-max-order' ); ?>
									<code>{max_amount}</code> <code>{current_amount}</code>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<?php
				/**
				 * Hook for Pro settings panels (dynamic cart progress banner, product, category, and role rules).
				 *
				 * @param array  $settings Current plugin settings.
				 * @param string $currency Store currency symbol.
				 */
				do_action( 'wpfh_mmo_render_pro_settings', $settings, $currency );
				?>

				<?php submit_button( __( 'Save Settings', 'forgehub-min-max-order' ) ); ?>
			</form>

			<div class="wpfh-mmo-footer">
				<span>
					<?php
					/* translators: %s: Plugin version number. */
					printf( esc_html__( 'ForgeHub Minimum/Maximum Order Rules v%s', 'forgehub-min-max-order' ), esc_html( WPFH_MMO_VERSION ) );
					?>
				</span>
				<span>&bull;</span>
				<span><?php esc_html_e( 'WooCommerce HPOS Compatible', 'forgehub-min-max-order' ); ?></span>
				<?php if ( ! $is_pro ) : ?>
					<span>&bull;</span>
					<a href="<?php echo esc_url( wpfh_mmo_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Priority Support & Pro', 'forgehub-min-max-order' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
