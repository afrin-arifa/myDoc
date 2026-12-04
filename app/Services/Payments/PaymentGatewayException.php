<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * The gateway refused a request or could not be reached. The message is generic and safe to store and show.
 */
class PaymentGatewayException extends RuntimeException {}
