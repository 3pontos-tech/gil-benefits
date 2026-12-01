<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\DTOs;

/**
 * `reference` identifies the payment on our side (the subscription id at the gateway);
 * `clientSecret` is what the gateway's script needs to confirm the card in the browser.
 */
final readonly class EmbeddedPayment
{
    public function __construct(
        public string $reference,
        public string $clientSecret,
        public int $amountCents,
    ) {}
}
