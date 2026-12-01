<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe\DTO;

use TresPontosTech\Billing\Core\DTOs\PixPayer;

/**
 * Confirms the open payment as Pix on the server. Stripe answers with the QR code and the
 * copy-and-paste code in `next_action`, which our page draws itself.
 */
final readonly class PixConfirmationDTO
{
    public function __construct(
        public PixPayer $payer,
        public int $expiresAfterSeconds,
        public bool $savesMandate = true,
    ) {}

    /**
     * `mandate_data` is required when the payment saves the Pix Automático mandate for the
     * renewals; a one-off payment (credits) has no mandate to accept.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $confirmation = [
            'payment_method_data' => [
                'type' => 'pix',
                'billing_details' => [
                    'name' => $this->payer->name,
                    'email' => $this->payer->email,
                    'tax_id' => $this->payer->taxId,
                ],
            ],
            'payment_method_options' => [
                'pix' => ['expires_after_seconds' => $this->expiresAfterSeconds],
            ],
        ];

        if ($this->savesMandate) {
            $confirmation['mandate_data'] = [
                'customer_acceptance' => [
                    'type' => 'online',
                    'online' => [
                        'ip_address' => $this->payer->ipAddress,
                        'user_agent' => $this->payer->userAgent,
                    ],
                ],
            ];
        }

        return $confirmation;
    }
}
