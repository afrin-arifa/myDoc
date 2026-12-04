<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;

/**
 * Test double: records checkouts and answers validations from a table the test fills in.
 */
class FakePaymentGateway implements PaymentGateway
{
    /**
     * @var list<array{payment_id: int, transaction_id: string, amount: string, callback_urls: array<string, string>}>
     */
    public array $checkouts = [];

    /**
     * @var array<string, GatewayValidation>
     */
    public array $validations = [];

    public bool $failCheckout = false;

    public function name(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function startCheckout(Payment $payment, User $patient, array $callbackUrls): string
    {
        if ($this->failCheckout) {
            throw new PaymentGatewayException('The payment gateway did not accept the payment request.');
        }

        $this->checkouts[] = [
            'payment_id' => $payment->id,
            'transaction_id' => $payment->transaction_id,
            'amount' => (string) $payment->amount,
            'callback_urls' => $callbackUrls,
        ];

        return 'https://gateway.test/pay/'.$payment->transaction_id;
    }

    /**
     * Make the gateway confirm a transaction (or say something else about it) for the given validation id.
     */
    public function willValidate(string $validationId, GatewayValidation $validation): void
    {
        $this->validations[$validationId] = $validation;
    }

    public function validate(string $validationId): GatewayValidation
    {
        return $this->validations[$validationId] ?? GatewayValidation::invalid('Unknown validation id.');
    }
}
