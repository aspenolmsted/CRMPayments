<?php

/**
 * @copyright  Copyright (C) 2026 Alliance.biz. All rights reserved.
 * @license    GNU General Public License version 2 or later; SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Alliance\Library\CrmPayments;

defined('_JEXEC') or die;

use Joomla\Registry\Registry;
use Joomla\CMS\Factory;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Http\HttpFactory;
use Omnipay\Common\GatewayInterface;
use Omnipay\Omnipay;

class PaymentGatewayService
{
    private static bool $autoloaded = false;

    /** Most recent PayPal REST error detail, for surfacing to callers. */
    private string $lastPaypalError = '';

    private static function bootAutoloader(): void
    {
        if (self::$autoloaded) {
            return;
        }

        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new \RuntimeException(self::tr('LIB_CRMPAYMENTS_VENDOR_AUTLOADER_MISSING', 'CRM Payments vendor autoloader is missing. Run Composer install before packaging.'));
        }

        require_once $autoload;
        self::$autoloaded = true;
    }

    public function createGateway(Registry $params): GatewayInterface
    {
        self::bootAutoloader();

        $driver   = (string) $params->get('payment_gateway', 'none');
        $testMode = (bool) ((int) $params->get('gateway_test_mode', 1));

        switch ($driver) {
            case 'stripe':
                $gateway = Omnipay::create('Stripe\PaymentIntents');
                $gateway->initialize([
                    'apiKey'   => trim((string) $params->get('stripe_secret_key', '')),
                    'testMode' => $testMode,
                ]);
                return $gateway;

            case 'paypal_express':
                $gateway = Omnipay::create('PayPal_Express');
                $gateway->initialize([
                    'username'  => trim((string) $params->get('paypal_username', '')),
                    'password'  => trim((string) $params->get('paypal_password', '')),
                    'signature' => trim((string) $params->get('paypal_signature', '')),
                    'testMode'  => $testMode,
                ]);
                return $gateway;

            default:
                throw new \RuntimeException(self::tr('LIB_CRMPAYMENTS_NO_GATEWAY', 'No active payment gateway is configured.'));
        }
    }

    /**
     * Initiates a charge (tokenized card payment or hosted redirect).
     */
    public function purchase(Registry $params, array $order): PaymentResult
    {
        $gateway = $this->createGateway($params);

        $requestData = [
            'amount'        => number_format((float) $order['amount'], 2, '.', ''),
            'currency'      => strtoupper((string) ($order['currency'] ?? 'USD')),
            'description'   => (string) ($order['description'] ?? self::tr('LIB_CRMPAYMENTS_ONLINE_PAYMENT', 'Online Payment')),
            'transactionId' => (string) ($order['reference_id'] ?? ''),
            'returnUrl'     => (string) ($order['return_url'] ?? ''),
            'cancelUrl'     => (string) ($order['cancel_url'] ?? ''),
            'confirm'       => true,
        ];

        if (!empty($order['payment_method_token'])) {
            $requestData['paymentMethod'] = (string) $order['payment_method_token'];
        } elseif (!empty($order['token'])) {
            $requestData['token'] = (string) $order['token'];
        }

        $response = $gateway->purchase($requestData)->send();

        return $this->mapResponse($response);
    }

    /**
     * Finalizes redirect-based gateways (e.g., PayPal Express or 3DS return).
     */
    public function completePurchase(Registry $params, array $order): PaymentResult
    {
        $gateway = $this->createGateway($params);

        $response = $gateway->completePurchase([
            'amount'        => number_format((float) $order['amount'], 2, '.', ''),
            'currency'      => strtoupper((string) ($order['currency'] ?? 'USD')),
            'transactionId' => (string) ($order['reference_id'] ?? ''),
            'returnUrl'     => (string) ($order['return_url'] ?? ''),
            'cancelUrl'     => (string) ($order['cancel_url'] ?? ''),
        ])->send();

        return $this->mapResponse($response);
    }

    // ---- Subscriptions (Stripe-managed recurring billing) -------------------

    private const STRIPE_SUBSCRIPTIONS_API = 'https://api.stripe.com/v1/subscriptions';
    private const STRIPE_PRODUCTS_API      = 'https://api.stripe.com/v1/products';
    private const STRIPE_CUSTOMERS_API     = 'https://api.stripe.com/v1/customers';
    private const STRIPE_PAYMENT_METHODS_API = 'https://api.stripe.com/v1/payment_methods';
    private const STRIPE_INVOICES_API      = 'https://api.stripe.com/v1/invoices';
    private const STRIPE_PAYMENT_INTENTS_API = 'https://api.stripe.com/v1/payment_intents';
    private const STRIPE_PORTAL_API        = 'https://api.stripe.com/v1/billing_portal/sessions';

    private const FREQUENCY_INTERVALS = [
        'monthly'   => ['month', 1],
        'quarterly' => ['month', 3],
        'yearly'    => ['year', 1],
    ];

    /** Returns the default cache controller, or null when unavailable. */
    private function cache()
    {
        try {
            return Factory::getContainer()->get(CacheControllerFactoryInterface::class)->create();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Translates a language key, falling back to the supplied English text
     * when the library's language file is not loaded in the current context.
     */
    private static function tr(string $key, string $fallback): string
    {
        $text = Text::_($key);

        return $text === $key ? $fallback : $text;
    }

    private function stripeRequest(Registry $params, string $method, string $url, array $body = []): array
    {
        $secretKey = trim((string) $params->get('stripe_secret_key', ''));
        if ($secretKey === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_STRIPE_KEY_MISSING', 'Stripe secret key is not configured in the payment settings.')]];
        }

        $http    = (new HttpFactory())->getHttp();
        $headers = ['Authorization' => 'Bearer ' . $secretKey];

        try {
            if ($method === 'GET') {
                if ($body) {
                    $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($body);
                }
                $response = $http->get($url, $headers);
            } else {
                $response = $http->post($url, $body, $headers);
            }
        } catch (\Throwable $e) {
            return ['error' => ['message' => $e->getMessage()]];
        }

        $data = json_decode((string) $response->body, true);

        return is_array($data) ? $data : ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_STRIPE_RESPONSE', 'Invalid response from Stripe.')]];
    }

    /**
     * Creates a Stripe Subscription in incomplete status. The caller must
     * confirm the returned clientSecret client-side (handles 3DS), after which
     * Stripe bills automatically each cycle.
     */
    public function createSubscription(Registry $params, array $order): PaymentResult
    {
        if ((string) $params->get('payment_gateway', 'none') !== 'stripe') {
            throw new \RuntimeException(self::tr('LIB_CRMPAYMENTS_RECURRING_STRIPE_ONLY', 'Recurring gifts currently require the Stripe gateway.'));
        }

        $method = trim((string) ($order['payment_method_token'] ?? $order['token'] ?? ''));
        if ($method === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_MISSING_PAYMENT_METHOD', 'Missing payment method.'));
        }

        $frequency = strtolower((string) ($order['frequency'] ?? 'monthly'));
        if (!isset(self::FREQUENCY_INTERVALS[$frequency])) {
            $frequency = 'monthly';
        }
        [$interval, $intervalCount] = self::FREQUENCY_INTERVALS[$frequency];

        $amount = (int) round(((float) ($order['amount'] ?? 0)) * 100);
        if ($amount <= 0) {
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_INVALID_AMOUNT', 'Invalid subscription amount.'));
        }

        $productName = (string) ($order['description'] ?? '') !== ''
            ? (string) $order['description']
            : self::tr('LIB_CRMPAYMENTS_RECURRING_DONATION', 'Recurring Donation');
        $productId   = $this->stripeProductId($params, $productName);
        if ($productId === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_SUBSCRIPTION_DECLINED', 'Subscription declined by gateway.'));
        }

        $customerId = $this->stripeCustomerId($params, $order);
        if ($customerId === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_CUSTOMER_CREATE_FAILED', 'Could not create the Stripe customer for this subscription.'));
        }

        // The payment method from Stripe.js is unattached; Basil requires it
        // on the customer before it can become the subscription default.
        $pmId = preg_replace('/[^a-zA-Z0-9_]/', '', $method);
        $attach = $this->stripeRequest($params, 'POST', self::STRIPE_PAYMENT_METHODS_API . '/' . $pmId . '/attach', [
            'customer' => $customerId,
        ]);
        if (!empty($attach['error']) && ($attach['error']['code'] ?? '') !== 'payment_method_already_attached') {
            return new PaymentResult(false, false, '', '', 'GET', [], (string) ($attach['error']['message'] ?? self::tr('LIB_CRMPAYMENTS_SUBSCRIPTION_DECLINED', 'Subscription declined by gateway.')));
        }

        $body = [
            'customer'                                            => $customerId,
            'items[0][price_data][currency]'                  => strtolower((string) ($order['currency'] ?? 'USD')),
            'items[0][price_data][unit_amount]'               => $amount,
            'items[0][price_data][product]'                   => $productId,
            'items[0][price_data][recurring][interval]'       => $interval,
            'items[0][price_data][recurring][interval_count]' => $intervalCount,
            'default_payment_method'                          => $method,
            'payment_behavior'                                => 'default_incomplete',
            'payment_settings[save_default_payment_method]'   => 'on_subscription',
            'collection_method'                               => 'charge_automatically',
            'expand[0]'                                       => 'latest_invoice',
            'expand[1]'                                       => 'latest_invoice.payments',
            'expand[2]'                                       => 'latest_invoice.payments.data.payment',
        ];
        if (!empty($order['reference_id'])) {
            $body['metadata[reference_id]'] = (string) $order['reference_id'];
        }
        if (!empty($order['customer_email'])) {
            $body['metadata[email]'] = (string) $order['customer_email'];
        }

        $sub = $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API, $body);

        if (!empty($sub['error'])) {
            return new PaymentResult(false, false, '', '', 'GET', [], (string) ($sub['error']['message'] ?? self::tr('LIB_CRMPAYMENTS_SUBSCRIPTION_DECLINED', 'Subscription declined by gateway.')));
        }

        $subId        = (string) ($sub['id'] ?? '');
        $customer     = (string) ($sub['customer'] ?? '');
        $clientSecret = $this->subscriptionClientSecret($params, $sub);

        if (($sub['status'] ?? '') === 'active' && $clientSecret === '') {
            return new PaymentResult(true, false, $subId, '', 'GET', [], self::tr('LIB_CRMPAYMENTS_SUBSCRIPTION_ACTIVE', 'Subscription active.'), $subId, '', $customer);
        }

        if ($clientSecret === '') {
            return new PaymentResult(false, false, $subId, '', 'GET', [], self::tr('LIB_CRMPAYMENTS_SUBSCRIPTION_UNCONFIRMED', 'Subscription created but could not be confirmed.'), $subId, '', $customer);
        }

        return new PaymentResult(false, false, $subId, '', 'GET', [], '', $subId, $clientSecret, $customer);
    }

    /**
     * Returns a Stripe Product ID for the given name, creating the product on
     * first use. Newer Stripe API versions no longer accept inline
     * price_data[product_data], so subscriptions must reference a product.
     */
    private function stripeProductId(Registry $params, string $name): string
    {
        $cacheKey  = 'stripe_product_' . md5($name . '|' . (string) $params->get('stripe_secret_key', ''));
        $cache     = $this->cache();
        $cached    = $cache === null ? null : $cache->get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $res = $this->stripeRequest($params, 'POST', self::STRIPE_PRODUCTS_API, ['name' => $name]);
        $id  = (string) ($res['id'] ?? '');
        if ($id !== '' && $cache !== null) {
            $cache->store($id, $cacheKey, 'crmpayments', 30 * 86400);
        }

        return $id;
    }

    /**
     * Resolves the Stripe customer for a subscription: reuses order
     * customer_id when provided, looks up an existing customer by email,
     * otherwise creates one. Newer Stripe API versions require an explicit
     * customer on subscription create.
     */
    private function stripeCustomerId(Registry $params, array $order): string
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

    private function subscriptionClientSecret(Registry $params, array $sub): string
    {
        $invoice = $sub['latest_invoice'] ?? null;
        if (is_string($invoice) && $invoice !== '') {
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
        if (is_string($pi) && $pi !== '') {
            $pi = $this->stripeRequest($params, 'GET', self::STRIPE_PAYMENT_INTENTS_API . '/' . $pi);
        }
        if (is_array($pi)) {
            return (string) ($pi['client_secret'] ?? '');
        }

        return '';
    }

    /** Returns the decoded Stripe subscription, or ['error' => ...]. */
    public function getSubscription(Registry $params, string $subscriptionId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->stripeRequest($params, 'GET', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id);
    }

    /** Schedules cancellation at the end of the current paid period. */
    public function cancelSubscription(Registry $params, string $subscriptionId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, [
            'cancel_at_period_end' => 'true',
        ]);
    }

    /** Sets or clears cancel-at-period-end on a subscription. */
    public function setCancelAtPeriodEnd(Registry $params, string $subscriptionId, bool $cancel): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, [
            'cancel_at_period_end' => $cancel ? 'true' : 'false',
        ]);
    }

    /** Pauses ($paused=true) or resumes billing on a subscription. */
    public function setSubscriptionPaused(Registry $params, string $subscriptionId, bool $paused): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        $body = $paused
            ? ['pause_collection[behavior]' => 'void']
            : ['pause_collection' => ''];

        return $this->stripeRequest($params, 'POST', self::STRIPE_SUBSCRIPTIONS_API . '/' . $id, $body);
    }

    /** Stripe Billing Portal URL so donors can update their card themselves. */
    public function billingPortalUrl(Registry $params, string $customerId, string $returnUrl): string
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

    // ---- PayPal Subscriptions (REST API) ------------------------------------
    //
    // Managed recurring billing via PayPal's v1 Billing Subscriptions API.
    // Requires REST credentials (paypal_client_id / paypal_secret) in addition
    // to the NVP credentials used by Express Checkout. The donor approves the
    // subscription on PayPal's hosted page; PayPal then bills each cycle and
    // notifies the site through webhooks.

    private const PAYPAL_API_SANDBOX = 'https://api-m.sandbox.paypal.com';
    private const PAYPAL_API_LIVE    = 'https://api-m.paypal.com';

    private function paypalApiBase(Registry $params): string
    {
        return (bool) ((int) $params->get('gateway_test_mode', 1))
            ? self::PAYPAL_API_SANDBOX
            : self::PAYPAL_API_LIVE;
    }

    private function paypalAccessToken(Registry $params): string
    {
        $cacheKey = 'pp_token_' . md5($this->paypalApiBase($params) . '|' . (string) $params->get('paypal_client_id', ''));
        $cache    = $this->cache();
        $cached   = $cache === null ? null : $cache->get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $http = (new HttpFactory())->getHttp();
        try {
            $response = $http->post(
                $this->paypalApiBase($params) . '/v1/oauth2/token',
                'grant_type=client_credentials',
                [
                    'Authorization' => 'Basic ' . base64_encode(
                        trim((string) $params->get('paypal_client_id', '')) . ':' . trim((string) $params->get('paypal_secret', ''))
                    ),
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ]
            );
        } catch (\Throwable $e) {
            return '';
        }

        $data  = json_decode((string) $response->body, true);
        $token = (string) ($data['access_token'] ?? '');
        if ($token !== '' && $cache !== null) {
            $cache->store($token, $cacheKey, 'crmpayments', max(60, (int) ($data['expires_in'] ?? 300) - 60));
        }

        return $token;
    }

    /**
     * Calls the PayPal REST API. Returns the decoded JSON array, or
     * ['error' => ['message' => ...]] on transport/HTTP failure.
     */
    private function paypalRestRequest(Registry $params, string $method, string $path, array $body = []): array
    {
        $token = $this->paypalAccessToken($params);
        if ($token === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_PAYPAL_AUTH_FAILED', 'Could not authenticate with PayPal (check REST client ID/secret).')]];
        }

        $http    = (new HttpFactory())->getHttp();
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ];
        $url     = $this->paypalApiBase($params) . $path;

        try {
            if ($method === 'GET') {
                if ($body) {
                    $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($body);
                }
                $response = $http->get($url, $headers);
            } else {
                $response = $http->post($url, json_encode($body), $headers);
            }
        } catch (\Throwable $e) {
            return ['error' => ['message' => $e->getMessage()]];
        }

        $data = json_decode((string) $response->body, true);

        $this->lastPaypalError = '';
        if (is_array($data)) {
            if (isset($data['error']['message'])) {
                $this->lastPaypalError = (string) $data['error']['message'];
            } elseif (isset($data['message'], $data['name'])) {
                $this->lastPaypalError = (string) $data['message'] . ' (' . (string) $data['name'] . ')';
            }
        }

        return is_array($data) ? $data : ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_PAYPAL_RESPONSE', 'Invalid response from PayPal.')]];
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
    private function paypalProductId(Registry $params): string
    {
        $cache = $this->cache();
        $id    = $cache === null ? '' : (string) $cache->get('pp_product');
        if ($id !== '') {
            return $id;
        }

        $res = $this->paypalRestRequest($params, 'POST', '/v1/catalogs/products', [
            'name' => 'CRM Recurring Gift',
            'type' => 'SERVICE',
        ]);
        $id = (string) ($res['id'] ?? '');
        if ($id !== '' && $cache !== null) {
            $cache->store($id, 'pp_product', 'crmpayments', 30 * 86400);
        }

        return $id;
    }

    /** Returns a billing plan ID for the given amount/frequency, creating it on first use. */
    private function paypalPlanId(Registry $params, float $amount, string $currency, string $freqKey): string
    {
        $currency = strtoupper($currency);
        $cacheKey = 'pp_plan_' . md5($amount . '|' . $currency . '|' . $freqKey);
        $cache    = $this->cache();
        $cached   = $cache === null ? null : $cache->get($cacheKey);
        $id       = is_string($cached) ? $cached : '';
        if ($id !== '') {
            return $id;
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
        if ($id !== '' && $cache !== null) {
            $cache->store($id, $cacheKey, 'crmpayments', 30 * 86400);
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
     * return_url, cancel_url, brand_name.
     */
    public function createPayPalSubscription(Registry $params, array $order): PaymentResult
    {
        if ((string) $params->get('payment_gateway', 'none') !== 'paypal_express') {
            throw new \RuntimeException(self::tr('LIB_CRMPAYMENTS_RECURRING_PAYPAL_GATEWAY', 'Recurring gifts via PayPal require the PayPal gateway.'));
        }

        $amount = round((float) ($order['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_INVALID_AMOUNT', 'Invalid subscription amount.'));
        }

        $freqKey = strtolower((string) ($order['frequency'] ?? 'monthly'));
        if (!in_array($freqKey, ['monthly', 'quarterly', 'yearly'], true)) {
            $freqKey = 'monthly';
        }

        $planId = $this->paypalPlanId($params, $amount, (string) ($order['currency'] ?? 'USD'), $freqKey);
        if ($planId === '') {
            $detail = $this->lastPaypalError !== '' ? ' — ' . $this->lastPaypalError : '';
            return new PaymentResult(false, false, '', '', 'GET', [], self::tr('LIB_CRMPAYMENTS_PAYPAL_PLAN_FAILED', 'Could not create a PayPal billing plan.') . $detail);
        }

        $body = [
            'plan_id'   => $planId,
            'custom_id' => substr((string) ($order['reference_id'] ?? ''), 0, 127),
            'subscriber' => [
                'email_address' => (string) ($order['customer_email'] ?? ''),
            ],
            'application_context' => [
                'brand_name'          => (string) ($order['brand_name'] ?? self::tr('LIB_CRMPAYMENTS_RECURRING_DONATION', 'Recurring Donation')),
                'locale'              => 'en-US',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action'         => 'SUBSCRIBE_NOW',
                'return_url'          => (string) ($order['return_url'] ?? ''),
                'cancel_url'          => (string) ($order['cancel_url'] ?? ''),
            ],
        ];

        $res      = $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions', $body);
        $subId    = (string) ($res['id'] ?? '');
        $approveUrl = $this->paypalLink($res, 'approve');

        if ($subId === '' || $approveUrl === '') {
            return new PaymentResult(false, false, '', '', 'GET', [], $this->paypalError($res, self::tr('LIB_CRMPAYMENTS_PAYPAL_SUB_FAILED', 'Could not start the PayPal subscription.')));
        }

        return new PaymentResult(false, true, $subId, $approveUrl, 'GET', [], '', $subId, '', '');
    }

    /** Fetches a PayPal subscription. Returns the decoded array or ['error' => ...]. */
    public function getPayPalSubscription(Registry $params, string $subscriptionId): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->paypalRestRequest($params, 'GET', '/v1/billing/subscriptions/' . $id);
    }

    /** Suspends billing on a PayPal subscription. */
    public function suspendPayPalSubscription(Registry $params, string $subscriptionId, string $reason = 'Donor request'): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/suspend', [
            'reason' => $reason,
        ]);
    }

    /** Reactivates a suspended PayPal subscription. */
    public function activatePayPalSubscription(Registry $params, string $subscriptionId): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/activate', [
            'reason' => 'Donor request',
        ]);
    }

    /** Cancels a PayPal subscription immediately (PayPal has no cancel-at-period-end). */
    public function cancelPayPalSubscription(Registry $params, string $subscriptionId, string $reason = 'Donor request'): array
    {
        $id = preg_replace('/[^A-Za-z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            return ['error' => ['message' => self::tr('LIB_CRMPAYMENTS_INVALID_SUBSCRIPTION_ID', 'Invalid subscription id.')]];
        }

        return $this->paypalRestRequest($params, 'POST', '/v1/billing/subscriptions/' . $id . '/cancel', [
            'reason' => $reason,
        ]);
    }

    private function mapResponse($response): PaymentResult
    {
        if ($response->isSuccessful()) {
            return new PaymentResult(
                true,
                false,
                (string) $response->getTransactionReference(),
                '',
                'GET',
                [],
                (string) $response->getMessage()
            );
        }

        if ($response->isRedirect()) {
            return new PaymentResult(
                false,
                true,
                (string) $response->getTransactionReference(),
                (string) $response->getRedirectUrl(),
                (string) $response->getRedirectMethod(),
                (array) $response->getRedirectData(),
                (string) $response->getMessage()
            );
        }

        return new PaymentResult(
            false,
            false,
            (string) $response->getTransactionReference(),
            '',
            'GET',
            [],
            (string) ($response->getMessage() ?: self::tr('LIB_CRMPAYMENTS_DECLINED', 'Payment declined by gateway.'))
        );
    }
}