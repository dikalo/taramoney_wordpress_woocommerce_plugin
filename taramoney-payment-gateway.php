<?php

/**
 * Plugin Name:       Taramoney Payment Gateway
 * Plugin URI:        https://taramoney.com
 * Description:       Accept mobile money payments (MTN MoMo, Orange Money, Wave, & more) via Taramoney across 15 African countries.
 * Version:           1.0.0
 * Author:            Dikalo
 * Author URI:        https://about.dklo.co/company-info
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       taramoney-payment-gateway
 * Domain Path:       /languages
 * WC requires at least: 5.0
 * WC tested up to:   8.5
 * Requires PHP:      7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

define('TARAMONEY_VERSION',     '1.0.0');
define('TARAMONEY_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('TARAMONEY_PLUGIN_URL',  plugin_dir_url(__FILE__));
define('TARAMONEY_PLUGIN_FILE', __FILE__);

add_action('plugins_loaded', 'taramoney_init');

/**
 * Load plugin text domain for translations.
 * Translators can place .mo files in:
 *   wp-content/languages/plugins/taramoney-payment-gateway-{locale}.mo
 */
// add_action('init', 'taramoney_load_textdomain');
// function taramoney_load_textdomain()
// {
//     load_plugin_textdomain(
//         'taramoney-payment-gateway',
//         false,
//         dirname(plugin_basename(TARAMONEY_PLUGIN_FILE)) . '/languages/'
//     );
// }

function taramoney_init()
{

    if (! class_exists('WC_Payment_Gateway')) {
        add_action('admin_notices', 'taramoney_missing_wc_notice');
        return;
    }

    require_once TARAMONEY_PLUGIN_PATH . 'includes/class-wc-taramoney-gateway.php';

    add_filter('woocommerce_payment_gateways', 'taramoney_register_gateway');

    add_action('woocommerce_api_taramoney_webhook', 'taramoney_process_webhook');

    add_action('before_woocommerce_init', function () {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    });
}

function taramoney_register_gateway($gateways)
{
    $gateways[] = 'WC_Taramoney_Gateway';
    return $gateways;
}

function taramoney_process_webhook()
{
    $gateway = new WC_Taramoney_Gateway();
    $gateway->process_webhook();
}

function taramoney_missing_wc_notice()
{
    echo '<div class="error"><p><strong>Taramoney Payment Gateway</strong> requires WooCommerce to be installed and active.</p></div>';
}
