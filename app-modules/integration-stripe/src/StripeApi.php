<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe;

use Stripe\Checkout\Session;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Subscription;
use Stripe\Util\ApiVersion;
use TresPontosTech\IntegrationStripe\DTO\CheckoutSessionDTO;
use TresPontosTech\IntegrationStripe\DTO\CouponDTO;
use TresPontosTech\IntegrationStripe\DTO\CreditPaymentDTO;
use TresPontosTech\IntegrationStripe\DTO\PixConfirmationDTO;
use TresPontosTech\IntegrationStripe\DTO\SubscriptionPaymentDTO;
use TresPontosTech\IntegrationStripe\Exceptions\StripeCheckoutException;

/**
 * The only class that calls Stripe. Keeps the surface the adapter, the webhook handler
 * and the plan command need, so tests swap it for FakeStripeApi and never reach the network.
 */
class StripeApi
{
    public function __construct(
        private readonly StripeClient $client,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function createCustomer(array $params): string
    {
        return $this->client->customers->create($params)->id;
    }

    public function createCheckoutSession(CheckoutSessionDTO $session): Session
    {
        return $this->client->checkout->sessions->create($session->toArray());
    }

    public function retrieveCheckoutSession(string $id): Session
    {
        return $this->client->checkout->sessions->retrieve($id);
    }

    public function createCoupon(CouponDTO $coupon): string
    {
        return $this->client->coupons->create($coupon->toArray())->id;
    }

    public function createPortalSession(string $customerId, string $returnUrl, ?string $configuration): string
    {
        return $this->client->billingPortal->sessions->create(array_filter([
            'customer' => $customerId,
            'return_url' => $returnUrl,
            'configuration' => $configuration,
        ]))->url;
    }

    /**
     * Pinned to the SDK's API version, so the payloads keep the shape the handler reads.
     *
     * @param  list<string>  $events
     * @return array{id: string, secret: string}
     */
    public function createWebhookEndpoint(string $url, array $events): array
    {
        $endpoint = $this->client->webhookEndpoints->create([
            'url' => $url,
            'enabled_events' => $events,
            'api_version' => ApiVersion::CURRENT,
        ]);

        return ['id' => $endpoint->id, 'secret' => (string) $endpoint->secret];
    }

    public function retrieveSubscription(string $id): Subscription
    {
        return $this->client->subscriptions->retrieve($id);
    }

    public function createSubscription(SubscriptionPaymentDTO $subscription): Subscription
    {
        return $this->client->subscriptions->create($subscription->toArray());
    }

    public function retrieveSubscriptionWithPayment(string $id): Subscription
    {
        return $this->client->subscriptions->retrieve($id, ['expand' => ['latest_invoice.confirmation_secret']]);
    }

    /**
     * Since API version 2025-03-31 the invoice no longer points at its payment intent; it is
     * read through the invoice payments.
     */
    public function invoicePaymentIntent(string $invoiceId): PaymentIntent
    {
        $payments = $this->client->invoicePayments->all([
            'invoice' => $invoiceId,
            'expand' => ['data.payment.payment_intent'],
        ]);

        $intent = $payments->data[0]->payment->payment_intent ?? null;

        throw_unless($intent instanceof PaymentIntent, StripeCheckoutException::class, 'The invoice has no payment intent.');

        return $intent;
    }

    public function confirmPix(string $paymentIntentId, PixConfirmationDTO $confirmation): PaymentIntent
    {
        return $this->client->paymentIntents->confirm($paymentIntentId, $confirmation->toArray());
    }

    public function retrieveSubscriptionForReceipt(string $id): Subscription
    {
        return $this->client->subscriptions->retrieve($id, ['expand' => ['latest_invoice', 'default_payment_method']]);
    }

    /**
     * The next invoice as Stripe would charge it, discounts of the coming cycle included.
     */
    public function nextInvoiceAmount(string $subscriptionId): int
    {
        return $this->client->invoices->createPreview(['subscription' => $subscriptionId])->amount_due;
    }

    /**
     * @param  array<string, string>  $metadata
     */
    public function updateSubscriptionMetadata(string $subscriptionId, array $metadata): void
    {
        $this->client->subscriptions->update($subscriptionId, ['metadata' => $metadata]);
    }

    public function createPaymentIntent(CreditPaymentDTO $payment): PaymentIntent
    {
        return $this->client->paymentIntents->create($payment->toArray());
    }

    public function retrievePaymentIntent(string $id): PaymentIntent
    {
        return $this->client->paymentIntents->retrieve($id);
    }

    /**
     * Expands the payment method and the charge, which the receipt needs (card ending,
     * receipt page).
     */
    public function retrievePaymentIntentForReceipt(string $id): PaymentIntent
    {
        return $this->client->paymentIntents->retrieve($id, ['expand' => ['payment_method', 'latest_charge']]);
    }

    public function cancelAtPeriodEnd(string $subscriptionId): void
    {
        $this->client->subscriptions->update($subscriptionId, ['cancel_at_period_end' => true]);
    }

    /**
     * @param  array<string, string>  $metadata
     */
    public function createProduct(string $name, array $metadata): string
    {
        return $this->client->products->create(['name' => $name, 'metadata' => $metadata])->id;
    }

    /**
     * A monthly recurring price.
     *
     * @param  array<string, string>  $metadata
     */
    public function createMonthlyPrice(string $productId, int $unitAmount, string $currency, array $metadata): string
    {
        return $this->client->prices->create([
            'product' => $productId,
            'currency' => $currency,
            'unit_amount' => $unitAmount,
            'recurring' => ['interval' => 'month'],
            'metadata' => $metadata,
        ])->id;
    }
}
