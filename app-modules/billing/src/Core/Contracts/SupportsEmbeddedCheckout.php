<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Contracts;

use App\Models\Users\User;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\DTOs\PaymentReceipt;
use TresPontosTech\Billing\Core\DTOs\PixCharge;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\Enums\EmbeddedPaymentStateEnum;
use TresPontosTech\Billing\Core\Exceptions\PaymentAlreadyMadeException;
use TresPontosTech\Company\Models\Company;

/**
 * Paying inside our own page: the card fields belong to the gateway's script, the Pix
 * screen is ours. Access is still granted only by the gateway's webhook, never by the
 * browser saying the payment went through.
 */
interface SupportsEmbeddedCheckout
{
    /**
     * `CheckoutData::$metadata` key with the e-mail the buyer chose for this purchase. The
     * account e-mail stays the login; the receipt goes to this one.
     */
    public const string RECEIPT_EMAIL = 'receipt_email';

    public function publishableKey(): ?string;

    /**
     * Pix has a ceiling per payment; above it the page offers card only.
     */
    public function offersPix(int $amountCents): bool;

    /**
     * A subscription paid by Pix also authorizes the monthly charges (a mandate), which the
     * gateway may not accept even when it takes a one-off Pix.
     */
    public function offersPixOnSubscription(int $amountCents): bool;

    /**
     * Opens the subscription unpaid and returns what the browser needs to pay it. Given the
     * reference of a payment this page already opened, returns that one while it is still
     * unpaid, so paying again or switching to Pix never opens a second subscription. Refuses
     * when a payment of the billable (this one or one opened elsewhere: another tab, another
     * device) was already made and only the webhook is missing.
     *
     * @throws PaymentAlreadyMadeException
     */
    public function startSubscriptionPayment(Company|User $billable, CheckoutData $data, ?string $openPaymentReference = null): EmbeddedPayment;

    /**
     * Works for any payment this driver opened for the billable (subscription or one-off).
     */
    public function generatePix(Company|User $billable, string $paymentReference, PixPayer $payer): PixCharge;

    /**
     * Lets a reloaded page show the real state instead of offering to pay again.
     */
    public function paymentState(Company|User $billable, string $paymentReference): EmbeddedPaymentStateEnum;

    /**
     * Read only after our row is active, so the payment is already confirmed by the webhook.
     */
    public function paymentReceipt(Company|User $billable, string $paymentReference): PaymentReceipt;
}
