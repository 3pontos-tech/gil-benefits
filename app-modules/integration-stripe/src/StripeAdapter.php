<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe;

use App\Models\Users\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Stripe\Charge;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\PaymentMethod;
use Stripe\Subscription as StripeSubscription;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\Contracts\SupportsCheckoutDiscount;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\Contracts\SupportsLimitedDurationDiscount;
use TresPontosTech\Billing\Core\Contracts\SupportsSubscriptionCancellation;
use TresPontosTech\Billing\Core\DTOs\BillingPortal;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\CheckoutDiscount;
use TresPontosTech\Billing\Core\DTOs\CreateBillingCustomerDto;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\DTOs\PaymentReceipt;
use TresPontosTech\Billing\Core\DTOs\PixCharge;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\DTOs\SubscriptionDTO;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Enums\EmbeddedPaymentStateEnum;
use TresPontosTech\Billing\Core\Enums\SeatPricingTierEnum;
use TresPontosTech\Billing\Core\Events\Customer\BillingCustomerRegistered;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionCreated;
use TresPontosTech\Billing\Core\Exceptions\PaymentAlreadyMadeException;
use TresPontosTech\Billing\Core\Models\BillingCustomer;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Contracts\SupportsCreditPurchase;
use TresPontosTech\Credits\Contracts\SupportsEmbeddedCreditPurchase;
use TresPontosTech\Credits\DTOs\CreditOrderDTO;
use TresPontosTech\Credits\Enums\CreditOrderStatusEnum;
use TresPontosTech\Credits\Events\CreditOrderPlaced;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\IntegrationStripe\DTO\CheckoutLineItemDTO;
use TresPontosTech\IntegrationStripe\DTO\CheckoutSessionDTO;
use TresPontosTech\IntegrationStripe\DTO\CouponDTO;
use TresPontosTech\IntegrationStripe\DTO\CreditPaymentDTO;
use TresPontosTech\IntegrationStripe\DTO\PixConfirmationDTO;
use TresPontosTech\IntegrationStripe\DTO\SubscriptionPaymentDTO;
use TresPontosTech\IntegrationStripe\Exceptions\StripeCheckoutException;

/**
 * Stripe implementation of BillingContract, through hosted Checkout and the customer portal.
 *
 * Prices come from our tables, never the other way round: a company pays its seat tier
 * inline, a person pays the catalog price created by `stripe:plan:create`, and credits
 * are charged inline at `credits.price_in_cents`.
 */
final readonly class StripeAdapter implements BillingContract, SupportsCheckoutDiscount, SupportsCreditPurchase, SupportsEmbeddedCheckout, SupportsEmbeddedCreditPurchase, SupportsLimitedDurationDiscount, SupportsSubscriptionCancellation
{
    private const int UNPAID_SUBSCRIPTION_LIFETIME_HOURS = 23;

    public function __construct(
        private StripeApi $api,
    ) {}

    /**
     * No-op on purpose: the panels call this on every request, and a Stripe customer is
     * only worth creating for someone who pays. It is created at the first checkout or
     * credit purchase instead.
     */
    public function ensureCustomerExists(Company|User $billable): void {}

    /**
     * Writes the pending row before sending the buyer to Stripe, keyed by a reference that
     * travels in the subscription metadata. The webhook moves that row to the `sub_…` id
     * once Stripe reports the subscription, so a checkout never leaves two rows behind.
     *
     * The Pix Automático mandate caps every charge, so it is the full price, never the
     * discounted one: when the discount ends the next charge must still fit under it.
     */
    public function createCheckout(Company|User $billable, CheckoutData $data): string
    {
        $price = Price::query()
            ->where('provider_price_id', $data->priceId)
            ->with('plan')
            ->firstOrFail();

        $fullAmountCents = $this->subscriptionAmountInCents($price, $data);
        $reference = 'checkout_' . Str::uuid()->toString();

        $session = $this->api->createCheckoutSession(CheckoutSessionDTO::subscription(
            customerId: $this->customerFor($billable),
            reference: $reference,
            lineItem: $this->subscriptionLineItem($price, $data),
            successUrl: $data->successUrl,
            cancelUrl: $data->cancelUrl,
            pixMandateCents: $this->subscriptionAcceptsPix($fullAmountCents) ? $fullAmountCents : null,
            couponId: $this->couponFor($data->discount, $fullAmountCents),
        ));

        event(new SubscriptionCreated(new SubscriptionDTO(
            billableType: $billable->getMorphClass(),
            billableId: $billable->getKey(),
            subscriptionExternalId: $reference,
            status: Subscription::STATUS_PENDING,
            planExternalId: $price->provider_price_id,
            planSlug: $price->plan->slug,
            quantity: $data->quantity,
            endsAt: null,
            discount: $data->discount,
        )));

        return (string) $session->url;
    }

    public function publishableKey(): ?string
    {
        $key = config('stripe.key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function offersPix(int $amountCents): bool
    {
        return $this->acceptsPix($amountCents);
    }

    public function offersPixOnSubscription(int $amountCents): bool
    {
        return $this->subscriptionAcceptsPix($amountCents);
    }

    /**
     * The pending row is keyed by the `sub_…` id from the start: the subscription exists
     * before the buyer pays, so there is no checkout reference to move later. Only catalog
     * prices are sold here; seats are not part of the embedded checkout.
     */
    public function startSubscriptionPayment(Company|User $billable, CheckoutData $data, ?string $openPaymentReference = null): EmbeddedPayment
    {
        throw_if($data->isMetered, StripeCheckoutException::class, 'The embedded checkout sells catalog prices only.');

        $price = Price::query()
            ->where('provider_price_id', $data->priceId)
            ->with('plan')
            ->firstOrFail();

        $metadata = $this->receiptMetadata($data);
        $openPayment = $openPaymentReference === null ? null : $this->openSubscriptionPayment($billable, $openPaymentReference, $metadata);

        if ($openPayment instanceof EmbeddedPayment) {
            return $openPayment;
        }

        $this->refuseWhenAnotherPaymentWasMade($billable);

        $fullAmountCents = $this->subscriptionAmountInCents($price, $data);

        $subscription = $this->api->createSubscription(new SubscriptionPaymentDTO(
            customerId: $this->customerFor($billable),
            lineItem: CheckoutLineItemDTO::catalog($price->provider_price_id, $data->quantity),
            pixMandateCents: $this->subscriptionAcceptsPix($fullAmountCents) ? $fullAmountCents : null,
            couponId: $this->couponFor($data->discount, $fullAmountCents),
            metadata: $metadata,
        ));

        event(new SubscriptionCreated(new SubscriptionDTO(
            billableType: $billable->getMorphClass(),
            billableId: $billable->getKey(),
            subscriptionExternalId: $subscription->id,
            status: Subscription::STATUS_PENDING,
            planExternalId: $price->provider_price_id,
            planSlug: $price->plan->slug,
            quantity: $data->quantity,
            endsAt: null,
            discount: $data->discount,
        )));

        return $this->embeddedPayment($subscription);
    }

    public function generatePix(Company|User $billable, string $paymentReference, PixPayer $payer): PixCharge
    {
        $isCreditPayment = $this->isCreditPayment($paymentReference);

        $intent = $this->api->confirmPix(
            $isCreditPayment
                ? (string) $this->ownPendingCreditOrder($billable, $paymentReference)->checkout_id
                : $this->subscriptionPaymentIntent($this->ownPendingSubscriptionId($billable, $paymentReference))->id,
            new PixConfirmationDTO($payer, (int) config('stripe.pix_expires_after_seconds'), savesMandate: ! $isCreditPayment),
        );

        $qrCode = ($intent->next_action?->toArray()['pix_display_qr_code'] ?? []) + ['data' => null, 'image_url_svg' => null, 'expires_at' => null];

        throw_unless(
            is_string($qrCode['data']) && is_string($qrCode['image_url_svg']) && is_int($qrCode['expires_at']),
            StripeCheckoutException::class,
            'Stripe returned no Pix QR code.',
        );

        return new PixCharge(
            copyPasteCode: $qrCode['data'],
            qrCodeSvgUrl: $qrCode['image_url_svg'],
            expiresAt: $this->stripeDate($qrCode['expires_at']),
        );
    }

    public function paymentReceipt(Company|User $billable, string $paymentReference): PaymentReceipt
    {
        if ($this->isCreditPayment($paymentReference)) {
            return $this->creditReceipt($billable, $paymentReference);
        }

        $subscriptionId = $billable->subscriptions()
            ->where('stripe_id', $paymentReference)
            ->firstOrFail()
            ->stripe_id;

        $subscription = $this->api->retrieveSubscriptionForReceipt($subscriptionId);
        $invoice = $subscription->latest_invoice;

        throw_unless($invoice instanceof Invoice, StripeCheckoutException::class, 'The subscription was read without its invoice.');

        $paidAt = $invoice->status_transitions->paid_at ?? null;
        $periodEnd = $subscription->items->data[0]->current_period_end ?? null;

        return new PaymentReceipt(
            number: $invoice->number,
            amountPaidCents: $invoice->amount_paid,
            paidAt: $this->stripeDate(is_int($paidAt) ? $paidAt : now()->getTimestamp()),
            paymentMethod: $this->paymentMethodLabel($subscription->default_payment_method),
            nextChargeAt: is_int($periodEnd) && ! $subscription->cancel_at_period_end ? $this->stripeDate($periodEnd) : null,
            nextChargeCents: $subscription->cancel_at_period_end ? null : $this->api->nextInvoiceAmount($subscriptionId),
            paidWithPix: $subscription->default_payment_method instanceof PaymentMethod && $subscription->default_payment_method->type === 'pix',
            receiptUrl: $invoice->hosted_invoice_url,
            sentTo: $this->receiptEmail($subscription->metadata->toArray()),
        );
    }

    public function paymentState(Company|User $billable, string $paymentReference): EmbeddedPaymentStateEnum
    {
        if ($this->isCreditPayment($paymentReference)) {
            $order = $this->ownCreditOrder($billable, $paymentReference);

            return $order->isPaid()
                ? EmbeddedPaymentStateEnum::Processing
                : $this->intentState($this->api->retrievePaymentIntent($paymentReference));
        }

        $row = $billable->subscriptions()->where('stripe_id', $paymentReference)->firstOrFail();

        if ($row->stripe_status !== Subscription::STATUS_PENDING) {
            return $row->valid() ? EmbeddedPaymentStateEnum::Processing : EmbeddedPaymentStateEnum::Closed;
        }

        $subscription = $this->api->retrieveSubscription($paymentReference);

        return match ($subscription->status) {
            'active', 'trialing' => EmbeddedPaymentStateEnum::Processing,
            'incomplete' => $this->intentState($this->subscriptionPaymentIntent($paymentReference)),
            default => EmbeddedPaymentStateEnum::Closed,
        };
    }

    /**
     * A Payment Intent, not a hosted session: the order is keyed by the `pi_…` id, and the
     * webhook settles it on `payment_intent.succeeded`. Only the open payment of the same
     * quantity is reused; anything else opens a new order.
     */
    public function startCreditPayment(Company|User $billable, Company $company, int $quantity, ?string $openPaymentReference = null, ?string $receiptEmail = null): EmbeddedPayment
    {
        $order = new CreditOrderDTO(
            provider: BillingProviderEnum::Stripe,
            billable: $billable,
            company: $company,
            quantity: $quantity,
        );

        if ($openPaymentReference !== null && $this->isCreditPayment($openPaymentReference)) {
            $open = CreditOrder::query()
                ->whereMorphedTo('billable', $billable)
                ->where('checkout_id', $openPaymentReference)
                ->where('quantity', $quantity)
                ->where('status', CreditOrderStatusEnum::Pending)
                ->exists();
            $intent = $open ? $this->api->retrievePaymentIntent($openPaymentReference) : null;

            $state = $intent instanceof PaymentIntent ? $this->intentState($intent) : null;

            throw_if($state === EmbeddedPaymentStateEnum::Processing, PaymentAlreadyMadeException::class, $openPaymentReference);

            if ($intent instanceof PaymentIntent && in_array($state, [EmbeddedPaymentStateEnum::Open, EmbeddedPaymentStateEnum::Failed], true)) {
                return new EmbeddedPayment(reference: $intent->id, clientSecret: (string) $intent->client_secret, amountCents: $intent->amount);
            }
        }

        $intent = $this->api->createPaymentIntent(new CreditPaymentDTO(
            customerId: $this->customerFor($billable),
            amountCents: $order->amountCents(),
            currency: $this->currency(),
            acceptsPix: $this->acceptsPix($order->amountCents()),
            quantity: $quantity,
            receiptEmail: $receiptEmail,
        ));

        event(new CreditOrderPlaced($order->withCheckout($intent->id)));

        return new EmbeddedPayment(reference: $intent->id, clientSecret: (string) $intent->client_secret, amountCents: $intent->amount);
    }

    public function purchaseCredits(Company|User $billable, Company $company, int $quantity, string $successUrl, string $cancelUrl): string
    {
        $order = new CreditOrderDTO(
            provider: BillingProviderEnum::Stripe,
            billable: $billable,
            company: $company,
            quantity: $quantity,
        );

        $session = $this->api->createCheckoutSession(CheckoutSessionDTO::payment(
            customerId: $this->customerFor($billable),
            lineItem: CheckoutLineItemDTO::inline(
                productName: 'Crédito de consultoria',
                unitAmountCents: (int) config('credits.price_in_cents'),
                quantity: $quantity,
                currency: $this->currency(),
                monthly: false,
            ),
            successUrl: $successUrl,
            cancelUrl: $cancelUrl,
            acceptsPix: $this->acceptsPix($order->amountCents()),
        ));

        event(new CreditOrderPlaced($order->withCheckout($session->id)));

        return (string) $session->url;
    }

    public function checkoutOpensInNewTab(): bool
    {
        return false;
    }

    /**
     * Someone who never paid through Stripe has no customer there, so there are no invoices
     * or card to manage: the panel shows its own billing page instead of an empty portal.
     */
    public function billingPortal(Company|User $billable, string $returnUrl): BillingPortal
    {
        $customerId = BillingCustomer::getProviderCustomerId($billable, BillingProviderEnum::Stripe);

        if ($customerId === null) {
            return BillingPortal::internal();
        }

        $configuration = config('stripe.portal_configurations.' . ($billable instanceof Company ? 'company' : 'user'));

        return BillingPortal::external($this->api->createPortalSession($customerId, $returnUrl, $configuration));
    }

    /**
     * Cancels at the end of the paid period. The row stays `active` until the webhook brings
     * the end date, and access lasts until then.
     */
    public function cancelSubscription(Company|User $billable): void
    {
        $this->cancelCurrentSubscriptions($billable, except: null);
    }

    public function cancelSubscriptionsExcept(Company|User $billable, string $keptSubscriptionId): void
    {
        $this->cancelCurrentSubscriptions($billable, except: $keptSubscriptionId);
    }

    private function cancelCurrentSubscriptions(Company|User $billable, ?string $except): void
    {
        $billable->subscriptions()
            ->current()
            ->pluck('stripe_id')
            ->filter(fn (string $subscriptionId): bool => str_starts_with($subscriptionId, 'sub_') && $subscriptionId !== $except)
            ->each(fn (string $subscriptionId) => $this->api->cancelAtPeriodEnd($subscriptionId));
    }

    /**
     * A payment made in another tab or on another device is unknown to this page; its row is
     * still `pending` until the webhook arrives. Stripe expires an unpaid one after 23 hours,
     * so only rows younger than that are asked about.
     */
    private function refuseWhenAnotherPaymentWasMade(Company|User $billable): void
    {
        $billable->subscriptions()
            ->where('stripe_status', Subscription::STATUS_PENDING)
            ->where('created_at', '>=', now()->subHours(self::UNPAID_SUBSCRIPTION_LIFETIME_HOURS))
            ->pluck('stripe_id')
            ->filter(fn (string $subscriptionId): bool => str_starts_with($subscriptionId, 'sub_'))
            ->each(function (string $subscriptionId) use ($billable): void {
                throw_if(
                    $this->paymentState($billable, $subscriptionId) === EmbeddedPaymentStateEnum::Processing,
                    PaymentAlreadyMadeException::class,
                    $subscriptionId,
                );
            });
    }

    /**
     * Reads the stored id back after registering: when two checkouts race, billing keeps the
     * first customer, and both checkouts must charge that one.
     */
    private function customerFor(Company|User $billable): string
    {
        $customerId = BillingCustomer::getProviderCustomerId($billable, BillingProviderEnum::Stripe);

        if ($customerId !== null) {
            return $customerId;
        }

        $customerId = $this->api->createCustomer(array_filter([
            'name' => $billable->name,
            'email' => $billable instanceof User ? $billable->email : null,
            'metadata' => [
                'billable_type' => $billable->getMorphClass(),
                'billable_id' => (string) $billable->getKey(),
            ],
        ]));

        event(new BillingCustomerRegistered(
            CreateBillingCustomerDto::make($billable, BillingProviderEnum::Stripe, $customerId),
        ));

        return BillingCustomer::getProviderCustomerId($billable, BillingProviderEnum::Stripe) ?? $customerId;
    }

    /**
     * Only the payment this purchase opened: a subscription from an earlier visit may carry
     * another discount, so it is left for Stripe to expire. One already paid (the webhook
     * may still be on its way) is refused instead of replaced: a new one would charge twice.
     *
     * @param  array<string, string>  $metadata
     */
    private function openSubscriptionPayment(Company|User $billable, string $reference, array $metadata): ?EmbeddedPayment
    {
        $row = $billable->subscriptions()->where('stripe_id', $reference)->first();

        if ($row === null) {
            return null;
        }

        throw_if($row->stripe_status !== Subscription::STATUS_PENDING && $row->valid(), PaymentAlreadyMadeException::class, $reference);

        if ($row->stripe_status !== Subscription::STATUS_PENDING) {
            return null;
        }

        $subscription = $this->api->retrieveSubscriptionWithPayment($reference);

        throw_if(in_array($subscription->status, ['active', 'trialing'], true), PaymentAlreadyMadeException::class, $reference);

        if ($subscription->status !== 'incomplete') {
            return null;
        }

        $receiptEmail = $metadata[self::RECEIPT_EMAIL] ?? '';

        if (($subscription->metadata->toArray()[self::RECEIPT_EMAIL] ?? '') !== $receiptEmail) {
            $this->api->updateSubscriptionMetadata($reference, [self::RECEIPT_EMAIL => $receiptEmail]);
        }

        return $this->embeddedPayment($subscription);
    }

    private function isCreditPayment(string $paymentReference): bool
    {
        return str_starts_with($paymentReference, 'pi_');
    }

    private function ownCreditOrder(Company|User $billable, string $paymentIntentId): CreditOrder
    {
        return CreditOrder::query()
            ->whereMorphedTo('billable', $billable)
            ->where('provider', BillingProviderEnum::Stripe)
            ->where('checkout_id', $paymentIntentId)
            ->firstOrFail();
    }

    private function ownPendingCreditOrder(Company|User $billable, string $paymentIntentId): CreditOrder
    {
        $order = $this->ownCreditOrder($billable, $paymentIntentId);

        throw_if($order->isPaid(), StripeCheckoutException::class, 'The credit order is already paid.');

        return $order;
    }

    private function ownPendingSubscriptionId(Company|User $billable, string $paymentReference): string
    {
        return $billable->subscriptions()
            ->where('stripe_id', $paymentReference)
            ->where('stripe_status', Subscription::STATUS_PENDING)
            ->firstOrFail()
            ->stripe_id;
    }

    private function subscriptionPaymentIntent(string $subscriptionId): PaymentIntent
    {
        $invoice = $this->api->retrieveSubscription($subscriptionId)->latest_invoice;

        return $this->api->invoicePaymentIntent(is_string($invoice) ? $invoice : (string) $invoice?->id);
    }

    /**
     * `requires_action` is still open: a card waiting for the bank (3DS) that was abandoned,
     * or a Pix not paid yet; confirming again does not charge twice. A Pix that expires or is
     * refused goes back to `requires_payment_method` with the error of that attempt (checked in
     * test mode with `expire_immediately@`).
     */
    private function intentState(PaymentIntent $intent): EmbeddedPaymentStateEnum
    {
        return match (true) {
            in_array($intent->status, ['processing', 'succeeded'], true) => EmbeddedPaymentStateEnum::Processing,
            $intent->status === 'canceled' => EmbeddedPaymentStateEnum::Closed,
            $intent->status === 'requires_payment_method' && $intent->last_payment_error !== null => EmbeddedPaymentStateEnum::Failed,
            default => EmbeddedPaymentStateEnum::Open,
        };
    }

    private function creditReceipt(Company|User $billable, string $paymentIntentId): PaymentReceipt
    {
        $this->ownCreditOrder($billable, $paymentIntentId);
        $intent = $this->api->retrievePaymentIntentForReceipt($paymentIntentId);
        $charge = $intent->latest_charge;

        return new PaymentReceipt(
            number: null,
            amountPaidCents: $intent->amount_received ?: $intent->amount,
            paidAt: $this->stripeDate($charge instanceof Charge ? $charge->created : $intent->created),
            paymentMethod: $this->paymentMethodLabel($intent->payment_method, recurring: false),
            nextChargeAt: null,
            nextChargeCents: null,
            paidWithPix: $intent->payment_method instanceof PaymentMethod && $intent->payment_method->type === 'pix',
            receiptUrl: $charge instanceof Charge ? $charge->receipt_url : null,
        );
    }

    /**
     * @return array<string, string>
     */
    private function receiptMetadata(CheckoutData $data): array
    {
        $email = $data->metadata[self::RECEIPT_EMAIL] ?? null;

        return is_string($email) && $email !== '' ? [self::RECEIPT_EMAIL => $email] : [];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function receiptEmail(array $metadata): ?string
    {
        $email = $metadata[self::RECEIPT_EMAIL] ?? null;

        return is_string($email) && $email !== '' ? $email : null;
    }

    private function paymentMethodLabel(string|PaymentMethod|null $paymentMethod, bool $recurring = true): string
    {
        if (! $paymentMethod instanceof PaymentMethod) {
            return 'Pagamento aprovado';
        }

        return match ($paymentMethod->type) {
            'card' => sprintf('Cartão de crédito •••• %s', $paymentMethod->card?->last4),
            'pix' => $recurring ? 'Pix Automático' : 'Pix',
            default => 'Pagamento aprovado',
        };
    }

    private function stripeDate(int $timestamp): Carbon
    {
        return Date::createFromTimestamp($timestamp)->setTimezone(config('app.timezone'));
    }

    private function embeddedPayment(StripeSubscription $subscription): EmbeddedPayment
    {
        $invoice = $subscription->latest_invoice;

        throw_unless($invoice instanceof Invoice, StripeCheckoutException::class, 'The subscription was read without its invoice.');

        return new EmbeddedPayment(
            reference: $subscription->id,
            clientSecret: (string) $invoice->confirmation_secret?->client_secret,
            amountCents: $invoice->amount_due,
        );
    }

    private function subscriptionLineItem(Price $price, CheckoutData $data): CheckoutLineItemDTO
    {
        if (! $data->isMetered) {
            return CheckoutLineItemDTO::catalog($price->provider_price_id, $data->quantity);
        }

        return CheckoutLineItemDTO::inline(
            productName: $price->plan->name,
            unitAmountCents: $this->seatPriceInCents($data->quantity),
            quantity: $data->quantity,
            currency: $this->currency(),
            monthly: true,
        );
    }

    private function subscriptionAmountInCents(Price $price, CheckoutData $data): int
    {
        return $data->isMetered
            ? $this->seatPriceInCents($data->quantity) * $data->quantity
            : (int) $price->unit_amount_decimal * $data->quantity;
    }

    private function seatPriceInCents(int $seats): int
    {
        return (int) round(SeatPricingTierEnum::fromQuantity($seats)->pricePerSeat() * 100);
    }

    /**
     * Pix refuses a single payment above its limit, so a larger checkout offers card only.
     */
    private function acceptsPix(int $amountCents): bool
    {
        return $amountCents <= (int) config('stripe.pix_max_amount_cents');
    }

    /**
     * Off by default: the partner declines every Pix Automático mandate on our account while
     * the one-off Pix goes through (see ADR integration-stripe/2026-12-03-subscription-pix-off-until-mandates-are-accepted).
     */
    private function subscriptionAcceptsPix(int $amountCents): bool
    {
        return (bool) config('stripe.pix_recurring_enabled') && $this->acceptsPix($amountCents);
    }

    /**
     * The discount is ours (module `discounts`); Stripe only receives a single-use coupon
     * that mirrors it.
     */
    private function couponFor(?CheckoutDiscount $discount, int $fullAmountCents): ?string
    {
        if (! $discount instanceof CheckoutDiscount) {
            return null;
        }

        throw_if(
            $discount->apply($fullAmountCents) < CheckoutDiscount::MINIMUM_CHARGE_IN_CENTS,
            StripeCheckoutException::class,
            sprintf('Refusing a Stripe checkout discounted below %d cents.', CheckoutDiscount::MINIMUM_CHARGE_IN_CENTS),
        );

        return $this->api->createCoupon(CouponDTO::fromDiscount($discount, $this->currency()));
    }

    private function currency(): string
    {
        return (string) config('stripe.currency');
    }
}
