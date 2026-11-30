<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Enums;

/**
 * Where a payment opened by our page stands at the gateway, read again when the page loads.
 */
enum EmbeddedPaymentStateEnum: string
{
    /** Still waiting for the buyer: paying again reuses it and charges once. */
    case Open = 'open';

    /**
     * The last attempt failed and the payment waits for another one: a Pix that expired, or a
     * payment (and, for a subscription, the Pix Automático authorization) the bank refused.
     * Confirming it again opens a new attempt on the same payment.
     */
    case Failed = 'failed';

    /** Paid or being processed by the bank; only the webhook is missing. */
    case Processing = 'processing';

    /** Expired or cancelled: a new payment has to be opened. */
    case Closed = 'closed';
}
