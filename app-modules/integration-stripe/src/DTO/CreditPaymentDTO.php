<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe\DTO;

/**
 * A one-off Payment Intent for credits: no mandate, no saved card, no recurrence. Since API
 * version 2026-09-30.endive a Payment Intent no longer takes `payment_method_types`; the
 * methods go in `allowed_payment_method_types`. `receipt_email` makes Stripe send its own
 * receipt (ADR embedded-checkout D8).
 */
final readonly class CreditPaymentDTO
{
    public const string KIND = 'credits';

    public function __construct(
        public string $customerId,
        public int $amountCents,
        public string $currency,
        public bool $acceptsPix,
        public int $quantity,
        public ?string $receiptEmail = null,
    ) {}

    /**
     * @return array{customer: string, amount: int, currency: string, allowed_payment_method_types: list<string>, description: string, metadata: array<string, string>, receipt_email?: string}
     */
    public function toArray(): array
    {
        return array_filter([
            'receipt_email' => $this->receiptEmail,
        ]) + [
            'customer' => $this->customerId,
            'amount' => $this->amountCents,
            'currency' => $this->currency,
            'allowed_payment_method_types' => $this->acceptsPix ? ['card', 'pix'] : ['card'],
            'description' => sprintf('%d crédito(s) de consultoria', $this->quantity),
            'metadata' => ['kind' => self::KIND, 'quantity' => (string) $this->quantity],
        ];
    }
}
