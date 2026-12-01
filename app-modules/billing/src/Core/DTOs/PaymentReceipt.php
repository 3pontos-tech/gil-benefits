<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\DTOs;

use Illuminate\Support\Carbon;

/**
 * What the buyer sees on the welcome screen and in the receipt e-mail once the gateway
 * confirmed the payment. Nothing of it is stored on our side: it is read from the gateway
 * each time. `paymentMethod` is already a label ("Cartão de crédito •••• 4242", "Pix
 * Automático"); `receiptUrl` is the gateway's own page of the paid invoice, which stays
 * available after the e-mail. `sentTo` is the e-mail the buyer chose for this purchase, when
 * it is not the account's.
 */
final readonly class PaymentReceipt
{
    public function __construct(
        public ?string $number,
        public int $amountPaidCents,
        public Carbon $paidAt,
        public string $paymentMethod,
        public ?Carbon $nextChargeAt,
        public ?int $nextChargeCents,
        public bool $paidWithPix = false,
        public ?string $receiptUrl = null,
        public ?string $sentTo = null,
    ) {}
}
