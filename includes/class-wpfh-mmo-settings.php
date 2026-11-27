<?php
/**
 * Settings, defaults, and sanitization for ForgeHub Minimum/Maximum Order Rules.
 *
 * @package ForgeHub_Min_Max_Order
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_MMO_Settings
 */
class WPFH_MMO_Settings {

	/**
	 * Primary option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'wpfh_mmo_settings';

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enabled'                 => 1,
			'min_order_amount'        => 25.00,
			'max_order_amount'        => 0.00,
			'calc_basis'              => 'subtotal',
			'disable_checkout_btn'    => 0,
			'min_error_message'       => __( 'Your current order total is {current_amount}. You need at least {min_amount} to checkout (add {remaining_amount} more).', 'forgehub-min-max-order' ),
			'max_error_message'       => __( 'Your current order total is {current_amount}, which exceeds the maximum allowed order limit of {max_amount}.', 'forgehub-min-max-order' ),
			// Pro settings.
			'show_progress_banner'    => 1,
			'progress_message'        => __( 'Add {remaining_amount} more to reach the {min_amount} minimum order requirement.', 'forgehub-min-max-order' ),
			'progress_met_message'    => __( 'Minimum order requirement reached! You are ready to checkout.', 'forgehub-min-max-order' ),
			'product_rules'           => array(),
			'category_rules'          => array(),
			'role_rules'              => array(),
		);
	}

	/**
	 * Return merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::get_defaults();
		$existing = self::get_all();
		$input    = is_array( $input ) ? $input : array();
		$is_pro   = wpfh_mmo_is_pro();

		$min_amount = isset( $input['min_order_amount'] ) ? max( 0.0, (float) $input['min_order_amount'] ) : 0.0;
		$max_amount = isset( $input['max_order_amount'] ) ? max( 0.0, (float) $input['max_order_amount'] ) : 0.0;
		$calc_basis = ( isset( $input['calc_basis'] ) && 'total' === $input['calc_basis'] ) ? 'total' : 'subtotal';

		$min_msg = isset( $input['min_error_message'] ) ? sanitize_text_field( wp_unslash( $input['min_error_message'] ) ) : $defaults['min_error_message'];
		if ( '' === trim( $min_msg ) ) {
			$min_msg = $defaults['min_error_message'];
		}

		$max_msg = isset( $input['max_error_message'] ) ? sanitize_text_field( wp_unslash( $input['max_error_message'] ) ) : $defaults['max_error_message'];
		if ( '' === trim( $max_msg ) ) {
			$max_msg = $defaults['max_error_message'];
		}

		$clean = array(
			'enabled'              => ! empty( $input['enabled'] ) ? 1 : 0,
			'min_order_amount'     => round( $min_amount, 2 ),
			'max_order_amount'     => round( $max_amount, 2 ),
			'calc_basis'           => $calc_basis,
			'disable_checkout_btn' => ! empty( $input['disable_checkout_btn'] ) ? 1 : 0,
			'min_error_message'    => $min_msg,
			'max_error_message'    => $max_msg,
			'show_progress_banner' => $is_pro ? ( ! empty( $input['show_progress_banner'] ) ? 1 : 0 ) : (int) $existing['show_progress_banner'],
			'progress_message'     => $is_pro && isset( $input['progress_message'] ) ? sanitize_text_field( wp_unslash( $input['progress_message'] ) ) : (string) $existing['progress_message'],
			'progress_met_message' => $is_pro && isset( $input['progress_met_message'] ) ? sanitize_text_field( wp_unslash( $input['progress_met_message'] ) ) : (string) $existing['progress_met_message'],
			'product_rules'        => $is_pro ? self::sanitize_entity_rules( isset( $input['product_rules'] ) ? $input['product_rules'] : array(), 'product_id' ) : (array) $existing['product_rules'],
			'category_rules'       => $is_pro ? self::sanitize_entity_rules( isset( $input['category_rules'] ) ? $input['category_rules'] : array(), 'category_id' ) : (array) $existing['category_rules'],
			'role_rules'           => $is_pro ? self::sanitize_role_rules( isset( $input['role_rules'] ) ? $input['role_rules'] : array() ) : (array) $existing['role_rules'],
		);

		return $clean;
	}

	/**
	 * Sanitize Pro product or category rules array.
	 *
	 * @param mixed  $rows    Raw rule rows.
	 * @param string $id_key  Identifier key (product_id or category_id).
	 * @return array
	 */
	public static function sanitize_entity_rules( $rows, $id_key ) {
		$clean = array();
		if ( ! is_array( $rows ) ) {
			return $clean;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$entity_id = isset( $row[ $id_key ] ) ? absint( $row[ $id_key ] ) : 0;
			if ( $entity_id <= 0 ) {
				continue;
			}
			$clean[] = array(
				$id_key      => $entity_id,
				'min_qty'    => isset( $row['min_qty'] ) ? absint( $row['min_qty'] ) : 0,
				'max_qty'    => isset( $row['max_qty'] ) ? absint( $row['max_qty'] ) : 0,
				'min_amount' => isset( $row['min_amount'] ) ? round( max( 0.0, (float) $row['min_amount'] ), 2 ) : 0.0,
				'max_amount' => isset( $row['max_amount'] ) ? round( max( 0.0, (float) $row['max_amount'] ), 2 ) : 0.0,
			);
		}
		return $clean;
	}

	/**
	 * Sanitize Pro user-role override rules.
	 *
	 * @param mixed $rows Raw role rows.
	 * @return array
	 */
	public static function sanitize_role_rules( $rows ) {
		$clean = array();
		if ( ! is_array( $rows ) ) {
			return $clean;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$role = isset( $row['role'] ) ? sanitize_key( $row['role'] ) : '';
			if ( '' === $role ) {
				continue;
			}
			$clean[] = array(
				'role'       => $role,
				'min_amount' => isset( $row['min_amount'] ) ? round( max( 0.0, (float) $row['min_amount'] ), 2 ) : 0.0,
				'max_amount' => isset( $row['max_amount'] ) ? round( max( 0.0, (float) $row['max_amount'] ), 2 ) : 0.0,
				'min_qty'    => isset( $row['min_qty'] ) ? absint( $row['min_qty'] ) : 0,
				'max_qty'    => isset( $row['max_qty'] ) ? absint( $row['max_qty'] ) : 0,
			);
		}
		return $clean;
	}

	/**
	 * Count total configured Pro rules.
	 *
	 * @param array $settings Settings array.
	 * @return int
	 */
	public static function count_pro_rules( $settings ) {
		return count( (array) $settings['product_rules'] )
			+ count( (array) $settings['category_rules'] )
			+ count( (array) $settings['role_rules'] );
	}
}
