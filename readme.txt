=== ForgeHub Minimum/Maximum Order Rules ===
Contributors: wpforgehub
Tags: woocommerce, minimum order, maximum order, cart rules, hpos
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set HPOS-compatible WooCommerce minimum/maximum order rules, plus Pro product, category, and role limits with dynamic cart progress notices.

== Description ==

**ForgeHub Minimum/Maximum Order Rules** protects your store margins and increases average order value (AOV) by enforcing clean, HPOS-compatible minimum and maximum order rules in WooCommerce—without bloated scripts or complex setup.

### Key Features (Free Version)
* **Global Minimum & Maximum Order Amount**: Enforce a store-wide minimum order subtotal (or cart total) and optional maximum cap via `woocommerce_check_cart_items` and `woocommerce_checkout_process`.
* **Customizable Cart & Checkout Warnings**: Tailor the exact notice text using dynamic placeholders: `{min_amount}`, `{max_amount}`, `{current_amount}`, and `{remaining_amount}`.
* **Calculation Basis Control**: Choose whether rules evaluate against cart subtotal (before shipping/tax) or full cart total.
* **Optional Checkout Button Guard**: Optionally hide or disable the Proceed to Checkout button until the minimum order requirement is met.
* **100% HPOS Compatible**: Officially declares WooCommerce High-Performance Order Storage (`custom_order_tables`) compatibility.

### Pro Features (Separate Commercial Plugin)
Need wholesale tiers, per-product quantity limits, or conversion-boosting progress bars? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/min-max-order/) and is not bundled in this free plugin:
* **Product-Level Min/Max Rules**: Define minimum/maximum quantity and spend rules for specific WooCommerce products.
* **Category-Level Min/Max Rules**: Enforce minimum/maximum item counts or spend totals across any WooCommerce product category.
* **User Role-Based Overrides**: Set tailored minimum/maximum order amounts and item quantities per role (e.g., `wholesale_customer`, `customer`, `guest`).
* **Dynamic Missing-Amount Cart Banner**: Displays an accessible WCAG 2.1 AA progress bar and live remaining-amount prompt on Cart and Checkout pages to nudge higher AOV.

== Installation ==

1. Ensure WooCommerce is installed and active.
2. Upload the `forgehub-min-max-order` folder to `/wp-content/plugins/` and activate it.
3. Open **Settings > Min/Max Order Rules** to set your global minimum order amount and customize cart notices.

== Frequently Asked Questions ==

= Is this plugin compatible with WooCommerce HPOS? =
Yes. It declares full `custom_order_tables` (HPOS) compatibility and uses standard WooCommerce Cart/Checkout hooks.

= Can I show customers how much more they need to spend? =
Yes. Use `{remaining_amount}` in your Free error notice, or enable the Pro Dynamic Cart Progress Banner to show a live progress bar with the exact remaining amount on Cart and Checkout pages.

= Does it affect shipping or tax calculations? =
You can choose between **Cart Subtotal (excluding shipping)** or **Cart Total (including tax & shipping)** right in the settings screen.

= Does it work for wholesale user roles? =
In Pro, you can create dedicated role-based overrides for any WordPress/WooCommerce user role (including `guest` and custom wholesale roles).

== Screenshots ==

1. ForgeHub Minimum/Maximum Order Rules settings dashboard with global min/max amount controls, calculation basis selector, customizable notice placeholders, and Pro rule builders.

== Changelog ==

= 1.0.0 =
* Initial stable release with HPOS-compatible `woocommerce_check_cart_items` global minimum/maximum order enforcement, dynamic placeholders, checkout button guard, and Pro product/category/role rules + dynamic missing-amount cart progress banner.
