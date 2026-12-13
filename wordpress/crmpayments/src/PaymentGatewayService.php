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
        $args = [
            'method'  => $method,
            'timeout' => 45,
            'headers' => ['Authorization' => 'Bearer ' . trim((string) $params->get('stripe_secret_key', ''))],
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
}
