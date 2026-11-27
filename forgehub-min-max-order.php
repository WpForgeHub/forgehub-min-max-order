<?php
/**
 * Plugin Name:       ForgeHub Minimum/Maximum Order Rules
 * Plugin URI:        https://wpforgehub.com/product/min-max-order/
 * Description:       Enforce HPOS-compatible WooCommerce minimum and maximum order amounts, plus Pro product, category, and user-role rules with dynamic cart progress notices.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-min-max-order
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_MMO_VERSION', '1.0.0' );
define( 'WPFH_MMO_FILE', __FILE__ );
define( 'WPFH_MMO_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_MMO_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_mmo_fs' ) ) {
	function wpfh_mmo_fs() {
		global $wpfh_mmo_fs;

		if ( ! isset( $wpfh_mmo_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_mmo_fs_config',
				array(
					'id'         => get_option( 'wpfh_mmo_fs_id', '' ),
					'public_key' => get_option( 'wpfh_mmo_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_MMO_FORCE_PRO' ) && WPFH_MMO_FORCE_PRO;
			$fs_path   = WPFH_MMO_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_mmo_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-min-max-order',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-min-max-order',
							'first-path' => 'options-general.php?page=forgehub-min-max-order',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_mmo_fs->add_action( 'after_uninstall', 'wpfh_mmo_uninstall_cleanup' );
			} else {
				$wpfh_mmo_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-min-max-order', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-min-max-order', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/min-max-order/#pricing';
					}
				};
			}
		}

		return $wpfh_mmo_fs;
	}

	wpfh_mmo_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_mmo_uninstall_cleanup() {
	delete_option( 'wpfh_mmo_settings' );
	delete_option( 'wpfh_mmo_review_nudge' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_mmo_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/min-max-order/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_mmo_fs' ) ) {
		$url = wpfh_mmo_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_mmo_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_MMO_PATH . 'includes/pro/class-wpfh-mmo-pro.php' )
		&& function_exists( 'wpfh_mmo_fs' )
		&& wpfh_mmo_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPFH_MMO_FILE, true );
		}
	}
);

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_MMO_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_MMO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_MMO_Plugin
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_MMO_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_MMO_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize default options on first activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_MMO_PATH . 'includes/class-wpfh-mmo-settings.php';
		if ( false === get_option( WPFH_MMO_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_MMO_Settings::OPTION_NAME, WPFH_MMO_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_MMO_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_MMO_PATH . 'includes/class-wpfh-mmo-settings.php';
		require_once WPFH_MMO_PATH . 'includes/class-wpfh-mmo-admin.php';
		require_once WPFH_MMO_PATH . 'includes/class-wpfh-mmo-rules.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-min-max-order',
				'plugin_name'   => 'ForgeHub Minimum/Maximum Order Rules',
				'option_prefix' => 'wpfh_mmo',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-min-max-order',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-min-max-order' ),
			)
		);
		$this->review_nudge->register();

		WPFH_MMO_Admin::get_instance();

		if ( class_exists( 'WooCommerce' ) ) {
			WPFH_MMO_Rules::get_instance();

			// <wpfh-pro-only>
			if ( wpfh_mmo_is_pro() ) {
				$pro_file = WPFH_MMO_PATH . 'includes/pro/class-wpfh-mmo-pro.php';
				if ( file_exists( $pro_file ) ) {
					require_once $pro_file;
					WPFH_MMO_Pro::get_instance();
				}
			}
			// </wpfh-pro-only>
		}
	}

	/**
	 * Record a successful value-moment action for the review nudge.
	 *
	 * @return void
	 */
	public function record_action() {
		if ( $this->review_nudge ) {
			$this->review_nudge->record_success();
		}
	}

	/**
	 * Add Settings and calm Priority Support & Pro links on Plugins page.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-min-max-order' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-min-max-order' ) . '</a>',
		);

		if ( ! wpfh_mmo_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_mmo_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-min-max-order' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_MMO_Plugin::get_instance();
