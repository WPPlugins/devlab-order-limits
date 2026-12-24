<?php
/**
 * The WooCommerce Order Limits settings screen.
 *
 * @package DevLab_Order_Limits
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DLOL_Admin {
	private const PAGE       = 'devlab-order-limits';
	private const CAPABILITY = 'manage_woocommerce';

	private static $submitted = null;

	public static function settings_link( $links ) {
		if ( current_user_can( self::CAPABILITY ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'devlab-order-limits' ) . '</a>' );
		}
		return $links;
	}

	public static function register_page() {
		$screen = add_submenu_page(
			'woocommerce',
			__( 'Order Limits', 'devlab-order-limits' ),
			__( 'Order Limits', 'devlab-order-limits' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
		if ( $screen ) {
			add_action( 'load-' . $screen, array( __CLASS__, 'load' ) );
		}
	}

	public static function load() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		if ( ! isset( $_POST['dlol_save'] ) ) {
			return;
		}

		check_admin_referer( 'dlol_save', 'dlol_nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		if ( ! isset( $_POST['dlol_complete'] ) || '3' !== sanitize_key( wp_unslash( $_POST['dlol_complete'] ) ) ) {
			add_settings_error( self::PAGE, 'dlol_incomplete', __( 'The form was incomplete. Your saved rules are still active.', 'devlab-order-limits' ) );
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the fields below are read, validated, and normalized before use.
		$input = wp_unslash( $_POST );
		if ( ! self::valid_form_shape( $input ) ) {
			add_settings_error( self::PAGE, 'dlol_incomplete', __( 'The form was incomplete. Your saved rules are still active.', 'devlab-order-limits' ) );
			return;
		}

		$previous   = get_option( DLOL_Validation::OPTION, array() );
		$minimum    = self::validated_subtotal( trim( $input['dlol_minimum'] ?? '' ), 'minimum' );
		$maximum    = self::validated_subtotal( trim( $input['dlol_maximum'] ?? '' ), 'maximum' );
		$min_items  = self::positive_integer( trim( $input['dlol_min_items'] ?? '' ) );
		$max_items  = self::positive_integer( trim( $input['dlol_max_items'] ?? '' ) );
		$roles      = self::role_ids( $input['dlol_roles'] ?? array() );
		$excluded   = array_map( array( __CLASS__, 'positive_integer' ), $input['dlol_exclude_products'] ?? array() );
		$currency   = '1' === ( $input['dlol_use_current_currency'] ?? '' ) ? get_option( 'woocommerce_currency' ) : self::saved_currency( $previous );
		$products   = self::normalize_rows( $input['dlol_products'] ?? array() );
		$categories = self::normalize_rows( $input['dlol_categories'] ?? array() );

		if ( in_array( false, $excluded, true ) || in_array( 0, $excluded, true ) ) {
			add_settings_error( self::PAGE, 'dlol_invalid_exclusion', __( 'Choose valid products or variations to exclude from order-wide limits.', 'devlab-order-limits' ) );
		}
		$excluded        = array_values( array_unique( array_filter( $excluded ) ) );
		self::$submitted = array(
			'minimum'          => wc_format_localized_price( $minimum ),
			'maximum'          => wc_format_localized_price( $maximum ),
			'min_items'        => $min_items ? $min_items : '',
			'max_items'        => $max_items ? $max_items : '',
			'roles'            => $roles,
			'exclude_products' => $excluded,
			'products'         => $products,
			'categories'       => $categories,
		);
		$products        = self::validated_rules( $products, false, $previous['products'] ?? array() );
		$categories      = self::validated_rules( $categories, true, $previous['categories'] ?? array() );
		if ( false === $min_items || false === $max_items || ( $max_items && $min_items > $max_items ) ) {
			add_settings_error( self::PAGE, 'dlol_item_limits', __( 'Enter whole item counts and a maximum at least as large as the minimum.', 'devlab-order-limits' ) );
		}
		if ( '' !== $maximum && (float) $minimum > (float) $maximum ) {
			add_settings_error( self::PAGE, 'dlol_subtotal_limits', __( 'The maximum subtotal must be at least the minimum subtotal.', 'devlab-order-limits' ) );
		}
		if ( get_settings_errors( self::PAGE ) ) {
			return;
		}

		$settings = array(
			'minimum'          => $minimum,
			'maximum'          => $maximum,
			'min_items'        => $min_items,
			'max_items'        => $max_items,
			'roles'            => $roles,
			'exclude_products' => $excluded,
			'currency'         => $currency,
			'products'         => $products,
			'categories'       => $categories,
		);
		if ( ! update_option( DLOL_Validation::OPTION, $settings, false ) && get_option( DLOL_Validation::OPTION ) !== $settings ) {
			add_settings_error( self::PAGE, 'dlol_save_failed', __( 'The order limits could not be saved. Please try again.', 'devlab-order-limits' ) );
			return;
		}

		wp_safe_redirect( add_query_arg( 'dlol_updated', '1', self::url() ) );
		exit;
	}

	public static function enqueue() {
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_add_inline_script(
			'wc-enhanced-select',
			<<<'JS'
jQuery(function ($) {
	document.querySelectorAll('[data-dlol-rules]').forEach(function (group) {
		const rows = group.querySelector('tbody');
		const template = group.querySelector('template');
		const add = group.querySelector('[data-dlol-add]');
		let index = Number(rows.dataset.nextIndex);

		function renumber() {
			rows.querySelectorAll('.dlol-remove-rule').forEach(function (button, position) {
				button.setAttribute('aria-label', button.dataset.dlolRemoveLabel.replace('__row__', position + 1));
			});
		}

		add.addEventListener('click', function () {
			const row = template.content.cloneNode(true);
			const select = row.querySelector('select');
			row.querySelectorAll('[name]').forEach(function (input) {
				input.name = input.name.replace('__row__', index);
			});
			index++;
			rows.appendChild(row);
			renumber();
			$(document.body).trigger('wc-enhanced-select-init');
			$(select).selectWoo('open');
		});

		rows.addEventListener('click', function (event) {
			if (event.target.matches('.dlol-remove-rule')) {
				event.target.closest('tr').remove();
				renumber();
				add.focus();
			}
		});
	});
	$.ajaxPrefilter(function (options, original) {
		if (original.data && original.data.action === 'woocommerce_json_search_categories') {
			options.data += '&show_empty=true';
		}
	});
});
JS
		);
	}

	private static function valid_form_shape( $input ) {
		foreach ( array( 'dlol_minimum', 'dlol_maximum', 'dlol_min_items', 'dlol_max_items', 'dlol_use_current_currency' ) as $key ) {
			if ( isset( $input[ $key ] ) && ! is_string( $input[ $key ] ) ) {
				return false;
			}
		}
		if ( ! self::is_string_list( $input['dlol_roles'] ?? array() ) || ! self::is_string_list( $input['dlol_exclude_products'] ?? array() ) ) {
			return false;
		}
		foreach ( array( 'dlol_products', 'dlol_categories' ) as $key ) {
			$rows = $input[ $key ] ?? array();
			if ( ! is_array( $rows ) ) {
				return false;
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! self::is_string_list( $row['roles'] ?? array() ) || ! self::is_string_list( array_diff_key( $row, array( 'roles' => true ) ) ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private static function is_string_list( $values ) {
		return is_array( $values ) && count( array_filter( $values, 'is_string' ) ) === count( $values );
	}

	private static function normalize_rows( $rows ) {
		$result = array();
		foreach ( $rows as $row ) {
			$result[] = array(
				'target'  => self::positive_integer( $row['target'] ?? '' ),
				'minimum' => self::positive_integer( $row['minimum'] ?? '' ),
				'maximum' => self::positive_integer( $row['maximum'] ?? '' ),
				'pack'    => self::positive_integer( $row['pack'] ?? '' ),
				'roles'   => self::role_ids( $row['roles'] ?? array() ),
			);
		}
		return $result;
	}

	private static function validated_subtotal( $input, $type ) {
		if ( '' === $input ) {
			return '';
		}
		$value   = str_replace( wc_get_price_decimal_separator(), '.', $input );
		$parts   = explode( '.', $value, 2 );
		$decimal = $parts[1] ?? '';
		if ( ! preg_match( '/^\d+(?:\.\d+)?$/D', $value ) || ! is_finite( wc_add_number_precision( (float) $value ) ) || strlen( $decimal ) > wc_get_price_decimals() ) {
			$message = 'minimum' === $type
				? __( 'Enter a minimum subtotal using the decimal precision set in WooCommerce.', 'devlab-order-limits' )
				: __( 'Enter a maximum subtotal using the decimal precision set in WooCommerce.', 'devlab-order-limits' );
			add_settings_error( self::PAGE, 'dlol_invalid_' . $type, $message );
			return '';
		}
		return (float) $value > 0 ? wc_format_decimal( $value, wc_get_price_decimals() ) : '';
	}

	private static function validated_rules( $rows, $is_category, $previous ) {
		$rules = array();
		foreach ( $rows as $index => $row ) {
			if ( 0 === $row['target'] && 0 === $row['minimum'] && 0 === $row['maximum'] && 0 === $row['pack'] ) {
				continue;
			}

			$target  = $row['target'];
			$minimum = $row['minimum'];
			$maximum = $row['maximum'];
			$pack    = $row['pack'];
			$error   = '';
			if ( isset( $rules[ $target ] ) ) {
				$error = __( 'This selection already has a rule.', 'devlab-order-limits' );
			} elseif ( '' === self::target_label( $target, $is_category ) ) {
				if ( isset( $previous[ $target ] ) ) {
					$rules[ $target ] = $previous[ $target ];
					continue;
				}
				$error = $is_category ? __( 'Choose an available category.', 'devlab-order-limits' ) : __( 'Choose an available product or variation.', 'devlab-order-limits' );
			} elseif ( false === $minimum || false === $maximum || false === $pack || 1 === $pack || ( ! $minimum && ! $maximum && ! $pack ) ) {
				$error = __( 'Enter a positive whole number for a quantity limit or a pack size of at least two.', 'devlab-order-limits' );
			} elseif ( $maximum && $minimum > $maximum ) {
				$error = __( 'The maximum must be at least the minimum quantity.', 'devlab-order-limits' );
			} elseif ( $maximum && $pack && intdiv( $maximum, $pack ) * $pack < max( $minimum, $pack ) ) {
				$error = __( 'The minimum and maximum must allow at least one valid pack quantity.', 'devlab-order-limits' );
			}

			if ( $error ) {
				if ( $is_category ) {
					/* translators: 1: Category rule row number. 2: Explanation of what must be corrected. */
					$format = __( 'Category rule %1$d: %2$s', 'devlab-order-limits' );
				} else {
					/* translators: 1: Product rule row number. 2: Explanation of what must be corrected. */
					$format = __( 'Product rule %1$d: %2$s', 'devlab-order-limits' );
				}
				add_settings_error( self::PAGE, ( $is_category ? 'dlol_category_' : 'dlol_product_' ) . $index, sprintf( $format, $index + 1, $error ) );
				continue;
			}
			$rules[ $target ] = array(
				'minimum' => $minimum,
				'maximum' => $maximum,
				'pack'    => $pack,
				'roles'   => $row['roles'],
			);
		}
		return $rules;
	}

	private static function positive_integer( $value ) {
		return '' === $value ? 0 : filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	}

	private static function saved_currency( $settings ) {
		if ( empty( $settings['minimum'] ) && empty( $settings['maximum'] ) ) {
			return get_option( 'woocommerce_currency' );
		}
		return $settings['currency'] ?? get_option( 'woocommerce_currency' );
	}

	private static function role_ids( $values ) {
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $values ) ) ) );
	}

	private static function role_picker( $name, $label, $selected ) {
		$roles = array( '__guest' => __( 'Guest', 'devlab-order-limits' ) ) + wp_roles()->get_names();
		foreach ( array_diff( $selected, array_keys( $roles ) ) as $id ) {
			$roles[ $id ] = $id;
		}
		?>
		<select name="<?php echo esc_attr( $name ); ?>[]" class="wc-enhanced-select" multiple style="width: 100%;" aria-label="<?php echo esc_attr( $label ); ?>" data-placeholder="<?php esc_attr_e( 'All shoppers', 'devlab-order-limits' ); ?>">
			<?php foreach ( $roles as $id => $role ) : ?>
				<option value="<?php echo esc_attr( $id ); ?>" <?php selected( in_array( $id, $selected, true ) ); ?>><?php echo esc_html( translate_user_role( $role ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public static function render() {
		$settings = get_option( DLOL_Validation::OPTION, array() );
		$form     = self::$submitted ?? self::saved_form( $settings );
		$currency = self::saved_currency( $settings );
		$current  = get_option( 'woocommerce_currency' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation shown after redirecting from the nonce-verified save.
		if ( isset( $_GET['dlol_updated'] ) ) {
			add_settings_error( self::PAGE, 'dlol_saved', __( 'Order limits saved.', 'devlab-order-limits' ), 'success' );
		}
		if ( $current !== $currency ) {
			add_settings_error( self::PAGE, 'dlol_currency_changed', __( 'Subtotal limits are paused because the store currency changed. Review the amounts and select the current currency to enable them again.', 'devlab-order-limits' ), 'warning' );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Order Limits', 'devlab-order-limits' ); ?></h1>
			<?php settings_errors( self::PAGE ); ?>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<?php wp_nonce_field( 'dlol_save', 'dlol_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dlol_minimum"><?php esc_html_e( 'Minimum cart subtotal', 'devlab-order-limits' ); ?></label></th>
						<td>
							<input type="text" inputmode="decimal" style="width: 10em;" id="dlol_minimum" name="dlol_minimum" value="<?php echo esc_attr( $form['minimum'] ); ?>" aria-describedby="dlol_minimum_help"> <?php echo esc_html( $currency ); ?>
							<p id="dlol_minimum_help" class="description"><?php esc_html_e( 'Counts products before coupons, shipping, and fees. Tax follows the cart price display setting. Leave blank to disable the minimum.', 'devlab-order-limits' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dlol_maximum"><?php esc_html_e( 'Maximum cart subtotal', 'devlab-order-limits' ); ?></label></th>
						<td>
							<input type="text" inputmode="decimal" style="width: 10em;" id="dlol_maximum" name="dlol_maximum" value="<?php echo esc_attr( $form['maximum'] ); ?>" aria-describedby="dlol_maximum_help"> <?php echo esc_html( $currency ); ?>
							<p id="dlol_maximum_help" class="description"><?php esc_html_e( 'Counts products before coupons, shipping, and fees. Tax follows the cart price display setting. Leave blank to disable the maximum.', 'devlab-order-limits' ); ?></p>
						</td>
					</tr>
					<?php if ( $current !== $currency ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Subtotal currency', 'devlab-order-limits' ); ?></th>
							<td><label><input type="checkbox" name="dlol_use_current_currency" value="1">
							<?php
							/* translators: %s: Currency code. */
							echo esc_html( sprintf( __( 'Use the current store currency (%s) for these amounts', 'devlab-order-limits' ), $current ) );
							?>
							</label></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="dlol_min_items"><?php esc_html_e( 'Minimum items per order', 'devlab-order-limits' ); ?></label></th>
						<td><input type="number" min="1" step="1" class="small-text" id="dlol_min_items" name="dlol_min_items" value="<?php echo esc_attr( $form['min_items'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dlol_max_items"><?php esc_html_e( 'Maximum items per order', 'devlab-order-limits' ); ?></label></th>
						<td><input type="number" min="1" step="1" class="small-text" id="dlol_max_items" name="dlol_max_items" value="<?php echo esc_attr( $form['max_items'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclude from order-wide limits', 'devlab-order-limits' ); ?></th>
						<td>
							<select name="dlol_exclude_products[]" class="wc-product-search" multiple style="width: 100%; max-width: 32em;" data-action="woocommerce_json_search_products_and_variations" data-placeholder="<?php esc_attr_e( 'Search products', 'devlab-order-limits' ); ?>" aria-label="<?php esc_attr_e( 'Exclude from order-wide limits', 'devlab-order-limits' ); ?>">
								<?php foreach ( $form['exclude_products'] as $id ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( self::selection_label( $id, false ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Excluded items still follow their product and category rules. Selecting a variable product excludes all its variations from the order totals.', 'devlab-order-limits' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Roles for order-wide limits', 'devlab-order-limits' ); ?></th>
						<td><div style="max-width: 32em;"><?php self::role_picker( 'dlol_roles', __( 'Roles for order-wide limits', 'devlab-order-limits' ), $form['roles'] ); ?></div></td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Product rules', 'devlab-order-limits' ); ?></h2>
				<p><?php esc_html_e( 'A variable product rule counts all its variations together. A rule for one variation also applies when both rules match.', 'devlab-order-limits' ); ?></p>
				<?php self::render_rules( $form['products'], false ); ?>
				<h2><?php esc_html_e( 'Category rules', 'devlab-order-limits' ); ?></h2>
				<p><?php esc_html_e( 'Each category rule counts matching items together, including items from subcategories. All matching category, product, and variation rules apply.', 'devlab-order-limits' ); ?></p>
				<?php self::render_rules( $form['categories'], true ); ?>
				<input type="hidden" name="dlol_complete" value="3">
				<?php submit_button( __( 'Save order limits', 'devlab-order-limits' ), 'primary', 'dlol_save' ); ?>
			</form>
		</div>
		<?php
	}

	private static function saved_form( $settings ) {
		return array(
			'minimum'          => wc_format_localized_price( $settings['minimum'] ?? '' ),
			'maximum'          => wc_format_localized_price( $settings['maximum'] ?? '' ),
			'min_items'        => empty( $settings['min_items'] ) ? '' : $settings['min_items'],
			'max_items'        => empty( $settings['max_items'] ) ? '' : $settings['max_items'],
			'roles'            => $settings['roles'] ?? array(),
			'exclude_products' => $settings['exclude_products'] ?? array(),
			'products'         => self::saved_rows( $settings['products'] ?? array() ),
			'categories'       => self::saved_rows( $settings['categories'] ?? array() ),
		);
	}

	private static function saved_rows( $rules ) {
		$rows = array();
		foreach ( $rules as $id => $rule ) {
			$rows[] = array(
				'target'  => $id,
				'minimum' => empty( $rule['minimum'] ) ? '' : $rule['minimum'],
				'maximum' => empty( $rule['maximum'] ) ? '' : $rule['maximum'],
				'pack'    => empty( $rule['pack'] ) ? '' : $rule['pack'],
				'roles'   => $rule['roles'] ?? array(),
			);
		}
		return $rows;
	}

	private static function render_rules( $rows, $is_category ) {
		$label = $is_category ? __( 'Product category', 'devlab-order-limits' ) : __( 'Product or variation', 'devlab-order-limits' );
		$add   = $is_category ? __( 'Add category rule', 'devlab-order-limits' ) : __( 'Add product rule', 'devlab-order-limits' );
		?>
		<div data-dlol-rules>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col" style="width: 36%;"><?php echo esc_html( $label ); ?></th>
						<th scope="col"><?php esc_html_e( 'Minimum per order', 'devlab-order-limits' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Maximum per order', 'devlab-order-limits' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Pack size', 'devlab-order-limits' ); ?></th>
						<th scope="col" style="width: 23%;"><?php esc_html_e( 'Shopper roles', 'devlab-order-limits' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'devlab-order-limits' ); ?></span></th>
					</tr>
				</thead>
				<tbody data-next-index="<?php echo esc_attr( count( $rows ) ); ?>">
					<?php foreach ( $rows as $index => $row ) : ?>
						<?php self::render_row( $index, $row, $is_category, $label ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
			<template><?php self::render_row( '__row__', array(), $is_category, $label ); ?></template>
			<p><button type="button" class="button" data-dlol-add><?php echo esc_html( $add ); ?></button></p>
		</div>
		<?php
	}

	private static function render_row( $index, $row, $is_category, $label ) {
		$name        = ( $is_category ? 'dlol_categories' : 'dlol_products' ) . '[' . $index . ']';
		$id          = absint( $row['target'] ?? 0 );
		$class       = $is_category ? 'wc-category-search' : 'wc-product-search';
		$placeholder = $is_category ? __( 'Search categories', 'devlab-order-limits' ) : __( 'Search products', 'devlab-order-limits' );
		$number      = is_int( $index ) ? $index + 1 : $index;
		if ( $is_category ) {
			/* translators: %s: Category rule number in the settings table. */
			$remove_format = __( 'Remove category rule %s', 'devlab-order-limits' );
		} else {
			/* translators: %s: Product rule number in the settings table. */
			$remove_format = __( 'Remove product rule %s', 'devlab-order-limits' );
		}
		?>
		<tr>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[target]" class="<?php echo esc_attr( $class ); ?>" style="width: 100%;" data-allow_clear="true" data-placeholder="<?php echo esc_attr( $placeholder ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"
					<?php if ( $is_category ) : ?>
						data-return_id="true" data-minimum_input_length="1"
					<?php else : ?>
						data-action="woocommerce_json_search_products_and_variations"
					<?php endif; ?>
				>
					<option value=""></option>
					<?php if ( $id ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( self::selection_label( $id, $is_category ) ); ?></option>
					<?php endif; ?>
				</select>
				<?php if ( $id && '' === self::target_label( $id, $is_category ) ) : ?>
					<p class="description"><?php esc_html_e( 'This rule is inactive until its selection is restored or replaced.', 'devlab-order-limits' ); ?></p>
				<?php endif; ?>
			</td>
			<td><input type="number" class="small-text" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[minimum]" value="<?php echo esc_attr( empty( $row['minimum'] ) ? '' : $row['minimum'] ); ?>" aria-label="<?php esc_attr_e( 'Minimum per order', 'devlab-order-limits' ); ?>"></td>
			<td><input type="number" class="small-text" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[maximum]" value="<?php echo esc_attr( empty( $row['maximum'] ) ? '' : $row['maximum'] ); ?>" aria-label="<?php esc_attr_e( 'Maximum per order', 'devlab-order-limits' ); ?>"></td>
			<td><input type="number" class="small-text" min="2" step="1" name="<?php echo esc_attr( $name ); ?>[pack]" value="<?php echo esc_attr( empty( $row['pack'] ) ? '' : $row['pack'] ); ?>" aria-label="<?php esc_attr_e( 'Pack size', 'devlab-order-limits' ); ?>"></td>
			<td><?php self::role_picker( $name . '[roles]', __( 'Shopper roles', 'devlab-order-limits' ), $row['roles'] ?? array() ); ?></td>
			<td><button type="button" class="button-link-delete dlol-remove-rule" data-dlol-remove-label="<?php echo esc_attr( sprintf( $remove_format, '__row__' ) ); ?>" aria-label="<?php echo esc_attr( sprintf( $remove_format, $number ) ); ?>"><?php esc_html_e( 'Remove', 'devlab-order-limits' ); ?></button></td>
		</tr>
		<?php
	}

	private static function selection_label( $id, $is_category ) {
		$label = self::target_label( $id, $is_category );
		if ( '' !== $label ) {
			return $label;
		}
		/* translators: %d: Unavailable WooCommerce product or category ID. */
		return sprintf( __( 'Unavailable selection #%d', 'devlab-order-limits' ), $id );
	}

	private static function target_label( $id, $is_category ) {
		if ( ! $id ) {
			return '';
		}
		if ( $is_category ) {
			$category = get_term( $id, 'product_cat' );
			return $category instanceof WP_Term ? $category->name : '';
		}
		$product = wc_get_product( $id );
		return $product && 'trash' !== $product->get_status() ? wp_strip_all_tags( $product->get_formatted_name() ) : '';
	}

	private static function url() {
		return add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) );
	}
}
