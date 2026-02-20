=== Taramoney Payment Gateway for WooCommerce ===
Contributors:      taramoney
Tags:              woocommerce, payment, mobile money, africa, mtn
Requires at least: 5.8
Tested up to:      6.7
Requires PHP:      7.4
Stable tag:        1.0.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Accept mobile money payments in WooCommerce via Taramoney — MTN MoMo, Orange Money, Wave, M-Pesa and more across 15 African countries.

== Description ==

**Taramoney Payment Gateway** connects your WooCommerce store to [Taramoney](https://taramoney.com), a pan-African mobile money platform supporting over 20 payment providers across 15 countries.

= How it works =

1. Customer selects "Mobile Money" at checkout and clicks Place Order.
2. An animated loading screen appears while the plugin calls the Taramoney API server-side.
3. The customer is redirected to Taramoney's secure hosted payment page, pre-filled with the order's product name, image, and amount.
4. The customer completes payment using their preferred provider (MTN MoMo, Orange Money, Wave, M-Pesa, etc.).
5. Taramoney sends a webhook to your store, automatically updating the order from Pending to Processing — no manual action required.

= Supported countries and networks =

* **Cameroon** — MTN Mobile Money, Orange Money
* **Cote d'Ivoire** — MTN MoMo, Orange Money, Wave
* **Senegal** — Orange Money, Free Money, Wave
* **Ghana** — MTN MoMo, AirtelTigo, Vodafone Cash
* **Kenya** — M-Pesa
* **Tanzania** — Airtel, Vodacom, Tigo, Halotel
* **Uganda** — Airtel Money, MTN MoMo
* **Rwanda** — Airtel Money, MTN MoMo
* **DR Congo** — Vodacom M-Pesa, Airtel Money, Orange Money
* **Benin** — MTN MoMo, Moov Money
* **Burkina Faso** — Orange Money, Moov Money
* **Gabon** — Airtel Money
* **Congo (Brazzaville)** — Airtel Money, MTN MoMo
* **Sierra Leone** — Orange Money
* **Zambia** — MTN MoMo, Airtel Money

= Features =

* No card or bank account required — customers pay with their mobile wallet
* Product name, image, and price are passed to the Taramoney payment page
* Webhook-driven order updates — automatic Pending to Processing on payment
* Fully translatable (standard .po/.mo files, .pot template included)
* WooCommerce High-Performance Order Storage (HPOS) compatible
* Local/Test Mode for development on localhost

= External Services =

This plugin communicates with the following third-party services. By installing and activating this plugin you agree to their terms.

**Taramoney Payment Links API** (`https://www.dklo.co/api/tara/paymentlinks`)
Used to generate a unique payment link when an order is placed. The following data is transmitted: your API Key and Business ID, the WooCommerce order ID, product name, product description, product price, product image URL, your store webhook URL, and the order confirmation URL. No personal customer information (name, email, address) is included.

**Taramoney Hosted Payment Page** (`https://www.taramoney.com/pay/*`)
Customers are redirected here to complete payment. Taramoney handles all payment processing and provider authentication.

* Taramoney Terms of Service: https://taramoney.com/terms
* Taramoney Privacy Policy: https://taramoney.com/privacy

== Installation ==

1. Upload the `taramoney-woocommerce` folder to `/wp-content/plugins/`, or install via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin through **Plugins > Installed Plugins**.
3. Go to **WooCommerce > Settings > Payments > Taramoney** and click **Manage**.
4. Enter your **API Key** and **Business ID** from your Taramoney dashboard (API > API Keys).
5. Save settings. The gateway is now active at checkout.

No webhook configuration is needed in your Taramoney dashboard — the plugin sends your webhook URL automatically with each payment request.

== Frequently Asked Questions ==

= Do I need a Taramoney account? =

Yes. You need a verified Taramoney business account to get an API Key and Business ID. Sign up at taramoney.com.

= Does the customer need to install anything? =

No. Customers are redirected to a standard web page and pay using their existing mobile money account.

= How does the order status update automatically? =

Taramoney sends an HTTP POST (webhook) to your store after each payment. The plugin receives it, finds the matching order, and updates its status to Processing (paid) or Failed.

= What if the webhook never arrives? =

Orders stay in Pending Payment. You can retry webhooks from your Taramoney dashboard or update the order manually from WooCommerce > Orders.

= Can I test locally? =

Yes. Enable **Local / Test Mode** in settings. This rewrites callback URLs to HTTPS, satisfying Taramoney's API requirement even on a plain-HTTP localhost. Disable before going live.

= What data is sent to Taramoney? =

API Key, Business ID, order ID, product name, product description, product price, product image URL, webhook URL, and return URL. No customer PII is included.

= Is Block Checkout supported? =

The classic WooCommerce checkout is fully supported. Block-based checkout support is planned for a future version.

== Screenshots ==

1. Taramoney listed as a payment method at WooCommerce checkout.
2. Animated loading screen shown while the payment link is generated.
3. Taramoney hosted payment page (customers pay here).
4. Plugin settings inside WooCommerce > Settings > Payments.
5. WooCommerce order with Taramoney payment note after webhook received.

== Changelog ==

= 1.0.0 =
* Initial release.
* 15 African countries, 20+ mobile money providers.
* Animated full-screen checkout loading experience.
* Automatic order updates via webhook.
* Local/Test Mode for localhost development.
* Full i18n support with .pot template.
* HPOS compatible.

== Upgrade Notice ==

= 1.0.0 =
Initial release.

== Privacy Policy ==

This plugin does not collect or store personal customer data beyond what WooCommerce stores as part of standard order processing. All payment handling occurs on Taramoney's servers. See https://taramoney.com/privacy for Taramoney's data practices.
