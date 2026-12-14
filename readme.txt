=== TeakDrops for WooCommerce ===
Contributors: teakdrops
Tags: woocommerce, dropshipping, furniture, product sync, order fulfillment
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell the TeakDrops outdoor furniture catalog in WooCommerce. Products, stock and orders sync with TeakDrops. Needs a TeakDrops API Key.

== Description ==

**This plugin connects to the TeakDrops service and needs a paid TeakDrops API Key.** You can buy an API Key at [teakdrops.com](https://teakdrops.com/teakdrops-woocommerce-plugin-license/). Without an API Key, only the features listed under "Works without an API Key" below are available.

TeakDrops is a dropshipping program for outdoor teak furniture. This plugin is for WooCommerce store owners who are TeakDrops retailers. It lets you list TeakDrops products in your own store and have TeakDrops ship your customers' orders.

= Needs a TeakDrops API Key =

These features load data from, or send data to, the TeakDrops service:

* **Catalog sync.** TeakDrops creates and updates the products you choose in your WooCommerce store, along with categories, tags, attributes, prices, stock levels and product images.
* **Products to Sync / categories.** Browse the TeakDrops catalog and choose which products or categories to sell.
* **Sync settings.** Choose which product fields, categories, tags and attributes TeakDrops keeps up to date.
* **Order forwarding.** When an order with TeakDrops products is paid (status Processing), it is sent to TeakDrops for fulfillment. You can also resend an order from the order screen.
* **Orders page.** See each forwarded order's TeakDrops status, tracking and any import error.
* **Tracking.** Tracking numbers from TeakDrops are added to the order and shown to the customer on their order page and in the completed-order email.
* **Order notification email.** Choose where TeakDrops sends order emails.

= Works without an API Key =

These features use only data already in your WordPress site:

* **Reports.** Download a CSV of your WooCommerce orders and their TeakDrops line items for any date range.
* **Help.** Setup and usage documentation.
* **Storefront blocks and shortcodes.** Availability, Specs, Materials, Features and Technical sections for product pages. They show details stored on synced TeakDrops products and need no connection to display.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate TeakDrops for WooCommerce from **Plugins → Add New**, or upload the plugin folder to `/wp-content/plugins/`.
3. Buy a TeakDrops API Key if you don't have one yet.
4. Go to **TeakDrops → Connection**, paste your API Key and click **Connect**.
5. Wait for TeakDrops to approve your store, then click **Grant WooCommerce API access** on the Connection page and approve the WooCommerce access screen. This lets TeakDrops write products and stock to your store and read orders it needs to fulfill.
6. Follow the setup guide on **TeakDrops → Dashboard**: sync categories, tags and attributes, then pick the products or categories you want on **Products to Sync**.
7. Run a product sync from **Sync Products**. Product images download in the background.
8. Add the TeakDrops blocks or shortcodes to your product template if you want the extra product sections.

From then on, paid orders containing TeakDrops products are forwarded automatically, and tracking appears on the order when TeakDrops ships.

== Frequently Asked Questions ==

= Do I need a TeakDrops API Key? =

Yes, for catalog sync, order forwarding and tracking. Those features run on the TeakDrops service. Reports, Help and the storefront blocks work without one.

= Where do I get an API Key? =

From [teakdrops.com](https://teakdrops.com/teakdrops-woocommerce-plugin-license/). The key is emailed to you after purchase.

= Which orders are sent to TeakDrops? =

Only paid orders (status Processing) that contain TeakDrops products. Only the TeakDrops items in those orders are fulfilled.

= What happens when I deactivate or delete the plugin? =

Deactivating tells TeakDrops to pause syncing for your store. Your settings are kept, so reactivating and reconnecting picks up where you left off. Deleting the plugin also revokes the WooCommerce API keys it created and removes its settings. Products already imported stay in your store.

= I moved or copied my site. Why is syncing paused? =

If the site address changes, TeakDrops pauses syncing and order forwarding so a staging copy can't send duplicate orders. Confirm or reset the connection on **TeakDrops → Connection**.

== Screenshots ==

1. The TeakDrops dashboard: product counts, connection and API Key status, and sync history.
2. Sync Products: sync the whole catalog or one SKU, and choose which fields overwrite existing products.
3. TeakDrops products in a WooCommerce shop.

== External services ==

This plugin connects to the following external services.

= TeakDrops API =

The TeakDrops API (https://api.teakdrops.com) runs catalog sync, order fulfillment and licensing. The plugin sends requests to it only after you start connecting your store. Every request after the first connection is signed with a secret unique to your site and includes your TeakDrops site ID.

What is sent, and when:

* **When you connect or reconnect** (TeakDrops → Connection): your API Key, home URL, site URL, REST API URL, admin email address, site name, store currency, and WordPress, WooCommerce and plugin version numbers. TeakDrops then calls your site's REST API once to verify the address.
* **When you grant WooCommerce API access:** WooCommerce's own authorization screen sends TeakDrops a WooCommerce REST API key for your store. TeakDrops uses it to create and update products, categories, tags, attributes, stock and images, to register a WooCommerce webhook for paid orders, and to add tracking to orders.
* **When you open TeakDrops admin pages:** your site ID only, to load the connection status, catalog, categories, sync settings and forwarded orders. Connection status is refreshed at most once a minute while you are on TeakDrops screens.
* **When you save settings:** the categories or products you selected, your sync field choices, and the order notification email address you enter.
* **When an order with TeakDrops products is paid** (status Processing): WooCommerce sends the order to TeakDrops through the webhook above. This includes the order number, items, billing and shipping name, address, email and phone. "Resend to TeakDrops" on an order sends that order's ID, and TeakDrops reads the order through the WooCommerce REST API.
* **When you disconnect, deactivate, reset or delete the plugin:** a notice telling TeakDrops to pause or forget the store.

In the admin, product thumbnails on the Products to Sync page load from the image URLs the TeakDrops API returns (see below).

TeakDrops [Terms of Use](https://teakdrops.com/terms-of-use/) and [Privacy Policy](https://teakdrops.com/privacy-policy/).

= Catalog images (Google Firebase Storage) =

TeakDrops product images are stored in Google Firebase Storage (firebasestorage.googleapis.com and storage.googleapis.com). After a product sync, the plugin downloads each product image from the URL TeakDrops provides and adds it to your Media Library, in the background through WooCommerce's Action Scheduler. These are plain file downloads: no store or customer data is sent, but Google receives your server's IP address and the request headers, as with any web request. Thumbnails on the Products to Sync admin page also load from these URLs in your browser.

Google [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy) and [Firebase Terms](https://firebase.google.com/terms).

== Changelog ==

= 0.2.2 =
* "Teak Drops" -> "TeakDrops"

= 0.2.1 =
* Reports and Help are always available, with or without a TeakDrops connection.
* Pages that need the TeakDrops service now show a connect prompt instead of being hidden.
* Admin notices appear only on TeakDrops screens and can be dismissed.
* All scripts and styles are loaded through the WordPress enqueue system.
* Readme: full description, setup steps, FAQ and external services.

= 0.2.0 =
* Product, inventory and order sync; storefront product details blocks; admin dashboard, reports and help pages.

= 0.1.0 =
* Initial scaffold.
