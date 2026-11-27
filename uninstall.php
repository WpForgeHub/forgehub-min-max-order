<?php
/**
 * Uninstall cleanup for ForgeHub Minimum/Maximum Order Rules.
 *
 * @package ForgeHub_Min_Max_Order
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_mmo_settings' );
delete_option( 'wpfh_mmo_review_nudge' );
