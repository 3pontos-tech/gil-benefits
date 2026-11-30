<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Contracts;

use App\Models\Users\User;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\DTOs\PaymentReceipt;
use TresPontosTech\Billing\Core\DTOs\PixCharge;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Company\Models\Company;

/**
 * Paying inside our own page: the card fields belong to the gateway's script, the Pix
 * screen is ours. Access is still granted only by the gateway's webhook, never by the
 * browser saying the payment went through.
 */
interface SupportsEmbeddedCheckout
{
    public function publishableKey(): ?string;

    /**
     * Opens the subscription unpaid and returns what the browser needs to pay it. Given the
     * reference of a payment this page already opened, returns that one while it is still
     * unpaid, so paying again or switching to Pix never opens a second subscription.
     */
    public function startSubscriptionPayment(Company|User $billable, CheckoutData $data, ?string $openPaymentReference = null): EmbeddedPayment;

    public function generatePix(Company|User $billable, string $paymentReference, PixPayer $payer): PixCharge;

    /**
     * Read only after our row is active, so the payment is already confirmed by the webhook.
     */
    public function paymentReceipt(Company|User $billable, string $paymentReference): PaymentReceipt;
}
