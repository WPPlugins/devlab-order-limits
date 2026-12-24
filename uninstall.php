<?php
/**
 * Remove this site's order limit settings when WordPress deletes the plugin.
 *
 * @package DevLab_Order_Limits
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'dlol_settings' );
