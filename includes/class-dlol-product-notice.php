<?php
/**
 * Product page purchase limits.
 *
 * @package DevLab_Order_Limits
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DLOL_Product_Notice {
	public static function init() {
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'render' ) );
		add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'quantity_input' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_input' ), 20, 3 );
	}

	public static function quantity_input( $args, $product ) {
		if ( ! is_product() || ! $product instanceof WC_Product ) {
			return $args;
		}
		$limits = self::quantity_limits( $product, $args['min_value'], $args['max_value'], $args['step'] );
		if ( $limits ) {
			$args['min_value']   = $limits['min'];
			$args['max_value']   = $limits['max'];
			$args['step']        = $limits['step'];
			$value               = $args['input_value'] ?? null;
			$args['input_value'] = is_numeric( $value ) && $value >= $limits['min'] && ( '' === $limits['max'] || $value <= $limits['max'] )
				&& 0.0 === fmod( $value, $limits['step'] ) ? $value : $limits['min'];
		}
		return $args;
	}

	public static function variation_input( $data, $variable_product, $variation ) {
		$limits = self::quantity_limits( $variation, $data['min_qty'], $data['max_qty'], self::purchase_step( $variation ) );
		if ( $limits ) {
			$data['min_qty'] = $limits['min'];
			$data['max_qty'] = $limits['max'];
		}
		return $data;
	}

	private static function purchase_step( $product ) {
		return method_exists( $product, 'get_purchase_quantity_step' ) ? $product->get_purchase_quantity_step() : 1;
	}

	private static function quantity_limits( $product, $min, $max, $step ) {
		if ( ! $product->is_type( array( 'simple', 'variation' ) ) || $product->is_sold_individually() || 1.0 !== (float) $step ) {
			return array();
		}
		$settings = get_option( DLOL_Validation::OPTION, array() );
		$rule     = $settings['products'][ $product->get_id() ] ?? array();
		if ( ! $rule || ! DLOL_Validation::role_applies( $rule ) ) {
			return array();
		}

		$step    = max( 1, $rule['pack'] );
		$in_cart = 0;
		$cart    = WC()->cart;
		if ( $cart ) {
			foreach ( $cart->get_cart() as $item ) {
				$item_id = $product->is_type( 'variation' ) ? $item['variation_id'] : $item['product_id'];
				if ( $product->get_id() === (int) $item_id ) {
					$in_cart += $item['quantity'];
				}
			}
			if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
				$stock_id  = $product->get_stock_managed_by_id();
				$remaining = $product->get_stock_quantity() - ( $cart->get_cart_item_quantities()[ $stock_id ] ?? 0 );
				if ( $remaining <= 0 ) {
					return array();
				}
				$max = $max > 0 ? min( $max, $remaining ) : $remaining;
			}
		}
		// The block quantity selector uses multiples from zero. A partial pack can be repaired in the cart.
		if ( 0.0 !== fmod( $in_cart, $step ) ) {
			return array();
		}
		$min = (int) ceil( max( $min, ( $rule['minimum'] ?? 0 ) - $in_cart, 1 ) / $step ) * $step;
		if ( $rule['maximum'] > 0 ) {
			$remaining = $rule['maximum'] - $in_cart;
			if ( $remaining <= 0 ) {
				return array();
			}
			$max = $max > 0 ? min( $max, $remaining ) : $remaining;
		}
		if ( $max > 0 && floor( $max / $step ) * $step < $min ) {
			return array();
		}
		return array(
			'min'  => $min,
			'max'  => $max > 0 ? (int) floor( $max / $step ) * $step : '',
			'step' => $step,
		);
	}

	public static function render() {
		global $product;

		if ( ! is_product() || ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}

		$settings     = get_option( DLOL_Validation::OPTION, array() );
		$rules        = array_filter( $settings['products'] ?? array(), array( 'DLOL_Validation', 'role_applies' ) );
		$product_id   = $product->get_id();
		$product_rule = $rules[ $product_id ] ?? array();
		$categories   = array_filter( DLOL_Validation::matching_categories( $product_id, $settings['categories'] ?? array() ), array( 'DLOL_Validation', 'role_applies' ) );
		$variations   = array();
		if ( $rules && $product->is_type( 'variable' ) ) {
			$variations = array_intersect_key( $rules, array_fill_keys( $product->get_visible_children(), true ) );
		}
		if ( ! $product_rule && ! $categories && ! $variations ) {
			return;
		}

		if ( $variations ) {
			$plugin_file = dirname( __DIR__ ) . '/devlab-order-limits.php';
			$headers     = get_file_data( $plugin_file, array( 'version' => 'Version' ) );
			wp_enqueue_script( 'dlol-product-notice', plugins_url( 'assets/product-notice.js', $plugin_file ), array(), $headers['version'], true );
		}
		?>
		<div class="dlol-product-notice" data-dlol-product="<?php echo esc_attr( $product_id ); ?>" aria-live="polite" <?php echo ! $product_rule && ! $categories ? 'hidden' : ''; ?>>
			<?php if ( $product_rule ) : ?>
				<p><?php echo esc_html( self::summary( $product_rule ) ); ?></p>
			<?php endif; ?>
			<?php foreach ( $categories as $id => $rule ) : ?>
				<?php
				$category = get_term( $id, 'product_cat' );
				if ( $category instanceof WP_Term ) {
					/* translators: 1: Category name. 2: Summary of the category's order limits. */
					$description = sprintf( __( 'Combined across “%1$s” products: %2$s', 'devlab-order-limits' ), $category->name, self::summary( $rule ) );
					echo '<p>' . esc_html( $description ) . '</p>';
				}
				?>
			<?php endforeach; ?>
			<?php foreach ( $variations as $id => $rule ) : ?>
				<?php
				$variation = wc_get_product( $id );
				$limits    = $variation ? self::quantity_limits( $variation, $variation->get_min_purchase_quantity(), $variation->get_max_purchase_quantity(), self::purchase_step( $variation ) ) : array();
				?>
				<p data-dlol-variation="<?php echo esc_attr( $id ); ?>" data-dlol-step="<?php echo esc_attr( $limits['step'] ?? '' ); ?>" hidden>
					<?php
					/* translators: %s: Summary of the selected variation's order limits. */
					echo esc_html( sprintf( __( 'Selected variation: %s', 'devlab-order-limits' ), self::summary( $rule ) ) );
					?>
				</p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function summary( $rule ) {
		$parts = array();
		if ( ! empty( $rule['minimum'] ) ) {
			$step = max( 1, $rule['pack'] );
			/* translators: %s: Minimum quantity. */
			$parts[] = sprintf( __( 'Buy at least %s per order.', 'devlab-order-limits' ), number_format_i18n( ceil( $rule['minimum'] / $step ) * $step ) );
		}
		if ( $rule['maximum'] ) {
			/* translators: %s: Maximum quantity. */
			$parts[] = sprintf( __( 'Limit of %s per order.', 'devlab-order-limits' ), number_format_i18n( $rule['maximum'] ) );
		}
		if ( $rule['pack'] ) {
			/* translators: %s: Pack size. */
			$parts[] = sprintf( __( 'Sold in multiples of %s.', 'devlab-order-limits' ), number_format_i18n( $rule['pack'] ) );
		}
		return implode( ' ', $parts );
	}
}
