<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe\Testing;

use Stripe\Checkout\Session;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Subscription;
use Throwable;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\IntegrationStripe\DTO\CheckoutSessionDTO;
use TresPontosTech\IntegrationStripe\DTO\CouponDTO;
use TresPontosTech\IntegrationStripe\DTO\CreditPaymentDTO;
use TresPontosTech\IntegrationStripe\DTO\PixConfirmationDTO;
use TresPontosTech\IntegrationStripe\DTO\SubscriptionPaymentDTO;
use TresPontosTech\IntegrationStripe\StripeApi;

/**
 * In-memory StripeApi for tests: records every call and answers with canned objects.
 *
 *   $this->app->instance(StripeApi::class, $fake = new FakeStripeApi);
 */
final class FakeStripeApi extends StripeApi
{
    /** @var list<array<string, mixed>> */
    public array $customers = [];

    /** @var list<CheckoutSessionDTO> */
    public array $checkoutSessions = [];

    /** @var list<CouponDTO> */
    public array $coupons = [];

    /** @var list<array{customer: string, return_url: string, configuration: ?string}> */
    public array $portalSessions = [];

    /** @var list<string> */
    public array $cancelledAtPeriodEnd = [];

    /** @var list<array{name: string, metadata: array<string, string>}> */
    public array $products = [];

    /** @var list<array<string, mixed>> */
    public array $prices = [];

    /** @var list<array{url: string, events: list<string>}> */
    public array $webhookEndpoints = [];

    /** @var array<string, array<string, mixed>> */
    public array $subscriptions = [];

    /** @var array<string, array<string, mixed>> */
    public array $sessions = [];

    /** @var list<SubscriptionPaymentDTO> */
    public array $createdSubscriptions = [];

    /** @var list<array{payment_intent: string, confirmation: PixConfirmationDTO}> */
    public array $pixConfirmations = [];

    /** @var array<string, array<string, mixed>> */
    public array $paymentIntents = [];

    /** @var list<CreditPaymentDTO> */
    public array $createdPaymentIntents = [];

    /** Thrown once by the next subscription or payment created, to exercise rollbacks. */
    public ?Throwable $nextWriteFails = null;

    /** Answers the next Pix confirmation without a QR code, as Stripe would on an error. */
    public bool $nextPixWithoutQrCode = false;

    /** Thrown once by the next read, to exercise retries. */
    public ?Throwable $nextReadFails = null;

    private int $sequence = 0;

    public function __construct()
    {
        parent::__construct(new StripeClient);
    }

    public function createCustomer(array $params): string
    {
        $this->customers[] = $params;

        return 'cus_fake' . $this->next();
    }

    public function createCheckoutSession(CheckoutSessionDTO $session): Session
    {
        $this->checkoutSessions[] = $session;
        $id = 'cs_fake' . $this->next();

        return Session::constructFrom(['id' => $id, 'url' => 'https://checkout.stripe.test/' . $id]);
    }

    public function retrieveCheckoutSession(string $id): Session
    {
        $this->failIfAsked();

        return Session::constructFrom($this->sessions[$id] + ['id' => $id]);
    }

    public function createCoupon(CouponDTO $coupon): string
    {
        $this->coupons[] = $coupon;

        return 'coupon_fake' . $this->next();
    }

    public function createPortalSession(string $customerId, string $returnUrl, ?string $configuration): string
    {
        $this->portalSessions[] = ['customer' => $customerId, 'return_url' => $returnUrl, 'configuration' => $configuration];

        return 'https://billing.stripe.test/' . $customerId;
    }

    public function createWebhookEndpoint(string $url, array $events): array
    {
        $this->webhookEndpoints[] = ['url' => $url, 'events' => $events];

        return ['id' => 'we_fake' . $this->next(), 'secret' => 'whsec_fake'];
    }

    public function retrieveSubscription(string $id): Subscription
    {
        $this->failIfAsked();

        return Subscription::constructFrom($this->subscriptions[$id] + ['id' => $id]);
    }

    /**
     * The subscription is kept in `$subscriptions` as Stripe would answer it, with an open
     * first invoice, so a later read finds it.
     */
    /**
     * The first invoice charges what the catalog price says, as Stripe would.
     */
    public function createSubscription(SubscriptionPaymentDTO $subscription): Subscription
    {
        $this->failWriteIfAsked();
        $this->createdSubscriptions[] = $subscription;
        $id = 'sub_fake' . $this->next();
        $amountCents = $this->catalogAmountCents($subscription);

        $this->subscriptions[$id] = [
            'status' => 'incomplete',
            'metadata' => $subscription->metadata,
            'cancel_at_period_end' => false,
            'items' => ['object' => 'list', 'data' => [['current_period_end' => now()->addMonth()->getTimestamp()]]],
            'default_payment_method' => ['object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']],
            'latest_invoice' => [
                'object' => 'invoice',
                'id' => 'in_' . $id,
                'number' => 'FAKE-0001',
                'hosted_invoice_url' => 'https://invoice.stripe.test/in_' . $id,
                'amount_due' => $amountCents,
                'amount_paid' => $amountCents,
                'status_transitions' => ['paid_at' => now()->getTimestamp()],
                'confirmation_secret' => ['type' => 'payment_intent', 'client_secret' => 'pi_' . $id . '_secret_fake'],
            ],
        ];

        return $this->retrieveSubscription($id);
    }

    public function retrieveSubscriptionWithPayment(string $id): Subscription
    {
        return $this->retrieveSubscription($id);
    }

    public function retrieveSubscriptionForReceipt(string $id): Subscription
    {
        return $this->retrieveSubscription($id);
    }

    public function nextInvoiceAmount(string $subscriptionId): int
    {
        return (int) ($this->subscriptions[$subscriptionId]['latest_invoice']['amount_due'] ?? 0);
    }

    public function invoicePaymentIntent(string $invoiceId): PaymentIntent
    {
        $id = 'pi_' . substr($invoiceId, 3);

        return PaymentIntent::constructFrom(($this->paymentIntents[$id] ?? ['status' => 'requires_payment_method']) + ['id' => $id]);
    }

    /**
     * @param  array<string, string>  $metadata
     */
    public function updateSubscriptionMetadata(string $subscriptionId, array $metadata): void
    {
        $this->subscriptions[$subscriptionId]['metadata'] = array_filter(
            $metadata + ($this->subscriptions[$subscriptionId]['metadata'] ?? []),
            fn (string $value): bool => $value !== '',
        );
    }

    public function createPaymentIntent(CreditPaymentDTO $payment): PaymentIntent
    {
        $this->failWriteIfAsked();
        $this->createdPaymentIntents[] = $payment;
        $id = 'pi_fake' . $this->next();

        $this->paymentIntents[$id] = [
            'object' => 'payment_intent',
            'status' => 'requires_payment_method',
            'amount' => $payment->amountCents,
            'metadata' => $payment->toArray()['metadata'],
            'client_secret' => $id . '_secret_fake',
            'created' => now()->getTimestamp(),
            'payment_method' => ['object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']],
            'latest_charge' => ['object' => 'charge', 'id' => 'ch_' . $id, 'created' => now()->getTimestamp(), 'receipt_url' => 'https://receipt.stripe.test/' . $id],
        ];

        return $this->retrievePaymentIntent($id);
    }

    public function retrievePaymentIntent(string $id): PaymentIntent
    {
        $this->failIfAsked();

        return PaymentIntent::constructFrom($this->paymentIntents[$id] + ['id' => $id]);
    }

    public function retrievePaymentIntentForReceipt(string $id): PaymentIntent
    {
        return $this->retrievePaymentIntent($id);
    }

    public function confirmPix(string $paymentIntentId, PixConfirmationDTO $confirmation): PaymentIntent
    {
        $this->pixConfirmations[] = ['payment_intent' => $paymentIntentId, 'confirmation' => $confirmation];

        if ($this->nextPixWithoutQrCode) {
            $this->nextPixWithoutQrCode = false;

            return PaymentIntent::constructFrom(['id' => $paymentIntentId, 'status' => 'requires_payment_method']);
        }

        return PaymentIntent::constructFrom([
            'id' => $paymentIntentId,
            'status' => 'requires_action',
            'next_action' => [
                'type' => 'pix_display_qr_code',
                'pix_display_qr_code' => [
                    'data' => '00020101021226850014br.gov.bcb.pix-fake',
                    'image_url_svg' => 'https://qr.stripe.test/' . $paymentIntentId . '.svg',
                    'image_url_png' => 'https://qr.stripe.test/' . $paymentIntentId . '.png',
                    'expires_at' => now()->addSeconds($confirmation->expiresAfterSeconds)->getTimestamp(),
                ],
            ],
        ]);
    }

    public function cancelAtPeriodEnd(string $subscriptionId): void
    {
        $this->cancelledAtPeriodEnd[] = $subscriptionId;
    }

    public function createProduct(string $name, array $metadata): string
    {
        $this->products[] = ['name' => $name, 'metadata' => $metadata];

        return 'prod_fake' . $this->next();
    }

    public function createMonthlyPrice(string $productId, int $unitAmount, string $currency, array $metadata): string
    {
        $this->prices[] = ['product' => $productId, 'unit_amount' => $unitAmount, 'currency' => $currency, 'metadata' => $metadata];

        return 'price_fake' . $this->next();
    }

    private function catalogAmountCents(SubscriptionPaymentDTO $subscription): int
    {
        $unitAmount = Price::query()->where('provider_price_id', $subscription->lineItem->priceId)->value('unit_amount_decimal');

        return (int) ($unitAmount ?? $subscription->lineItem->unitAmountCents ?? 0) * $subscription->lineItem->quantity;
    }

    private function failWriteIfAsked(): void
    {
        $error = $this->nextWriteFails;
        $this->nextWriteFails = null;

        throw_if($error instanceof Throwable, $error);
    }

    private function failIfAsked(): void
    {
        $error = $this->nextReadFails;
        $this->nextReadFails = null;

        throw_if($error instanceof Throwable, $error);
    }

    private function next(): string
    {
        return (string) ++$this->sequence;
    }
}
