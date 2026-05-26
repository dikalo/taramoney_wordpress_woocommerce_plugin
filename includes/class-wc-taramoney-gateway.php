<?php

/**
 * Taramoney WooCommerce Payment Gateway
 *
 * Flow:
 *   1. Customer selects "Mobile Money" at checkout and clicks Place Order.
 *   2. An animated overlay appears while the plugin calls the Taramoney API.
 *   3. The API returns a unique payment link (generalLink).
 *   4. The customer is redirected to taramoney.com to complete payment.
 *   5. Taramoney redirects back (returnUrl) and POSTs a webhook.
 *   6. The plugin updates the WooCommerce order automatically.
 */

if (! defined('ABSPATH')) {
    exit;
}

class WC_Taramoney_Gateway extends WC_Payment_Gateway
{

    const API_ENDPOINT  = 'https://www.dklo.co/api/tara/paymentlinks';
    // Logo is bundled locally — no external request needed

    protected $api_key        = '';
    protected $business_id    = '';
    protected $instructions   = '';
    protected $test_mode      = 'no';
    protected $webhook_secret = '';

    // -------------------------------------------------------------------------
    // Constructor
    // -------------------------------------------------------------------------

    public function __construct()
    {
        $this->id   = 'taramoney';
        $this->icon = TARAMONEY_PLUGIN_URL . 'assets/images/taramoney-logo.svg';

        $this->has_fields         = false;
        $this->method_title       = __('Taramoney — Mobile Money', 'taramoney-payment-gateway');
        $this->method_description = __('Let customers pay with MTN Mobile Money, Orange Money, Wave, M-Pesa and more — across 15 African countries. Payments are processed on Taramoney\'s secure hosted page.', 'taramoney-payment-gateway');
        $this->supports           = array('products');

        $this->init_form_fields();
        $this->init_settings();

        $this->title          = $this->get_option('title');
        $this->description    = $this->get_option('description');
        $this->api_key        = $this->get_option('api_key');
        $this->business_id    = $this->get_option('business_id');
        $this->instructions   = $this->get_option('instructions');
        $this->test_mode      = $this->get_option('test_mode', 'no');
        $this->enabled        = $this->get_option('enabled');
        $this->webhook_secret = $this->get_option('webhook_secret');

        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            array($this, 'process_admin_options')
        );

        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('woocommerce_thankyou_' . $this->id, array($this, 'thankyou_page'));
        add_action('woocommerce_email_before_order_table', array($this, 'email_instructions'), 10, 3);
    }

    // -------------------------------------------------------------------------
    // Admin form fields
    // -------------------------------------------------------------------------

    public function init_form_fields()
    {
        $webhook_url = add_query_arg('wc-api', 'taramoney_webhook', trailingslashit(home_url()));

        $this->form_fields = array(

            /* ── On/Off ─────────────────────────────────────────────────── */
            'enabled' => array(
                'title'   => __('Enable gateway', 'taramoney-payment-gateway'),
                'type'    => 'checkbox',
                'label'   => __('Accept payments via Taramoney Mobile Money', 'taramoney-payment-gateway'),
                'default' => 'yes',
            ),

            /* ── Test / localhost mode ───────────────────────────────────── */
            'test_mode' => array(
                'title'       => __('Local / test mode', 'taramoney-payment-gateway'),
                'type'        => 'checkbox',
                'label'       => __('Force HTTPS on callback URLs (required on localhost / LocalWP)', 'taramoney-payment-gateway'),
                'default'     => 'no',
                'description' => __('Taramoney requires HTTPS URLs. Enable this while testing locally. <strong>Disable before going live.</strong>', 'taramoney-payment-gateway'),
            ),

            /* ── Appearance ─────────────────────────────────────────────── */
            'appearance_section' => array(
                'title' => __('Appearance', 'taramoney-payment-gateway'),
                'type'  => 'title',
            ),

            'title' => array(
                'title'       => __('Payment method label', 'taramoney-payment-gateway'),
                'type'        => 'text',
                'default'     => __('Mobile Money (MTN, Orange, Wave…)', 'taramoney-payment-gateway'),
                'description' => __('The label customers see when choosing a payment method at checkout.', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            'description' => array(
                'title'       => __('Payment method description', 'taramoney-payment-gateway'),
                'type'        => 'textarea',
                'default'     => __('Pay securely with your mobile money account. You will be redirected to Taramoney to complete the transaction — no card required.', 'taramoney-payment-gateway'),
                'description' => __('Short description shown below the payment method label at checkout.', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            'instructions' => array(
                'title'       => __('Order confirmation message', 'taramoney-payment-gateway'),
                'type'        => 'textarea',
                'default'     => __('Thank you for your order! Complete your payment on Taramoney using the button below. Your order will be confirmed as soon as payment is received.', 'taramoney-payment-gateway'),
                'description' => __('Shown on the order confirmation page and included in the order email when the order is still awaiting payment.', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            /* ── API credentials ─────────────────────────────────────────── */
            'api_section' => array(
                'title'       => __('API credentials', 'taramoney-payment-gateway'),
                'type'        => 'title',
                'description' => sprintf(
                    /* translators: %s = link to Taramoney dashboard */
                    __('Find your credentials in the <a href="%s" target="_blank" rel="noopener">Taramoney dashboard</a> under API → API Keys.', 'taramoney-payment-gateway'),
                    'https://taramoney.com/dashboard/api'
                ),
            ),

            'api_key' => array(
                'title'       => __('API key', 'taramoney-payment-gateway'),
                'type'        => 'password',
                'description' => __('Your secret Taramoney API key. Keep this private.', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            'business_id' => array(
                'title'       => __('Business ID', 'taramoney-payment-gateway'),
                'type'        => 'text',
                'description' => __('Your unique Taramoney Business ID (e.g. nQfyFWPYI1). Visible on your dashboard home.', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            /* ── Webhook ─────────────────────────────────────────────────── */
            'webhook_section' => array(
                'title'       => __('Webhook', 'taramoney-payment-gateway'),
                'type'        => 'title',
                'description' => sprintf(
                    /* translators: %s = webhook URL */
                    __('The plugin sends this URL automatically with every payment request — <strong>no manual configuration needed</strong>. For reference, your webhook URL is:<br><br><code>%s</code><br><br>Taramoney will POST payment results here to update your orders in real time.', 'taramoney-payment-gateway'),
                    esc_url($webhook_url)
                ),
            ),

            'webhook_secret' => array(
                'title'       => __('Webhook Secret', 'taramoney-payment-gateway'),
                'type'        => 'password',
                'description' => __('Copy this value from your Taramoney dashboard under Webhooks → Secret. When set, every incoming webhook is verified against this secret — requests with a missing or wrong secret are rejected. Leave blank to skip verification (not recommended for production).', 'taramoney-payment-gateway'),
                'desc_tip'    => true,
            ),

            /* ── Events ─────────────────────────────────────────────────── */
            'events_section' => array(
                'title'       => __('Developer Reference', 'taramoney-payment-gateway'),
                'type'        => 'title',
                'description' => sprintf(
                    __(
                        'Use these hooks in your <code>functions.php</code> to extend functionality:<br><br>
                        
                        <strong>1. Link Generated</strong><br>
                        <code>add_action( "taramoney_payment_link_generated", "callback", 10, 2 );</code><br>
                        <small><em>Args: <code>$order_id</code> (int), <code>$api_response</code> (array)</em></small><br>
                        <small>Properties: <code>generalLink</code>, <code>orangeMoneyLink</code>, <code>mtnMoneyLink</code>, <code>waveLink</code></small><br><br>

                        <strong>2. Payment Success</strong><br>
                        <code>add_action( "taramoney_payment_success", "callback", 10, 2 );</code><br>
                        <small><em>Args: <code>$order_id</code> (int), <code>$webhook_payload</code> (array)</em></small><br>
                        <small>Properties: <code>paymentId</code>, <code>collectionId</code>, <code>phoneNumber</code>, <code>status</code> (SUCCESS)</small><br><br>

                        <strong>3. Payment Failure</strong><br>
                        <code>add_action( "taramoney_payment_failure", "callback", 10, 2 );</code><br>
                        <small><em>Args: <code>$order_id</code> (int), <code>$webhook_payload</code> (array)</em></small><br>
                        <small>Properties: <code>paymentId</code>, <code>status</code> (FAILURE), <code>message</code> (reason for failure)</small>',
                        'taramoney-payment-gateway'
                    )
                ),
            ),
        );
    }

    // -------------------------------------------------------------------------
    // Availability
    // -------------------------------------------------------------------------

    public function is_available()
    {
        if (! parent::is_available()) return false;
        if (empty($this->api_key) || empty($this->business_id)) return false;
        return true;
    }

    // -------------------------------------------------------------------------
    // Enqueue checkout assets
    // -------------------------------------------------------------------------

    public function enqueue_scripts()
    {
        if (! is_checkout()) return;

        wp_enqueue_style(
            'taramoney-checkout',
            TARAMONEY_PLUGIN_URL . 'assets/css/taramoney.css',
            array(),
            TARAMONEY_VERSION
        );

        wp_enqueue_script(
            'taramoney-checkout',
            TARAMONEY_PLUGIN_URL . 'assets/js/checkout.js',
            array('jquery'),
            TARAMONEY_VERSION,
            true
        );

        // Pass translatable strings to JS
        wp_localize_script('taramoney-checkout', 'taramoneyParams', array(
            'title'    => __('Connecting securely…', 'taramoney-payment-gateway'),
            'subtitle' => __("You'll be redirected to the secure payment page shortly.", 'taramoney-payment-gateway'),
        ));
    }

    // -------------------------------------------------------------------------
    // process_payment — call API, redirect to Taramoney
    // -------------------------------------------------------------------------

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        if (! $order) {
            wc_add_notice(__('We could not find your order. Please try again or contact us for help.', 'taramoney-payment-gateway'), 'error');
            return array('result' => 'failure');
        }

        $api_result = $this->call_payment_links_api($order);

        if (is_wp_error($api_result)) {
            $this->log('API error for order #' . $order_id . ': ' . $api_result->get_error_message());
            wc_add_notice(
                sprintf(
                    /* translators: %s = error message from API */
                    __('Payment could not be initiated: %s — Please try again or choose a different payment method.', 'taramoney-payment-gateway'),
                    $api_result->get_error_message()
                ),
                'error'
            );
            return array('result' => 'failure');
        }

        $general_link = isset($api_result['generalLink']) ? $api_result['generalLink'] : '';

        if (empty($general_link)) {
            wc_add_notice(__('A payment link could not be generated. Please try again or contact us.', 'taramoney-payment-gateway'), 'error');
            return array('result' => 'failure');
        }

        // Persist all returned links on the order for admin reference and thank-you fallback
        foreach ($api_result as $key => $val) {
            if (is_string($val) && substr(strtolower($key), -4) === 'link') {
                $order->update_meta_data('_taramoney_' . $key, sanitize_url($val));
            }
        }

        $order->update_status(
            'pending',
            __('Order created. Customer redirected to Taramoney to complete payment.', 'taramoney-payment-gateway')
        );
        $order->save();

        WC()->cart->empty_cart();

        // Hand off directly to Taramoney
        return array(
            'result'   => 'success',
            'redirect' => $general_link,
        );
    }

    // -------------------------------------------------------------------------
    // Taramoney Payment Links API
    // -------------------------------------------------------------------------

    private function call_payment_links_api(WC_Order $order)
    {
        $webhook_url = $this->force_https(
            add_query_arg('wc-api', 'taramoney_webhook', trailingslashit(home_url()))
        );
        $return_url = $this->force_https($order->get_checkout_order_received_url());

        // Collect item names for the product title
        $item_names = array();
        foreach ($order->get_items() as $item) {
            $item_names[] = $item->get_name();
        }
        $product_name = ! empty($item_names)
            ? implode(', ', $item_names)
            : get_bloginfo('name');

        // Use the first product image
        $product_image_url = '';
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product && $product->get_image_id()) {
                $src = wp_get_attachment_image_src($product->get_image_id(), 'woocommerce_thumbnail');
                if ($src) {
                    $product_image_url = $this->force_https($src[0]);
                    break;
                }
            }
        }

        $payload = array(
            'apiKey'             => $this->api_key,
            'businessId'         => $this->business_id,
            'productId'          => 'wc-order-' . $order->get_id(),
            'productName'        => $product_name,
            'productPrice'       => (int) round($order->get_total()),
            'productDescription' => sprintf(
                /* translators: 1=order number 2=site name */
                __('Order #%1$s — %2$s', 'taramoney-payment-gateway'),
                $order->get_order_number(),
                get_bloginfo('name')
            ),
            'productPictureUrl'  => $product_image_url,
            'returnUrl'          => $return_url,
            'webHookUrl'         => $webhook_url,
        );

        $this->log('API request for order #' . $order->get_id() . ': ' . wp_json_encode($payload));

        $response = wp_remote_post(self::API_ENDPOINT, array(
            'timeout'     => 20,
            'headers'     => array('Content-Type' => 'application/json'),
            'body'        => wp_json_encode($payload),
            'data_format' => 'body',
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body        = json_decode(wp_remote_retrieve_body($response), true);
2212`````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````````                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           
        $this->log('API response for order #' . $order->get_id() . ' [HTTP ' . $status_code . ']: ' . wp_json_encode($body));

        if (! is_array($body)) {
            return new WP_Error(
                'taramoney_invalid_response',
                __('Taramoney returned an unexpected response. Please try again.', 'taramoney-payment-gateway')
            );
        }

        $api_status = strtoupper(isset($body['status']) ? $body['status'] : '');

        if ($api_status !== 'SUCCESS' || $status_code >= 400) {
            return new WP_Error(
                'taramoney_api_error',
                isset($body['message']) ? $body['message'] : __('An error occurred with the payment gateway. Please try again.', 'taramoney-payment-gateway')
            );
        }

        // Fire custom hook after successful API call
        do_action('taramoney_payment_link_generated', $order->get_id(), $body);

        return $body;
    }

    // -------------------------------------------------------------------------
    // Webhook handler — called by Taramoney after payment
    // -------------------------------------------------------------------------

    public function process_webhook()
    {
        $raw_body = file_get_contents('php://input');
        if (empty($raw_body)) {
            $this->webhook_respond('Empty body', 400);
        }

        // ── Webhook secret verification ───────────────────────────────────────
        // Taramoney sends the secret as the TARA_WEBHOOK_SECRET header.
        // PHP exposes it as HTTP_TARA_WEBHOOK_SECRET in $_SERVER.
        // Verification is only enforced when the merchant has saved a secret;
        // leaving the field blank skips the check (backwards-compatible).
        if (! empty($this->webhook_secret)) {

            $provided_secret = isset($_SERVER['HTTP_TARA_WEBHOOK_SECRET'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_TARA_WEBHOOK_SECRET']))
                : '';

            if (empty($provided_secret)) {
                $this->log('Webhook rejected: TARA_WEBHOOK_SECRET header is missing.');
                $this->webhook_respond('Unauthorized', 401);
            }

            if (! hash_equals($this->webhook_secret, $provided_secret)) {
                $this->log('Webhook rejected: TARA_WEBHOOK_SECRET header does not match.');
                $this->webhook_respond('Unauthorized', 401);
            }
        }
        // ── End verification ──────────────────────────────────────────────────

        $payload = json_decode($raw_body, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($payload)) {
            $this->webhook_respond('Invalid JSON', 400);
        }

        $business_id   = sanitize_text_field(isset($payload['businessId'])   ? $payload['businessId']   : '');
        $product_id    = sanitize_text_field(isset($payload['productId'])    ? $payload['productId']    : '');
        $payment_id    = sanitize_text_field(isset($payload['paymentId'])    ? $payload['paymentId']    : '');
        $collection_id = sanitize_text_field(isset($payload['collectionId']) ? $payload['collectionId'] : '');
        $phone_number  = sanitize_text_field(isset($payload['phoneNumber'])  ? $payload['phoneNumber']  : '');
        $status        = strtoupper(sanitize_text_field(isset($payload['status']) ? $payload['status'] : ''));

        // Verify the webhook belongs to this business
        if (! empty($this->business_id) && $business_id !== $this->business_id) {
            $this->log('Webhook rejected: businessId mismatch. Received: ' . $business_id);
            $this->webhook_respond('Forbidden', 403);
        }

        $order = $this->resolve_order($product_id, $collection_id, $payment_id);
        if (! $order) {
            $this->log('Webhook: no matching order found. productId=' . $product_id . ', collectionId=' . $collection_id . ', paymentId=' . $payment_id);
            // Return 200 so Taramoney does not retry indefinitely
            $this->webhook_respond('Order not found — acknowledged', 200);
        }

        if ($status === 'SUCCESS') {
            if ($order->needs_payment()) {
                $order->payment_complete($payment_id);
                $order->update_meta_data('_taramoney_payment_id',    $payment_id);
                $order->update_meta_data('_taramoney_collection_id', $collection_id);
                $order->add_order_note(sprintf(
                    /* translators: 1=payment ID 2=phone 3=collection ID */
                    __('✅ Payment confirmed by Taramoney. Payment ID: %1$s | Phone: %2$s | Collection: %3$s', 'taramoney-payment-gateway'),
                    $payment_id,
                    $phone_number,
                    $collection_id
                ));
                $order->save();
                $this->log('Order #' . $order->get_id() . ' marked complete via webhook. paymentId=' . $payment_id . ', collectionId=' . $collection_id);
            }

            // Fire custom hook after successful payment confirmation
            do_action('taramoney_payment_success', $order->get_id(), $payload);
        } elseif ($status === 'FAILURE') {
            if (! in_array($order->get_status(), array('failed', 'cancelled'), true)) {
                $order->update_status(
                    'failed',
                    sprintf(
                        /* translators: 1=payment ID 2=phone */
                        __('❌ Payment failed on Taramoney. Payment ID: %1$s | Phone: %2$s', 'taramoney-payment-gateway'),
                        $payment_id,
                        $phone_number
                    )
                );
                $order->save();
                $this->log('Order #' . $order->get_id() . ' marked failed via webhook. paymentId=' . $payment_id);
            }

            // Fire custom hook after payment failure
            do_action('taramoney_payment_failure', $order->get_id(), $payload);
        } else {
            $this->log('Webhook: unrecognised status "' . $status . '" for order #' . $order->get_id());
        }

        $this->webhook_respond('OK', 200);
    }

    // -------------------------------------------------------------------------
    // Order resolution strategies
    // -------------------------------------------------------------------------

    private function resolve_order($product_id, $collection_id, $payment_id)
    {
        // 1 — productId was set to "wc-order-{id}" when calling the API
        if (strpos($product_id, 'wc-order-') === 0) {
            $order = wc_get_order((int) str_replace('wc-order-', '', $product_id));
            if ($order instanceof WC_Order) return $order;
        }

        // 2 — search by Taramoney payment ID stored in order meta
        if (! empty($payment_id)) {
            $orders = wc_get_orders(array(
                'meta_key'   => '_taramoney_payment_id',
                'meta_value' => $payment_id,
                'limit'      => 1,
            ));
            if (! empty($orders)) return $orders[0];
        }

        // 3 — numeric collection ID may equal the WC order ID (last resort)
        if (is_numeric($collection_id)) {
            $order = wc_get_order((int) $collection_id);
            if ($order instanceof WC_Order && $order->get_payment_method() === $this->id) {
                return $order;
            }
        }

        return null;
    }

    // -------------------------------------------------------------------------
    // Thank-you page
    // -------------------------------------------------------------------------

    public function thankyou_page($order_id)
    {
        $order = wc_get_order($order_id);

        echo '<div class="taramoney-thankyou">';

        if ($order && $order->needs_payment()) {

            $payment_url = $order->get_meta('_taramoney_generalLink');
            echo '<p><strong>' . esc_html__('Your payment is not yet complete.', 'taramoney-payment-gateway') . '</strong></p>';
            echo '<p>' . wp_kses_post($this->instructions) . '</p>';

            if ($payment_url) {
                printf(
                    '<a href="%s" class="taramoney-btn">%s &rarr;</a>',
                    esc_url($payment_url),
                    esc_html__('Pay now on Taramoney', 'taramoney-payment-gateway')
                );
            }
        } else {
            echo '<p>✅ <strong>' . esc_html__('Payment received — your order is confirmed. Thank you!', 'taramoney-payment-gateway') . '</strong></p>';
        }

        echo '</div>';
    }

    // -------------------------------------------------------------------------
    // Email instructions
    // -------------------------------------------------------------------------

    public function email_instructions(WC_Order $order, $sent_to_admin, $plain_text = false)
    {
        if (
            $this->instructions
            && ! $sent_to_admin
            && $this->id === $order->get_payment_method()
            && $order->has_status('pending')
        ) {
            echo wp_kses_post(wpautop(wptexturize($this->instructions))) . PHP_EOL;
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Force a URL to HTTPS.
     * Needed in test/local mode because Taramoney rejects plain HTTP callback URLs.
     */
    private function force_https($url)
    {
        if ('yes' === $this->test_mode || is_ssl()) {
            return set_url_scheme($url, 'https');
        }
        return $url;
    }

    private function webhook_respond($message, $code)
    {
        status_header($code);
        header('Content-Type: application/json');
        echo wp_json_encode(array('message' => $message));
        exit;
    }

    private function log($message)
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->info($message, array('source' => 'taramoney'));
        }
    }
}
