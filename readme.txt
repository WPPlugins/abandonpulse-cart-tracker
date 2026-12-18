=== AbandonPulse – Abandoned Cart Tracker ===
Contributors: commerceforge
Tags: woocommerce, abandoned cart, cart tracking, ecommerce, analytics
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which carts your shoppers abandon, who they were and how much revenue is left behind.

== Description ==

AbandonPulse saves a shopper's cart as soon as they type their email address at checkout. If they leave without buying, the cart shows up on your dashboard as abandoned, with the products, the total and how long it has been idle. If they come back and buy on their own, it is marked as purchased.

**What you get**

* A dashboard with carts abandoned, how many were bought later on their own, and the revenue still on the table (last 7, 30 or 90 days)
* A searchable, filterable list of carts with email, items, total, status and idle time
* Works with the classic checkout and the block-based checkout
* You choose when a cart counts as abandoned (5 minutes to 24 hours of inactivity)
* Consent options: a notice under the email field, or a required tick box for strict opt-in
* WordPress privacy tools: personal data export and erase, plus suggested privacy policy text
* Automatic deletion of old carts (30 to 365 days); compatible with WooCommerce HPOS

**Want to win those carts back?**

AbandonPulse Gold is a separate, paid edition that emails shoppers who leave a cart behind: a timed three-email sequence with large product photos, a one-click link back to a rebuilt cart, one-click unsubscribe and recovery tracking. This free plugin does not send any email.

**How it works**

1. A cart is stored only after the shopper's email address is known.
2. If the cart is idle for the time you choose (default 60 minutes), it counts as abandoned.
3. If an order is placed, the cart is marked as purchased.

== Privacy ==

AbandonPulse stores the email address a shopper types at checkout, their first name (if known), and the contents of their cart in your own WordPress database, so you can see which orders were not completed. Entries are deleted automatically after the retention period you choose (default 90 days). The plugin adds suggested text to your privacy policy and supports the WordPress personal data export and erase tools. This plugin does not send data to any external service and does not send email.

== Installation ==

1. Upload the plugin and activate it. WooCommerce must be active.
2. Go to WooCommerce > Cart recovery settings and choose when a cart counts as abandoned and how you want to handle consent.
3. Watch results under WooCommerce > AbandonPulse.

== Screenshots ==

1. The dashboard: carts abandoned, carts bought later, revenue still on the table, and the cart list with status and idle time.
2. The settings page: abandon timing, consent options and data retention.

== Frequently Asked Questions ==

= Does the free plugin email my shoppers? =

No. The free plugin only tracks and reports abandoned carts. Sending recovery emails is part of AbandonPulse Gold.

= Does it store carts for shoppers who never enter an email? =

No. Nothing is stored until an email address is entered at checkout or the shopper is logged in.

= Do I need consent? =

That depends on where you sell. The default shows a notice under the email field. Choose "tick box" in the settings for strict opt-in. You are responsible for choosing the setting that fits your local laws.

= Where is data stored? =

In tables in your own WordPress database. Nothing is sent to external services by this plugin.

== Credits ==

The fonts Cormorant Garamond and Montserrat are bundled locally in assets/fonts under the SIL Open Font License 1.1 (licence files included).

== Changelog ==

= 1.2.1 =
* Text domain updated to match the plugin directory name.

= 1.2.0 =
* The free edition now tracks and reports abandoned carts only. Recovery emails are part of AbandonPulse Gold.
* New dashboard cards: carts bought later on their own and revenue still on the table.

= 1.1.1 =
* Code tidy-up for the WordPress.org review.

= 1.0.0 =
* First release.
