<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;

/**
 * SSLCommerz hosted checkout (API v4).
 *
 *  - startCheckout(): POST /gwprocess/v4/api.php opens a session and returns GatewayPageURL, where the patient pays
 *    with bKash, Nagad, Rocket, a card or internet banking.
 *  - The patient's browser then posts to our success, fail or cancel URL, and SSLCommerz also calls the IPN URL
 *    server to server. None of these posts is trusted: validate() asks the validation API
 *    (/validator/api/validationserverAPI.php) with the val_id, and only "VALID" or "VALIDATED" counts.
 *
 * Only the store credentials and the patient's name, email and phone (required by SSLCommerz) are sent; never any
 * medical information. Card details are entered on SSLCommerz's page and never reach myDoc.
 */
class SslCommerzGateway implements PaymentGateway
{
    private const SANDBOX_URL = 'https://sandbox.sslcommerz.com';

    private const LIVE_URL = 'https://securepay.sslcommerz.com';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly ?string $storeId,
        private readonly ?string $storePassword,
        private readonly bool $sandbox = true,
        private readonly int $timeout = 15,
        private readonly int $connectTimeout = 5,
    ) {}

    public function name(): string
    {
        return 'sslcommerz';
    }

    public function isConfigured(): bool
    {
        return filled($this->storeId) && filled($this->storePassword);
    }

    public function startCheckout(Payment $payment, User $patient, array $callbackUrls): string
    {
        $this->ensureConfigured();

        try {
            $response = $this->http->asForm()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->post($this->baseUrl().'/gwprocess/v4/api.php', [
                    'store_id' => $this->storeId,
                    'store_passwd' => $this->storePassword,
                    'total_amount' => number_format((float) $payment->amount, 2, '.', ''),
                    'currency' => $payment->currency,
                    'tran_id' => $payment->transaction_id,
                    'success_url' => $callbackUrls['success'],
                    'fail_url' => $callbackUrls['fail'],
                    'cancel_url' => $callbackUrls['cancel'],
                    'ipn_url' => $callbackUrls['ipn'],
                    'cus_name' => $patient->name,
                    'cus_email' => $patient->email,
                    'cus_phone' => $patient->smsPhoneNumber(),
                    'cus_add1' => 'Bangladesh',
                    'cus_city' => 'Dhaka',
                    'cus_country' => 'Bangladesh',
                    'shipping_method' => 'NO',
                    'num_of_item' => 1,
                    'product_name' => 'Doctor consultation',
                    'product_category' => 'Healthcare',
                    'product_profile' => 'non-physical-goods',
                    'value_a' => $payment->getRouteKey(),
                ])
                ->throw();
        } catch (ConnectionException|RequestException) {
            throw new PaymentGatewayException('The payment gateway could not be reached. Please try again.');
        }

        $body = $response->json();
        $url = is_array($body) ? ($body['GatewayPageURL'] ?? null) : null;

        if (($body['status'] ?? null) !== 'SUCCESS' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentGatewayException('The payment gateway did not accept the payment request.');
        }

        return $url;
    }

    public function validate(string $validationId): GatewayValidation
    {
        $this->ensureConfigured();

        try {
            $response = $this->http
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->get($this->baseUrl().'/validator/api/validationserverAPI.php', [
                    'val_id' => $validationId,
                    'store_id' => $this->storeId,
                    'store_passwd' => $this->storePassword,
                    'v' => 1,
                    'format' => 'json',
                ])
                ->throw();
        } catch (ConnectionException|RequestException) {
            throw new PaymentGatewayException('The payment gateway could not confirm the payment. Please try again.');
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new PaymentGatewayException('The payment gateway answered unreadably.');
        }

        if (! in_array($body['status'] ?? null, ['VALID', 'VALIDATED'], true)) {
            return GatewayValidation::invalid('The payment gateway did not confirm this payment.');
        }

        // Paid in another currency (an international card), SSLCommerz converts: currency_type and currency_amount
        // are what the merchant asked for, which is what must match.
        return new GatewayValidation(
            valid: true,
            transactionId: isset($body['tran_id']) ? (string) $body['tran_id'] : null,
            amount: isset($body['currency_amount']) ? (string) $body['currency_amount'] : (isset($body['amount']) ? (string) $body['amount'] : null),
            currency: isset($body['currency_type']) ? (string) $body['currency_type'] : (isset($body['currency']) ? (string) $body['currency'] : null),
            validationId: isset($body['val_id']) ? (string) $body['val_id'] : $validationId,
            cardType: isset($body['card_type']) ? mb_substr((string) $body['card_type'], 0, 50) : null,
            bankTransactionId: isset($body['bank_tran_id']) ? mb_substr((string) $body['bank_tran_id'], 0, 100) : null,
            risky: (string) ($body['risk_level'] ?? '0') === '1',
        );
    }

    private function baseUrl(): string
    {
        return $this->sandbox ? self::SANDBOX_URL : self::LIVE_URL;
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException('Online payment is not available.');
        }
    }
}
