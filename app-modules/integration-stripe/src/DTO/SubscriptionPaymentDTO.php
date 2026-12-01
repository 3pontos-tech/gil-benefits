<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe\DTO;

/**
 * A subscription created unpaid for our own checkout page. `toArray()` is the only place
 * that knows the Stripe request shape.
 */
final readonly class SubscriptionPaymentDTO
{
    public function __construct(
        public string $customerId,
        public CheckoutLineItemDTO $lineItem,
        public ?int $pixMandateCents,
        public ?string $couponId,
        /** @var array<string, string> */
        public array $metadata = [],
    ) {}

    /**
     * `default_incomplete` leaves the first invoice open until the browser confirms it, and
     * `on_subscription` keeps the card (or the Pix Automático mandate) for the renewals. The
     * mandate caps every Pix charge of the subscription; null offers card only.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $paymentSettings = [
            'save_default_payment_method' => 'on_subscription',
            'payment_method_types' => $this->pixMandateCents === null ? ['card'] : ['card', 'pix'],
        ];

        if ($this->pixMandateCents !== null) {
            $paymentSettings['payment_method_options'] = [
                'pix' => [
                    'mandate_options' => [
                        'amount' => $this->pixMandateCents,
                        'payment_schedule' => 'monthly',
                    ],
                ],
            ];
        }

        $subscription = [
            'customer' => $this->customerId,
            'items' => [$this->lineItem->toArray()],
            'payment_behavior' => 'default_incomplete',
            'payment_settings' => $paymentSettings,
            'expand' => ['latest_invoice.confirmation_secret'],
        ];

        if ($this->couponId !== null) {
            $subscription['discounts'] = [['coupon' => $this->couponId]];
        }

        if ($this->metadata !== []) {
            $subscription['metadata'] = $this->metadata;
        }

        return $subscription;
    }
}
