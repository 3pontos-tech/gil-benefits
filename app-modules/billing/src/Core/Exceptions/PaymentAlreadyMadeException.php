<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Exceptions;

use RuntimeException;

/**
 * The gateway already took this payment and only the webhook is missing. Opening another one
 * would charge twice, so the page waits for the confirmation of this one instead.
 */
final class PaymentAlreadyMadeException extends RuntimeException
{
    public function __construct(public readonly string $paymentReference)
    {
        parent::__construct('The payment is already made; only the gateway confirmation is missing.');
    }
}
