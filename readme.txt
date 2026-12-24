=== DevLab Order Limits for WooCommerce ===
Contributors: lucky2077
Tags: woocommerce, minimum order, quantity limits, pack size, checkout
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set minimum and maximum quantities, sell in packs, and require a minimum cart subtotal with WooCommerce.

== Description ==

Add purchase rules in WooCommerce > Order Limits. Shoppers can adjust their carts and see what to change before they place an order.

* Require a minimum merchandise subtotal before coupons, shipping, and fees. Include tax when the cart displays prices including tax.
* Set minimum and maximum quantities for products, variations, and categories.
* Sell in pack multiples and show the limits next to the product's Add to Cart form.
* Start supported product and variation selectors at a valid quantity. Direct limits respect WooCommerce stock and sold-individually settings.
* Set minimum and maximum order item counts and a maximum subtotal. Exclude specific products from order-wide limits.
* Apply order-wide, product, or category rules to selected shopper roles, including guests.

Variable product rules count all variations together. Category rules count all matching cart items together, including items in subcategories. Every applicable product, variation, and category rule must be met.

The product page quantity selector uses direct rules where they apply to an individual product or variation. The cart still checks shared category limits, totals across variations, and items added from other surfaces.

Requires WooCommerce 9.9 or later. Supports the WooCommerce Cart and Checkout blocks and classic cart and checkout shortcodes.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate DevLab Order Limits for WooCommerce.
3. Go to WooCommerce > Order Limits, enter a subtotal minimum or add product or category rules, and save.
4. Try an invalid cart and adjust it until checkout can continue.

Deactivating the plugin preserves the settings. Deleting it removes the saved limits for that site.

== Frequently Asked Questions ==

= What happens if a shopper pays in another currency? =

Product limits still apply. The subtotal minimum applies in the currency in which the merchant saved it.

= Can shoppers add a quantity that breaks a rule? =

Yes. Shoppers can build and edit the cart. If a rule is unmet, the cart shows the problem and checkout cannot place the order until the shopper fixes it.

== Screenshots ==

1. Set order-wide limits and add product and category rules in WooCommerce > Order Limits.
2. Show the minimum, maximum, and pack size next to the Add to Cart button.
3. Tell shoppers what to change in the cart before they can check out.

== Changelog ==

= 0.3.2 =
* Restore the original quantity controls when a variation is cleared and use the plugin version for the notice script.
* Improve subtotal help, rule button labels, and the plugin description.

= 0.3.1 =
* Validate order-limit form values before reusing them and preserve saved limits when a submission is malformed.

= 0.3.0 =
* Guide product quantities using direct minimums, caps, and pack sizes.
* Add order-wide item counts, a maximum subtotal, product exclusions, and shopper-role targeting.
* Add the Settings link and descriptive Remove buttons. Keep previously saved, unavailable selections inactive while other settings are edited.

= 0.2.1 =
* Compare the minimum against the subtotal shoppers see, including tax on tax-inclusive carts.
* Declare compatibility with WooCommerce High-Performance Order Storage.

= 0.2.0 =
* Add a minimum quantity to product and variation rules.
* Show purchase limits on product pages and update the notice when a shopper selects a variation.
* Add category-wide minimums, maximums, and pack sizes, including products in subcategories.

= 0.1.0 =
* Add a minimum cart subtotal, product and variation quantity caps, and pack sizes.
