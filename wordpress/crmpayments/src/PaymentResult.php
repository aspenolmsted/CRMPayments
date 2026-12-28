<?php

/**
 * @copyright  Copyright (C) 2026 Alliance.biz. All rights reserved.
 * @license    GNU General Public License version 2 or later; SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Alliance\Library\CrmPayments;

defined('ABSPATH') || exit;

final class PaymentResult
{
    public bool $isSuccessful;
    public bool $isRedirect;
    public string $transactionReference;
    public string $redirectUrl;
    public string $redirectMethod;
    public array $redirectData;
    public string $message;
    public string $subscriptionId;
    public string $clientSecret;
    public string $customerId;

    public function __construct(
        bool $isSuccessful,
        bool $isRedirect = false,
        string $transactionReference = '',
        string $redirectUrl = '',
        string $redirectMethod = 'GET',
        array $redirectData = [],
        string $message = '',
        string $subscriptionId = '',
        string $clientSecret = '',
        string $customerId = ''
    ) {
        $this->isSuccessful         = $isSuccessful;
        $this->isRedirect           = $isRedirect;
        $this->transactionReference = $transactionReference;
        $this->redirectUrl          = $redirectUrl;
        $this->redirectMethod       = $redirectMethod;
        $this->redirectData         = $redirectData;
        $this->message              = $message;
        $this->subscriptionId       = $subscriptionId;
        $this->clientSecret         = $clientSecret;
        $this->customerId           = $customerId;
    }
}