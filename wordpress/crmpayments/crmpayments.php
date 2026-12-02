<?php
/**
 * Plugin Name: CRM Payments
 * Description: Shared payment gateway library (Stripe, PayPal Express) used by the CRMEvent and CRMFund Donate plugins.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

define('CRMPAYMENTS_VERSION', '1.0.0');

spl_autoload_register(static function ($class) {
    $prefix = 'Alliance\\Library\\CrmPayments\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
