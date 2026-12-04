<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;

/**
 * No online payments configured (PAYMENT_DRIVER=none). Patients pay at the clinic.
 */
class NullPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function startCheckout(Payment $payment, User $patient, array $callbackUrls): string
    {
        throw new PaymentGatewayException('Online payment is not available.');
    }

    public function validate(string $validationId): GatewayValidation
    {
        throw new PaymentGatewayException('Online payment is not available.');
    }
}
