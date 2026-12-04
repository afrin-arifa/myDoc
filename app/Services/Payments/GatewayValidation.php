<?php

namespace App\Services\Payments;

/**
 * What the gateway's validation service says about a transaction. Only "valid" results with a matching transaction
 * id, amount and currency may mark a payment paid; "risky" ones are kept for an administrator to check.
 */
final readonly class GatewayValidation
{
    public function __construct(
        public bool $valid,
        public ?string $transactionId,
        public ?string $amount,
        public ?string $currency,
        public ?string $validationId = null,
        public ?string $cardType = null,
        public ?string $bankTransactionId = null,
        public bool $risky = false,
        public ?string $message = null,
    ) {}

    public static function invalid(string $message): self
    {
        return new self(false, null, null, null, message: $message);
    }
}
