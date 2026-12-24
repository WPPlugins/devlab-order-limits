<?php
/**
 * Cart and checkout validation.
 *
 * @package DevLab_Order_Limits
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DLOL_Validation {
	const OPTION = 'dlol_settings';

	public static function init() {
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'validate_store_api' ), 10, 2 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'validate_classic' ) );
	}

	public static function validate_store_api( $errors, $cart ) {
		foreach ( self::violations( $cart ) as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	public static function validate_classic() {
		$cart = WC()->cart;
		if ( ! $cart || 'shortcode' !== $cart->cart_context ) {
			return;
		}

		foreach ( self::violations( $cart ) as $message ) {
			if ( ! wc_has_notice( $message, 'error' ) ) {
				wc_add_notice( $message, 'error' );
			}
		}
	}

	private static function violations( $cart ) {
		if ( $cart->is_empty() ) {
			return array();
		}

		$settings   = get_option( self::OPTION, array() );
		$errors     = self::role_applies( $settings ) ? self::order_violations( $cart, $settings ) : array();
		$products   = array_filter( $settings['products'] ?? array(), array( __CLASS__, 'role_applies' ) );
		$categories = array_filter( $settings['categories'] ?? array(), array( __CLASS__, 'role_applies' ) );
		if ( $products || $categories ) {
			$errors += self::quantity_violations( $cart, $products, $categories );
		}
		return $errors;
	}

	public static function role_applies( $rule ) {
		if ( empty( $rule['roles'] ) ) {
			return true;
		}
		$user  = wp_get_current_user();
		$roles = $user->exists() ? $user->roles : array( '__guest' );
		return (bool) array_intersect( $roles, $rule['roles'] );
	}

	private static function order_violations( $cart, $settings ) {
		$min_items = $settings['min_items'] ?? 0;
		$max_items = $settings['max_items'] ?? 0;
		$minimum   = (float) ( $settings['minimum'] ?? 0 );
		$maximum   = (float) ( $settings['maximum'] ?? 0 );
		$same_unit = get_woocommerce_currency() === ( $settings['currency'] ?? '' );
		if ( ! $min_items && ! $max_items && ( ! $same_unit || ( ! $minimum && ! $maximum ) ) ) {
			return array();
		}

		$items    = $cart->get_cart_contents_count();
		$subtotal = $cart->get_displayed_subtotal();
		$excluded = $settings['exclude_products'] ?? array();
		if ( $excluded ) {
			$include_tax = $cart->display_prices_including_tax();
			foreach ( $cart->get_cart() as $item ) {
				if ( in_array( $item['product_id'], $excluded, true ) || in_array( $item['variation_id'], $excluded, true ) ) {
					$items    -= $item['quantity'];
					$subtotal -= $item['line_subtotal'] + ( $include_tax ? $item['line_subtotal_tax'] : 0 );
				}
			}
		}

		$errors = array();
		if ( $min_items && $items < $min_items ) {
			/* translators: 1: Minimum item count. 2: Current eligible item count. */
			$errors['dlol_minimum_items'] = sprintf( __( 'Add products to meet the order minimum of %1$s items. Your cart has %2$s items that count.', 'devlab-order-limits' ), number_format_i18n( $min_items ), wc_format_localized_decimal( max( 0, $items ) ) );
		}
		if ( $max_items && $items > $max_items ) {
			/* translators: 1: Maximum item count. 2: Current eligible item count. */
			$errors['dlol_maximum_items'] = sprintf( __( 'Reduce your cart to %1$s items or fewer. Your cart has %2$s items that count.', 'devlab-order-limits' ), number_format_i18n( $max_items ), wc_format_localized_decimal( $items ) );
		}
		if ( $same_unit && ( $minimum || $maximum ) ) {
			$subtotal   = round( wc_add_number_precision( max( 0, $subtotal ) ) );
			$min_amount = round( wc_add_number_precision( $minimum ) );
			$max_amount = round( wc_add_number_precision( $maximum ) );
			if ( $min_amount && $subtotal < $min_amount ) {
				/* translators: %s: Amount the shopper must add to the cart subtotal. */
				$errors['dlol_minimum_subtotal'] = sprintf( __( 'Add %s more in products to meet the order minimum.', 'devlab-order-limits' ), self::price_text( wc_remove_number_precision( $min_amount - $subtotal ) ) );
			}
			if ( $max_amount && $subtotal > $max_amount ) {
				/* translators: %s: Amount by which the cart subtotal exceeds the maximum. */
				$errors['dlol_maximum_subtotal'] = sprintf( __( 'Remove at least %s in products to meet the order maximum.', 'devlab-order-limits' ), self::price_text( wc_remove_number_precision( $subtotal - $max_amount ) ) );
			}
		}
		return $errors;
	}

	public static function matching_categories( $product_id, $categories ) {
		if ( ! $categories ) {
			return array();
		}
		return array_intersect_key( $categories, array_fill_keys( wc_get_product_cat_ids( $product_id ), true ) );
	}

	private static function quantity_violations( $cart, $products, $categories ) {
		$product_quantities  = array();
		$category_quantities = array();
		$matched_categories  = array();

		foreach ( $cart->get_cart() as $item ) {
			$product_id = $item['product_id'];
			$quantity   = $item['quantity'];
			foreach ( array( $product_id, $item['variation_id'] ) as $id ) {
				if ( isset( $products[ $id ] ) ) {
					$product_quantities[ $id ] = ( $product_quantities[ $id ] ?? 0 ) + $quantity;
				}
			}

			if ( ! isset( $matched_categories[ $product_id ] ) ) {
				$matched_categories[ $product_id ] = self::matching_categories( $product_id, $categories );
			}
			foreach ( array_keys( $matched_categories[ $product_id ] ) as $id ) {
				$category_quantities[ $id ] = ( $category_quantities[ $id ] ?? 0 ) + $quantity;
			}
		}
		$errors = array();
		foreach ( $product_quantities as $id => $quantity ) {
			$errors += self::rule_violations( $products[ $id ], $quantity, $id, false );
		}
		foreach ( $category_quantities as $id => $quantity ) {
			$errors += self::rule_violations( $categories[ $id ], $quantity, $id, true );
		}
		return $errors;
	}

	private static function rule_violations( $rule, $quantity, $id, $is_category ) {
		$minimum      = $rule['minimum'] ?? 0;
		$maximum      = $rule['maximum'];
		$pack         = $rule['pack'];
		$below_min    = $minimum && $quantity < $minimum;
		$over_maximum = $maximum && $quantity > $maximum;
		$breaks_pack  = $pack && abs( $quantity - round( $quantity / $pack ) * $pack ) > 0.000001;
		if ( ! $below_min && ! $over_maximum && ! $breaks_pack ) {
			return array();
		}

		if ( $is_category ) {
			$term = get_term( $id, 'product_cat' );
			if ( ! $term instanceof WP_Term ) {
				return array();
			}
			/* translators: %s: Product category name. */
			$label = sprintf( __( 'products in “%s”', 'devlab-order-limits' ), wp_strip_all_tags( $term->name ) );
		} else {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				return array();
			}
			/* translators: %s: Product or variation name. */
			$label = sprintf( _x( '“%s”', 'shopper-facing product name', 'devlab-order-limits' ), wp_strip_all_tags( $product->get_name() ) );
		}

		$errors = array();
		$prefix = $is_category ? 'dlol_category_' : 'dlol_';
		if ( $below_min ) {
			$first_valid                          = $pack ? (int) ceil( $minimum / $pack ) * $pack : $minimum;
			$errors[ $prefix . 'minimum_' . $id ] = sprintf(
				/* translators: 1: Product name or category scope. 2: Minimum number of units. 3: Number of units in the cart. */
				__( 'Buy at least %2$s of %1$s per order, or remove the matching items. Your cart contains %3$s.', 'devlab-order-limits' ),
				$label,
				number_format_i18n( $first_valid ),
				wc_format_localized_decimal( $quantity )
			);
		}
		if ( $over_maximum ) {
			$errors[ $prefix . 'maximum_' . $id ] = sprintf(
				/* translators: 1: Product name or category scope. 2: Maximum number of units. 3: Number of units in the cart. */
				__( 'You can buy up to %2$s of %1$s per order. Your cart contains %3$s.', 'devlab-order-limits' ),
				$label,
				number_format_i18n( $maximum ),
				wc_format_localized_decimal( $quantity )
			);
		}
		if ( $breaks_pack ) {
			$suggested = (int) ceil( max( $minimum, $quantity ) / $pack ) * $pack;
			if ( $maximum && $suggested > $maximum ) {
				$suggested = intdiv( $maximum, $pack ) * $pack;
			}
			$errors[ $prefix . 'pack_' . $id ] = sprintf(
				/* translators: 1: Product name or category scope. 2: Pack size. 3: Suggested valid quantity. */
				__( 'The quantity for %1$s must be a multiple of %2$s. Set the total to %3$s, or remove the matching items.', 'devlab-order-limits' ),
				$label,
				number_format_i18n( $pack ),
				number_format_i18n( $suggested )
			);
		}
		return $errors;
	}

	private static function price_text( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}
}
