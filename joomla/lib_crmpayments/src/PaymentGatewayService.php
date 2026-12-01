<?php

/**
 * @copyright  Copyright (C) 2026 Alliance.biz. All rights reserved.
 * @license    GNU General Public License version 2 or later; SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Alliance\Library\CrmPayments;

defined('_JEXEC') or die;

use Joomla\Registry\Registry;
use Joomla\CMS\Language\Text;
use Omnipay\Common\GatewayInterface;
use Omnipay\Omnipay;

class PaymentGatewayService
{
    private static bool $autoloaded = false;

    private static function bootAutoloader(): void
    {
        if (self::$autoloaded) {
            return;
        }

        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new \RuntimeException(Text::_('LIB_CRMPAYMENTS_VENDOR_AUTLOADER_MISSING'));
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
                throw new \RuntimeException(Text::_('LIB_CRMPAYMENTS_NO_GATEWAY'));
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
            'description'   => (string) ($order['description'] ?? Text::_('LIB_CRMPAYMENTS_ONLINE_PAYMENT')),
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
            (string) ($response->getMessage() ?: Text::_('LIB_CRMPAYMENTS_DECLINED'))
        );
    }
}