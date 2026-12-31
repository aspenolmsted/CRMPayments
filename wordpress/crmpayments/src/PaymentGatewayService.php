<?php

namespace Alliance\Library\CrmPayments;

defined('ABSPATH') || exit;

/**
 * WordPress implementation of the CRMPayments gateway service.
 * $params is any object exposing get($key, $default) (e.g. the plugins' Params class).
 */
class PaymentGatewayService
{
    private const STRIPE_API = 'https://api.stripe.com/v1/payment_intents';
    private const STRIPE_SUBSCRIPTIONS_API = 'https://api.stripe.com/v1/subscriptions';
    private const STRIPE_PRODUCTS_API      = 'https://api.stripe.com/v1/products';
    private const STRIPE_CUSTOMERS_API     = 'https://api.stripe.com/v1/customers';
    private const STRIPE_PAYMENT_METHODS_API = 'https://api.stripe.com/v1/payment_methods';
    private const STRIPE_INVOICES_API = 'https://api.stripe.com/v1/invoices';
    private const STRIPE_PORTAL_API = 'https://api.stripe.com/v1/billing_portal/sessions';

    public function purchase($params, array $order): PaymentResult
    {
        switch ((string) $params->get('payment_gateway', 'none')) {
            case 'stripe':
                return $this->stripePurchase($params, $order);
            case 'paypal_express':
                return $this->paypalPurchase($params, $order);
            default:
                throw new \RuntimeException('No active payment gateway is configured.');
        }
    }

    /**
     * The calling plugin is responsible for authenticating its payment callback
     * and associating the returned payment with the order.
     */
    public function completePurchase($params, array $order): PaymentResult
    {
        switch ((string) $params->get('payment_gateway', 'none')) {
            case 'stripe':
                return $this->stripeComplete($params, $order);
            case 'paypal_express':
                return $this->paypalComplete($params, $order);
            default:
                throw new \RuntimeException('No active payment gateway is configured.');
        }
    }

    // ---- Stripe -----------------------------------------------------------

    private function stripeRequest($params, string $method, string $url, array $body = []): array
    {
        $secretKey = trim((string) $params->get('stripe_secret_key', ''));
        if ($secretKey === '') {
            return ['error' => ['message' => 'Stripe secret key is not configured in the payment settings.']];
        }

        $args = [
            'method'  => $method,
            'timeout' => 45,
            'headers' => ['Authorization' => 'Bearer ' . $secretKey],
        ];
        if ($body) {
            $args['body'] = $body;
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return ['error' => ['message' => $response->get_error_message()]];
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);

        return is_array($data) ? $data : ['error' => ['message' => 'Invalid response from Stripe.']];
    }

    private function amountInMinorUnits(array $order): int
    {
        return (int) round(((float) $order['amount']) * 100);
    }

    private function stripePurchase($params, array $order): PaymentResult
    {
        $method = (string) ($order['payment_method_token'] ?? $order['token'] ?? '');
        if ($method === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Missing payment method.');
        }

        $body = [
            'amount'                                  => $this->amountInMinorUnits($order),
            'currency'                                => strtolower((string) ($order['currency'] ?? 'USD')),
            'description'                             => (string) ($order['description'] ?? 'Online Payment'),
            'payment_method'                          => $method,
            'confirm'                                 => 'true',
            'return_url'                              => (string) ($order['return_url'] ?? ''),
            'automatic_payment_methods[enabled]'      => 'true',
        ];
        if (!empty($order['reference_id'])) {
            $body['metadata[reference_id]'] = (string) $order['reference_id'];
        }

        return $this->mapIntent($this->stripeRequest($params, 'POST', self::STRIPE_API, $body));
    }

    private function stripeComplete($params, array $order): PaymentResult
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe supplies this parameter on an external return without a WordPress nonce.
        $id = isset($_GET['payment_intent']) && is_string($_GET['payment_intent']) ? sanitize_text_field(wp_unslash($_GET['payment_intent'])) : '';
        if ($id === '' || !preg_match('/^pi_[A-Za-z0-9_]+$/', $id)) {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Missing payment reference.');
        }

        return $this->mapIntent($this->stripeRequest($params, 'GET', self::STRIPE_API . '/' . $id));
    }

    private function mapIntent(array $intent): PaymentResult
    {
        if (!empty($intent['error'])) {
            $message = (string) ($intent['error']['message'] ?? 'Payment declined by gateway.');

            return new PaymentResult(false, false, (string) ($intent['error']['payment_intent']['id'] ?? ''), '', 'GET', [], $message);
        }

        $id     = (string) ($intent['id'] ?? '');
        $status = (string) ($intent['status'] ?? '');

        if ($status === 'succeeded') {
            return new PaymentResult(true, false, $id, '', 'GET', [], 'Payment succeeded.');
        }

        $url = $intent['next_action']['redirect_to_url']['url'] ?? '';
        if ($status === 'requires_action' && $url !== '') {
            return new PaymentResult(false, true, $id, (string) $url, 'GET', [], 'Additional authentication required.');
        }

        return new PaymentResult(false, false, $id, '', 'GET', [], 'Payment declined by gateway.');
    }

    // ---- Subscriptions (Stripe-managed recurring billing) -------------------

    private const FREQUENCY_INTERVALS = [
        'monthly'   => ['month', 1],
        'quarterly' => ['month', 3],
        'yearly'    => ['year', 1],
    ];

    /**
     * Creates a Stripe Subscription in incomplete status. The caller must
     * confirm the returned clientSecret client-side (handles 3DS), after which
     * Stripe bills automatically each cycle.
     *
     * $order keys: amount, currency, description, reference_id,
     * payment_method_token, frequency ('monthly'|'quarterly'|'yearly').
     */
    public function createSubscription($params, array $order): PaymentResult
    {
        if ((string) $params->get('payment_gateway', 'none') !== 'stripe') {
            throw new \RuntimeException('Recurring gifts currently require the Stripe gateway.');
        }

        $method = trim((string) ($order['payment_method_token'] ?? $order['token'] ?? ''));
        if ($method === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Missing payment method.');
        }

        $frequency = strtolower((string) ($order['frequency'] ?? 'monthly'));
        if (!isset(self::FREQUENCY_INTERVALS[$frequency])) {
            $frequency = 'monthly';
        }
        [$interval, $intervalCount] = self::FREQUENCY_INTERVALS[$frequency];

        $amount = (int) round(((float) ($order['amount'] ?? 0)) * 100);
        if ($amount <= 0) {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Invalid subscription amount.');
        }

        $productName = (string) ($order['description'] ?? '') !== ''
            ? (string) $order['description']
            : 'Recurring Donation';
        $productId   = $this->stripeProductId($params, $productName);
        if ($productId === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Could not create the Stripe product for this subscription.');
        }

        $customerId = $this->stripeCustomerId($params, $order);
        if ($customerId === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Could not create the Stripe customer for this subscription.');
        }

        // The payment method from Stripe.js is unattached; newer API versions
        // require it on the customer before it can become the default.
        $pmId    = preg_replace('/[^a-zA-Z0-9_]/', '', $method);
        $attach  = $this->stripeRequest($params, 'POST', self::STRIPE_PAYMENT_METHODS_API . '/' . $pmId . '/attach', [
            'customer' => $customerId,
        ]);
        if (!empty($attach['error']) && ($attach['error']['code'] ?? '') !== 'payment_method_already_attached') {
            return new PaymentResult(false, false, '', '', 'GET', [], (string) ($attach['error']['message'] ?? 'Subscription declined by gateway.'));
        }

        $body = [
            'customer'                                   => $customerId,
            'items[0][price_data][currency]'                 => strtolower((string) ($order['currency'] ?? 'USD')),
            'items[0][price_data][unit_amount]'              => $amount,
            'items[0][price_data][product]'                  => $productId,
            'items[0][price_data][recurring][interval]'      => $interval,
            'items[0][price_data][recurring][interval_count]' => $intervalCount,
            'default_payment_method'                         => $method,
            'payment_behavior'                               => 'default_incomplete',
            'payment_settings[save_default_payment_method]'  => 'on_subscription',
            'collection_method'                              => 'charge_automatically',
            'expand[0]'                                      => 'latest_invoice',
            'expand[1]'                                      => 'latest_invoice.payments',
            'expand[2]'                                      => 'latest_invoice.payments.data.payment',
        ];
        if (!empty($order['reference_id'])) {
            $body['metadata[reference_id]'] = (string) $order['reference_id'];
        }
        if (!empty($order['customer_email'])) {
            $body['metadata[email]'] = (string) $order['customer_email'];
        }

        $sub = $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API, $body);

        if (!empty($sub['error'])) {
            return new PaymentResult(false, false, '', '', 'GET', [], (string) ($sub['error']['message'] ?? 'Subscription declined by gateway.'));
        }

        $subId        = (string) ($sub['id'] ?? '');
        $customer     = (string) ($sub['customer'] ?? '');
        $clientSecret = $this->subscriptionClientSecret($sub, $params);

        // The card may have been charged off-session without confirmation.
        if (($sub['status'] ?? '') === 'active' && $clientSecret === '') {
            return new PaymentResult(true, false, $subId, '', 'GET', [], 'Subscription active.', $subId, '', $customer);
        }

        if ($clientSecret === '') {
            return new PaymentResult(false, false, $subId, '', 'GET', [], 'Subscription created but could not be confirmed.', $subId, '', $customer);
        }

        return new PaymentResult(false, false, $subId, '', 'GET', [], '', $subId, $clientSecret, $customer);
    }

    /** Extracts the invoice PaymentIntent client secret, expanding the invoice if needed. */
    /**
     * Returns a Stripe Product ID for the given name, creating the product on
     * first use. Newer Stripe API versions no longer accept inline
     * price_data[product_data], so subscriptions must reference a product.
     */
    private function stripeProductId($params, string $name): string
    {
        $cacheKey = 'crm_stripe_product_' . md5($name . '|' . (string) $params->get('stripe_secret_key', ''));
        $cached   = get_transient($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $res = $this->stripeRequest($params, 'POST', self::STRIPE_PRODUCTS_API, ['name' => $name]);
        $id  = (string) ($res['id'] ?? '');
        if ($id !== '') {
            set_transient($cacheKey, $id, 30 * DAY_IN_SECONDS);
        }

        return $id;
    }

    /**
     * Resolves the Stripe customer for a subscription: reuses order
     * customer_id when provided, looks up an existing customer by email,
     * otherwise creates one. Newer Stripe API versions require an explicit
     * customer on subscription create.
     */
    private function stripeCustomerId($params, array $order): string
    {
        $existing = trim((string) ($order['customer_id'] ?? ''));
        if ($existing !== '') {
            return $existing;
        }

        $email = trim((string) ($order['customer_email'] ?? ''));
        if ($email !== '') {
            $found = $this->stripeRequest($params, 'GET', self::STRIPE_CUSTOMERS_API, [
                'email' => $email,
                'limit' => 1,
            ]);
            $id = (string) ($found['data'][0]['id'] ?? '');
            if ($id !== '') {
                return $id;
            }
        }

        $body = [];
        if ($email !== '') {
            $body['email'] = $email;
        }
        if (!empty($order['reference_id'])) {
            $body['metadata[reference_id]'] = (string) $order['reference_id'];
        }
        $res = $this->stripeRequest($params, 'POST', self::STRIPE_CUSTOMERS_API, $body);

        return (string) ($res['id'] ?? '');
    }

    private function subscriptionClientSecret(array $sub, $params = null): string
    {
        $invoice = $sub['latest_invoice'] ?? null;
        if (is_string($invoice) && $invoice !== '' && $params !== null) {
            $invoice = $this->stripeRequest($params, 'GET', self::STRIPE_INVOICES_API . '/' . $invoice);
        }
        if (!is_array($invoice)) {
            return '';
        }

        $pi = $invoice['payment_intent'] ?? null;
        if (empty($pi)) {
            // Newer Stripe API versions expose invoice payments instead.
            $pi = $invoice['payments']['data'][0]['payment']['payment_intent'] ?? null;
        }
        if (is_string($pi) && $pi !== '' && $params !== null) {
            // Older API shape: payment_intent is an id; expand it.
            $pi = $this->stripeRequest($params, 'GET', 'https://api.stripe.com/v1/payment_intents/' . $pi);
        }
        if (is_array($pi)) {
            return (string) ($pi['client_secret'] ?? '');
        }

        return '';
    }

    /**
     * Fetches a subscription's current state. Returns the decoded Stripe
     * subscription array, or ['error' => ['message' => ...]] on failure.
     */
    public function getSubscription($params, string $subscriptionId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->stripeRequest($params, 'GET', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id);
    }

    /** Schedules cancellation at the end of the current paid period. */
    public function cancelSubscription($params, string $subscriptionId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, [
            'cancel_at_period_end' => 'true',
        ]);
    }

    /** Sets or clears cancel-at-period-end on a subscription. */
    public function setCancelAtPeriodEnd($params, string $subscriptionId, bool $cancel): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, [
            'cancel_at_period_end' => $cancel ? 'true' : 'false',
        ]);
    }

    /** Pauses ($paused=true) or resumes billing on a subscription. */
    public function setSubscriptionPaused($params, string $subscriptionId, bool $paused): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        $body = $paused
            ? ['pause_collection[behavior]' => 'void']
            : ['pause_collection' => ''];

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, $body);
    }

    /** Stripe Billing Portal URL so donors can update their card themselves. */
    public function billingPortalUrl($params, string $customerId, string $returnUrl): string
    {
        $customerId = preg_replace('/[^a-zA-Z0-9_]/', '', $customerId);
        if ($customerId === '') {
            return '';
        }

        $res = $this->stripeRequest($params, 'POST', self::STRIPE_PORTAL_API, [
            'customer'   => $customerId,
            'return_url' => $returnUrl,
        ]);

        return (string) ($res['url'] ?? '');
    }

    // ---- PayPal Express (NVP) ----------------------------------------------

    private function paypalRequest($params, array $fields): array
    {
        $test = (int) $params->get('gateway_test_mode', 1) === 1;
        $url  = $test ? 'https://api-3t.sandbox.paypal.com/nvp' : 'https://api-3t.paypal.com/nvp';

        $body = $fields + [
            'USER'      => trim((string) $params->get('paypal_username', '')),
            'PWD'       => trim((string) $params->get('paypal_password', '')),
            'SIGNATURE' => trim((string) $params->get('paypal_signature', '')),
            'VERSION'   => '119.0',
        ];

        $response = wp_remote_post($url, ['timeout' => 45, 'body' => $body]);
        if (is_wp_error($response)) {
            return ['ACK' => 'Failure', 'L_LONGMESSAGE0' => $response->get_error_message()];
        }

        parse_str((string) wp_remote_retrieve_body($response), $out);

        return is_array($out) ? $out : ['ACK' => 'Failure'];
    }

    private function paypalOk(array $r): bool
    {
        return in_array($r['ACK'] ?? '', ['Success', 'SuccessWithWarning'], true);
    }

    private function paypalPurchase($params, array $order): PaymentResult
    {
        $r = $this->paypalRequest($params, [
            'METHOD'                         => 'SetExpressCheckout',
            'PAYMENTREQUEST_0_PAYMENTACTION' => 'Sale',
            'PAYMENTREQUEST_0_AMT'           => number_format((float) $order['amount'], 2, '.', ''),
            'PAYMENTREQUEST_0_CURRENCYCODE'  => strtoupper((string) ($order['currency'] ?? 'USD')),
            'PAYMENTREQUEST_0_DESC'          => (string) ($order['description'] ?? 'Online Payment'),
            'PAYMENTREQUEST_0_INVNUM'        => (string) ($order['reference_id'] ?? ''),
            'RETURNURL'                      => (string) ($order['return_url'] ?? ''),
            'CANCELURL'                      => (string) ($order['cancel_url'] ?? ''),
            'NOSHIPPING'                     => '1',
        ]);

        if (!$this->paypalOk($r) || empty($r['TOKEN'])) {
            return new PaymentResult(false, false, '', '', 'GET', [], (string) ($r['L_LONGMESSAGE0'] ?? 'Payment declined by gateway.'));
        }

        $host = (int) $params->get('gateway_test_mode', 1) === 1 ? 'www.sandbox.paypal.com' : 'www.paypal.com';
        $url  = 'https://' . $host . '/cgi-bin/webscr?cmd=_express-checkout&token=' . rawurlencode((string) $r['TOKEN']);

        return new PaymentResult(false, true, (string) $r['TOKEN'], $url, 'GET', [], '');
    }

    private function paypalComplete($params, array $order): PaymentResult
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal supplies this parameter on an external return without a WordPress nonce.
        $token = isset($_GET['token']) && is_string($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal supplies this parameter on an external return without a WordPress nonce.
        $payer = isset($_GET['PayerID']) && is_string($_GET['PayerID']) ? sanitize_text_field(wp_unslash($_GET['PayerID'])) : '';

        if ($token === '' || $payer === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Missing PayPal token.');
        }

        $r = $this->paypalRequest($params, [
            'METHOD'                         => 'DoExpressCheckoutPayment',
            'TOKEN'                          => $token,
            'PAYERID'                        => $payer,
            'PAYMENTREQUEST_0_PAYMENTACTION' => 'Sale',
            'PAYMENTREQUEST_0_AMT'           => number_format((float) $order['amount'], 2, '.', ''),
            'PAYMENTREQUEST_0_CURRENCYCODE'  => strtoupper((string) ($order['currency'] ?? 'USD')),
        ]);

        if (!$this->paypalOk($r)) {
            return new PaymentResult(false, false, $token, '', 'GET', [], (string) ($r['L_LONGMESSAGE0'] ?? 'Payment declined by gateway.'));
        }

        return new PaymentResult(true, false, (string) ($r['PAYMENTINFO_0_TRANSACTIONID'] ?? $token), '', 'GET', [], 'Payment succeeded.');
    }

    // ---- PayPal Subscriptions (REST API) ------------------------------------
    //
    // Managed recurring billing via PayPal's v1 Billing Subscriptions API.
    // Requires REST credentials (paypal_client_id / paypal_secret) in addition
    // to the NVP credentials used by Express Checkout. The donor approves the
    // subscription on PayPal's hosted page; PayPal then bills each cycle and
    // notifies the site through webhooks.

    private const PAYPAL_API_SANDBOX = 'https://api-m.sandbox.paypal.com';
    private const PAYPAL_API_LIVE    = 'https://api-m.paypal.com';

    private function paypalApiBase($params): string
    {
        return (int) $params->get('gateway_test_mode', 1) === 1
            ? self::PAYPAL_API_SANDBOX
            : self::PAYPAL_API_LIVE;
    }

    private function paypalAccessToken($params): string
    {
        $cacheKey = 'crm_paypal_token_' . md5($this->paypalApiBase($params) . '|' . (string) $params->get('paypal_client_id', ''));
        $cached   = get_transient($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = wp_remote_post($this->paypalApiBase($params) . '/v1/oauth2/token', [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode(
                    trim((string) $params->get('paypal_client_id', '')) . ':' . trim((string) $params->get('paypal_secret', ''))
                ),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body' => 'grant_type=client_credentials',
        ]);

        if (is_wp_error($response)) {
            return '';
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        $token = (string) ($data['access_token'] ?? '');
        if ($token !== '') {
            set_transient($cacheKey, $token, max(60, (int) ($data['expires_in'] ?? 300) - 60));
        }

        return $token;
    }

    /**
     * Calls the PayPal REST API. Returns the decoded JSON array, or
     * ['error' => ['message' => ...]] on transport/HTTP failure.
     */
    private function paypalRestRequest($params, string $method, string $path, array $body = []): array
    {
        $token = $this->paypalAccessToken($params);
        if ($token === '') {
            return ['error' => ['message' => 'Could not authenticate with PayPal (check REST client ID/secret).']];
        }

        $args = [
            'method'  => $method,
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
        ];
        if ($body !== []) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($this->paypalApiBase($params) . $path, $args);
        if (is_wp_error($response)) {
            return ['error' => ['message' => $response->get_error_message()]];
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);

        return is_array($data) ? $data : ['error' => ['message' => 'Invalid response from PayPal.']];
    }

    private function paypalError(array $res, string $fallback): string
    {
        if (!empty($res['error']['message'])) {
            return (string) $res['error']['message'];
        }
        if (!empty($res['message'])) {
            return (string) $res['message'];
        }
        if (!empty($res['name'])) {
            return (string) $res['name'];
        }

        return $fallback;
    }

    private function paypalLink(array $res, string $rel): string
    {
        foreach ((array) ($res['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === $rel && !empty($link['href'])) {
                return (string) $link['href'];
            }
        }

        return '';
    }

    /** Returns the cached catalog product ID, creating it on first use. */
    private function paypalProductId($params): string
    {
        $cached = get_transient('crm_paypal_product');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $res = $this->paypalRestRequest($params, 'POST', '/v1/catalogs/products', [
            'name' => 'CRM Recurring Gift',
            'type' => 'SERVICE',
        ]);
        $id = (string) ($res['id'] ?? '');
        if ($id !== '') {
            set_transient('crm_paypal_product', $id, 30 * DAY_IN_SECONDS);
        }

        return $id;
    }

    /** Returns a billing plan ID for the given amount/frequency, creating it on first use. */
    private function paypalPlanId($params, float $amount, string $currency, string $freqKey): string
    {
        $currency = strtoupper($currency);
        $cacheKey = 'crm_paypal_plan_' . md5($amount . '|' . $currency . '|' . $freqKey);
        $cached   = get_transient($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $productId = $this->paypalProductId($params);
        if ($productId === '') {
            return '';
        }

        [$unit, $count] = $freqKey === 'yearly' ? ['YEAR', 1] : ($freqKey === 'quarterly' ? ['MONTH', 3] : ['MONTH', 1]);

        $res = $this->paypalRestRequest($params, 'POST', '/v1/billing/plans', [
            'product_id' => $productId,
            'name'       => 'Recurring gift ' . $currency . ' ' . number_format($amount, 2) . ' ' . $freqKey,
            'billing_cycles' => [[
                'frequency' => ['interval_unit' => $unit, 'interval_count' => $count],
                'tenure_type' => 'REGULAR',
                'sequence'    => 1,
                'total_cycles' => 0,
                'pricing_scheme' => [
                    'fixed_price' => ['value' => number_format($amount, 2, '.', ''), 'currency_code' => $currency],
                ],
            ]],
            'payment_preferences' => [
                'auto_bill_outstanding'      => true,
                'setup_fee_failure_action'   => 'CONTINUE',
                'payment_failure_threshold'  => 3,
            ],
        ]);

        $id = (string) ($res['id'] ?? '');
        if ($id !== '') {
            set_transient($cacheKey, $id, 30 * DAY_IN_SECONDS);
        }

        return $id;
    }

    /**
     * Creates a PayPal Billing Subscription and returns the hosted approval
     * URL. The donor approves on paypal.com; PayPal activates the subscription
     * and bills each cycle, notifying the site via webhook.
     *
     * $order keys: amount, currency, description, reference_id (contact id),
     * customer_email, frequency ('monthly'|'quarterly'|'yearly'),
     * return_url, cancel_url.
     */
    public function createPayPalSubscription($params, array $order): PaymentResult
    {
        if ((string) $params->get('payment_gateway', 'none') !== 'paypal_express') {
            throw new \RuntimeException('Recurring gifts via PayPal require the PayPal gateway.');
        }

        $amount = round((float) ($order['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Invalid subscription amount.');
        }

        $freqKey = strtolower((string) ($order['frequency'] ?? 'monthly'));
        if (!in_array($freqKey, ['monthly', 'quarterly', 'yearly'], true)) {
            $freqKey = 'monthly';
        }

        $planId = $this->paypalPlanId($params, $amount, (string) ($order['currency'] ?? 'USD'), $freqKey);
        if ($planId === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], 'Could not create a PayPal billing plan.');
        }

        $body = [
            'plan_id' => $planId,
            'custom_id' => substr((string) ($order['reference_id'] ?? ''), 0, 127),
            'subscriber' => [
                'email_address' => (string) ($order['customer_email'] ?? ''),
            ],
            'application_context' => [
                'brand_name'          => (string) ($order['brand_name'] ?? 'Recurring Gift'),
                'locale'              => 'en-US',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action'         => 'SUBSCRIBE_NOW',
                'return_url'          => (string) ($order['return_url'] ?? ''),
                'cancel_url'          => (string) ($order['cancel_url'] ?? ''),
            ],
        ];

        $res = $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions', $body);
        $subId = (string) ($res['id'] ?? '');
        $approveUrl = $this->paypalLink($res, 'approve');

        if ($subId === '' || $approveUrl === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], $this->paypalError($res, 'Could not start the PayPal subscription.'));
        }

        return new PaymentResult(false, true, $subId, $approveUrl, 'GET', [], '', $subId, '', '');
    }

    /** Fetches a PayPal subscription. Returns the decoded array or ['error' => ...]. */
    public function getPayPalSubscription($params, string $subscriptionId): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->paypalRestRequest($params, 'GET', '/v1/billing/subscriptions/' . $id);
    }

    /** Suspends billing on a PayPal subscription. */
    public function suspendPayPalSubscription($params, string $subscriptionId, string $reason = 'Donor request'): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/suspend', [
            'reason' => $reason,
        ]);
    }

    /** Reactivates a suspended PayPal subscription. */
    public function activatePayPalSubscription($params, string $subscriptionId): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/activate', [
            'reason' => 'Donor request',
        ]);
    }

    /** Cancels a PayPal subscription immediately (PayPal has no cancel-at-period-end). */
    public function cancelPayPalSubscription($params, string $subscriptionId, string $reason = 'Donor request'): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => 'Invalid subscription id.']];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/cancel', [
            'reason' => $reason,
        ]);
    }
}
