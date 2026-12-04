<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;

/**
 * An online payment gateway with a hosted checkout page. The patient is sent to the gateway's page and comes back
 * to one of our callback URLs; the result is only trusted after validate() asks the gateway itself.
 */
interface PaymentGateway
{
    /**
     * Short stored name, e.g. "sslcommerz".
     */
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Open a checkout session for the pending payment and return the URL of the gateway's payment page.
     *
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $callbackUrls
     *
     * @throws PaymentGatewayException When the gateway refuses or cannot be reached.
     */
    public function startCheckout(Payment $payment, User $patient, array $callbackUrls): string;

    /**
     * Ask the gateway whether a transaction it reported really succeeded.
     *
     * @throws PaymentGatewayException When the gateway cannot be reached or answers unreadably.
     */
    public function validate(string $validationId): GatewayValidation;
}
