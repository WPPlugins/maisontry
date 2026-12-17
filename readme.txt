=== MaisonTry ===
Contributors: moazhaider8
Tags: virtual try on, fitting room, woocommerce, fashion, clothing
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let shoppers see your clothes on themselves before they buy. Adds a "Try it on" button to WooCommerce product pages.

== Description ==

MaisonTry adds a virtual fitting room to your WooCommerce store. A shopper taps **Try it on**, adds a photo of themselves, and sees your product on them in about 20 seconds. Then they pick a size and add it to the cart without leaving the page.

* **Looks native in your theme.** The button copies your Add to cart button's style, and the fitting room uses your store's fonts.
* **Tops, bottoms, dresses, eastern wear, jackets, shoes and accessories.** Map your product categories once; override per product.
* **Outfits.** Shoppers can combine several pieces into one look.
* **Choose the image to try on** for each product and each variation (a flat-lay works best).
* **Private by design.** Shopper photos are deleted from our servers within 24 hours. Their saved looks stay on their own device.
* **See what it earns.** Paid orders from shoppers who tried products on are attributed in your MaisonTry dashboard.
* Works with classic and block themes, the Cart and Checkout blocks, and WooCommerce's order storage (HPOS).

A MaisonTry account is required. The Free plan includes 5 looks a month; paid plans add more. See https://maisontry.com/pricing

== External services ==

This plugin connects to the MaisonTry service, operated by MaisonTry, to provide virtual try-on. It cannot work without it.

* **MaisonTry API (api.maisontry.com)**: when you connect your store, the plugin exchanges a one-time code for your keys. While connected, it sends your published products (name, link, price, category, product images and variation options) when they are created or changed, a daily version check (plugin, WordPress, WooCommerce and PHP versions), and, for paid orders placed by shoppers who used the fitting room, the order number, total, currency and line items (product IDs, quantities and prices) together with the shopper's anonymous fitting-room device ID. No names, emails, addresses or payment details are sent.
* **MaisonTry widget (cdn.maisontry.com)**: on product pages where the button is shown, the shopper's browser loads the fitting-room script. When a shopper uses it, their photo is sent to the MaisonTry API to create the look, and is deleted within 24 hours.
* **MaisonTry dashboard (app.maisontry.com)**: you are sent there to approve the connection and to manage your account.

MaisonTry uses Google Cloud (Vertex AI) to create looks.

* Terms of service: https://maisontry.com/legal/terms
* Privacy policy: https://maisontry.com/legal/privacy

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate MaisonTry.
3. Go to **WooCommerce → MaisonTry** and click **Connect your store**.
4. Under "Which products can be tried on", choose what each product category holds (for example Knitwear → Tops).
5. Open a product page. The **Try it on** button appears below Add to cart.

Prefer to place it yourself? Choose "Only where I add the block or shortcode", then add the **Try it on button** block or `[tryonme_button]` to your product template.

== Frequently Asked Questions ==

= The button doesn't show =

Check that the product's category is mapped (or set "Type of item" on the product), that the product has an image, that your store is connected, and that your account has looks left.

= Can I choose which image is tried on? =

Yes: Product data → MaisonTry → Image to try on, and per variation under each variation's settings.

= Does it slow my product pages down? =

No. The page loads a ~4 KB script; the fitting room itself only loads when a shopper reaches for the button.

== Changelog ==

= 0.1.0 =
* First release.
