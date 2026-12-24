<?php
/**
 * Plugin Name: DevLab Order Limits for WooCommerce
 * Description: Set subtotal and item count limits, product and category quantity rules, and pack sizes by shopper role.
 * Version: 0.3.2
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 9.9
 * WC tested up to: 11.3.1
 * Author: CodersGround
 * Author URI: https://codersground.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: devlab-order-limits
 * Domain Path: /languages
 *
 * @package DevLab_Order_Limits
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declare support for WooCommerce's high-performance order storage.
 */
function dlol_declare_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'dlol_declare_compatibility' );

/**
 * Load the validation hooks and merchant settings when WooCommerce is ready.
 */
function dlol_init() {
	if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.9', '<' ) ) {
		add_action( 'admin_notices', 'dlol_woocommerce_notice' );
		return;
	}

	require_once __DIR__ . '/includes/class-dlol-validation.php';
	DLOL_Validation::init();

	if ( is_admin() ) {
		require_once __DIR__ . '/includes/class-dlol-admin.php';
		add_action( 'admin_menu', array( 'DLOL_Admin', 'register_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'DLOL_Admin', 'settings_link' ) );
	}

	require_once __DIR__ . '/includes/class-dlol-product-notice.php';
	DLOL_Product_Notice::init();
}
add_action( 'plugins_loaded', 'dlol_init' );

/**
 * Explain the minimum supported WooCommerce version to administrators.
 */
function dlol_woocommerce_notice() {
	if ( current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'DevLab Order Limits requires WooCommerce 9.9 or later.', 'devlab-order-limits' ) . '</p></div>';
	}
}
