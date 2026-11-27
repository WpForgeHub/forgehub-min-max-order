<?php
/**
 * Free core cart & checkout validation rules for ForgeHub Minimum/Maximum Order Rules.
 *
 * @package ForgeHub_Min_Max_Order
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_MMO_Rules
 */
class WPFH_MMO_Rules {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_MMO_Rules|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_MMO_Rules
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
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'check_cart_items' ) );
		add_action( 'woocommerce_proceed_to_checkout', array( $this, 'maybe_guard_checkout_button' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'update_option_' . WPFH_MMO_Settings::OPTION_NAME, array( $this, 'on_settings_saved' ), 10, 0 );
	}

	/**
	 * Enqueue frontend styles on WooCommerce Cart and Checkout pages.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets() {
		if ( ! function_exists( 'is_cart' ) || ( ! is_cart() && ! is_checkout() ) ) {
			return;
		}

		$css_path = WPFH_MMO_PATH . 'assets/css/frontend.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_MMO_VERSION;
		wp_enqueue_style( 'wpfh-mmo-frontend', WPFH_MMO_URL . 'assets/css/frontend.css', array(), $css_ver );
	}

	/**
	 * Record a value-moment action when settings are saved.
	 *
	 * @return void
	 */
	public function on_settings_saved() {
		WPFH_MMO_Plugin::get_instance()->record_action();
	}

	/**
	 * Return current cart amount based on the configured calculation basis.
	 *
	 * @param string $calc_basis Either 'subtotal' or 'total'.
	 * @return float
	 */
	public function get_cart_amount( $calc_basis = 'subtotal' ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0.0;
		}

		$cart = WC()->cart;
		if ( 'total' === $calc_basis ) {
			$total = (float) $cart->get_total( 'edit' );
			if ( $total <= 0.0 ) {
				$total = (float) $cart->get_cart_contents_total()
					+ (float) $cart->get_shipping_total()
					+ (float) $cart->get_total_tax();
			}
			return max( 0.0, round( $total, 2 ) );
		}

		return max( 0.0, round( (float) $cart->get_subtotal(), 2 ) );
	}

	/**
	 * Return effective global limits (filterable by Pro role overrides).
	 *
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	public function get_effective_global_limits( $settings ) {
		$limits = array(
			'min_amount' => isset( $settings['min_order_amount'] ) ? max( 0.0, (float) $settings['min_order_amount'] ) : 0.0,
			'max_amount' => isset( $settings['max_order_amount'] ) ? max( 0.0, (float) $settings['max_order_amount'] ) : 0.0,
			'min_qty'    => 0,
			'max_qty'    => 0,
		);

		/**
		 * Filter the effective global min/max limits for the current customer.
		 *
		 * @param array $limits   Effective min/max amount and quantity limits.
		 * @param array $settings Current plugin settings.
		 */
		return apply_filters( 'wpfh_mmo_effective_global_limits', $limits, $settings );
	}

	/**
	 * Format a monetary value as plain text using WooCommerce currency settings.
	 *
	 * @param float $amount Monetary amount.
	 * @return string
	 */
	public function format_price_plain( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' );
		}
		return number_format( (float) $amount, 2 );
	}

	/**
	 * Replace dynamic placeholders in a notice template.
	 *
	 * @param string $template Notice template.
	 * @param array  $vars     Replacement values.
	 * @return string
	 */
	public function format_notice( $template, $vars ) {
		$replacements = array(
			'{min_amount}'       => isset( $vars['min_amount'] ) ? $this->format_price_plain( $vars['min_amount'] ) : '',
			'{max_amount}'       => isset( $vars['max_amount'] ) ? $this->format_price_plain( $vars['max_amount'] ) : '',
			'{current_amount}'   => isset( $vars['current_amount'] ) ? $this->format_price_plain( $vars['current_amount'] ) : '',
			'{remaining_amount}' => isset( $vars['remaining_amount'] ) ? $this->format_price_plain( $vars['remaining_amount'] ) : '',
		);

		return strtr( (string) $template, $replacements );
	}

	/**
	 * Collect all current cart rule violation messages.
	 *
	 * @return array List of error message strings.
	 */
	public function get_cart_violations() {
		$settings = WPFH_MMO_Settings::get_all();
		if ( empty( $settings['enabled'] ) ) {
			return array();
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return array();
		}

		$violations = array();
		$basis      = isset( $settings['calc_basis'] ) ? $settings['calc_basis'] : 'subtotal';
		$current    = $this->get_cart_amount( $basis );
		$limits     = $this->get_effective_global_limits( $settings );

		$min_amount = (float) $limits['min_amount'];
		$max_amount = (float) $limits['max_amount'];

		if ( $min_amount > 0 && $current < $min_amount ) {
			$remaining    = max( 0.0, round( $min_amount - $current, 2 ) );
			$violations[] = $this->format_notice(
				$settings['min_error_message'],
				array(
					'min_amount'       => $min_amount,
					'max_amount'       => $max_amount,
					'current_amount'   => $current,
					'remaining_amount' => $remaining,
				)
			);
		}

		if ( $max_amount > 0 && $current > $max_amount ) {
			$violations[] = $this->format_notice(
				$settings['max_error_message'],
				array(
					'min_amount'       => $min_amount,
					'max_amount'       => $max_amount,
					'current_amount'   => $current,
					'remaining_amount' => 0.0,
				)
			);
		}

		/**
		 * Filter cart rule violation messages (used by Pro for product, category, and role rules).
		 *
		 * @param array          $violations Current violation messages.
		 * @param array          $settings   Plugin settings.
		 * @param WPFH_MMO_Rules $rules      Rules instance.
		 */
		return apply_filters( 'wpfh_mmo_cart_violations', $violations, $settings, $this );
	}

	/**
	 * Validate cart items on cart and checkout screens.
	 *
	 * @return void
	 */
	public function check_cart_items() {
		if ( ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		$violations = $this->get_cart_violations();
		if ( empty( $violations ) ) {
			return;
		}

		foreach ( $violations as $message ) {
			if ( function_exists( 'wc_has_notice' ) && wc_has_notice( $message, 'error' ) ) {
				continue;
			}
			wc_add_notice( esc_html( $message ), 'error' );
		}
	}

	/**
	 * Optionally disable the Proceed to Checkout button on the Cart page when rules fail.
	 *
	 * @return void
	 */
	public function maybe_guard_checkout_button() {
		$settings = WPFH_MMO_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['disable_checkout_btn'] ) ) {
			return;
		}

		$violations = $this->get_cart_violations();
		if ( empty( $violations ) ) {
			return;
		}

		remove_action( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20 );
		echo '<span class="checkout-button button alt wc-forward wpfh-mmo-checkout-disabled" aria-disabled="true">'
			. esc_html__( 'Checkout unavailable — order rules not met', 'forgehub-min-max-order' )
			. '</span>';
	}
}
