<?php

declare(strict_types=1);

use App\Models\Users\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;
use TresPontosTech\IntegrationStripe\Exceptions\StripeCheckoutException;
use TresPontosTech\IntegrationStripe\StripeAdapter;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;

beforeEach(function (): void {
    config([
        'stripe.key' => 'pk_test_flamma',
        'stripe.currency' => 'brl',
        'stripe.pix_max_amount_cents' => 1_500_000,
        'stripe.pix_recurring_enabled' => true,
        'stripe.pix_expires_after_seconds' => 1800,
    ]);

    $this->freezeTime();
    $this->api = new FakeStripeApi;
    $this->adapter = new StripeAdapter($this->api);
    $this->user = User::factory()->create();

    $plan = Plan::factory()->create(['name' => 'Gold', 'slug' => 'stripe-gold', 'provider' => BillingProviderEnum::Stripe]);
    Price::factory()->for($plan, 'plan')->create(['provider_price_id' => 'price_gold', 'unit_amount_decimal' => 25_000]);
});

function embeddedCheckoutData(bool $isMetered = false): CheckoutData
{
    return new CheckoutData(
        planSlug: 'stripe-gold',
        priceId: 'price_gold',
        isMetered: $isMetered,
        quantity: 1,
        trialDays: null,
        allowPromotionCodes: false,
        collectTaxIds: false,
        successUrl: 'https://app.test/ok',
        cancelUrl: 'https://app.test/cancel',
    );
}

function pixPayer(): PixPayer
{
    return new PixPayer(
        name: 'Pessoa Teste',
        email: 'pessoa@example.com',
        taxId: '52998224725',
        ipAddress: '203.0.113.10',
        userAgent: 'Browser/1.0',
    );
}

it('reads the publishable key from the environment', function (): void {
    expect($this->adapter)->toBeInstanceOf(SupportsEmbeddedCheckout::class)
        ->and($this->adapter->publishableKey())->toBe('pk_test_flamma');

    config(['stripe.key' => '']);

    expect($this->adapter->publishableKey())->toBeNull();
});

it('opens the subscription unpaid, offering card and a Pix Automático mandate capped at the full price', function (): void {
    $payment = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());

    $request = $this->api->createdSubscriptions[0]->toArray();
    expect($request['payment_behavior'])->toBe('default_incomplete')
        ->and($request['items'])->toBe([['price' => 'price_gold', 'quantity' => 1]])
        ->and($request['payment_settings']['save_default_payment_method'])->toBe('on_subscription')
        ->and($request['payment_settings']['payment_method_types'])->toBe(['card', 'pix'])
        ->and($request['payment_settings']['payment_method_options']['pix']['mandate_options'])
        ->toBe(['amount' => 25_000, 'payment_schedule' => 'monthly'])
        ->and($payment->reference)->toStartWith('sub_')
        ->and($payment->clientSecret)->toContain('_secret_');

    $row = Subscription::query()->sole();
    expect($row->stripe_id)->toBe($payment->reference)
        ->and($row->stripe_status)->toBe('pending')
        ->and($row->valid())->toBeFalse();
});

it('offers card only when the price is above the Pix limit', function (): void {
    config(['stripe.pix_max_amount_cents' => 10_000]);

    $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());

    $request = $this->api->createdSubscriptions[0]->toArray();
    expect($request['payment_settings']['payment_method_types'])->toBe(['card'])
        ->and($request['payment_settings'])->not->toHaveKey('payment_method_options');
});

it('opens the subscription card only while Pix Automático is turned off', function (): void {
    config(['stripe.pix_recurring_enabled' => false]);

    $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());

    $request = $this->api->createdSubscriptions[0]->toArray();
    expect($request['payment_settings']['payment_method_types'])->toBe(['card'])
        ->and($request['payment_settings'])->not->toHaveKey('payment_method_options')
        ->and($this->adapter->offersPixOnSubscription(25_000))->toBeFalse()
        ->and($this->adapter->offersPix(25_000))->toBeTrue();
});

it('returns the payment the page already opened instead of opening a second subscription', function (): void {
    $first = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());
    $second = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData(), $first->reference);

    expect($second->reference)->toBe($first->reference)
        ->and($this->api->createdSubscriptions)->toHaveCount(1)
        ->and(Subscription::query()->count())->toBe(1);
});

it('opens a new subscription once Stripe expired the unpaid one', function (): void {
    $first = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());
    $this->api->subscriptions[$first->reference]['status'] = 'incomplete_expired';

    $second = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData(), $first->reference);

    expect($second->reference)->not->toBe($first->reference)
        ->and($this->api->createdSubscriptions)->toHaveCount(2);
});

it('does not reuse a payment opened for someone else', function (): void {
    $other = $this->adapter->startSubscriptionPayment(User::factory()->create(), embeddedCheckoutData());

    $mine = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData(), $other->reference);

    expect($mine->reference)->not->toBe($other->reference);
});

it('refuses seats, which the embedded checkout does not sell', function (): void {
    $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData(isMetered: true));
})->throws(StripeCheckoutException::class);

it('confirms the open payment as Pix with the mandate acceptance and returns the QR code for our page', function (): void {
    $payment = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());

    $charge = $this->adapter->generatePix($this->user, $payment->reference, pixPayer());

    $confirmation = $this->api->pixConfirmations[0];
    $request = $confirmation['confirmation']->toArray();
    expect($confirmation['payment_intent'])->toBe('pi_' . $payment->reference)
        ->and($request['payment_method_data']['billing_details'])
        ->toBe(['name' => 'Pessoa Teste', 'email' => 'pessoa@example.com', 'tax_id' => '52998224725'])
        ->and($request['mandate_data']['customer_acceptance']['online'])
        ->toBe(['ip_address' => '203.0.113.10', 'user_agent' => 'Browser/1.0'])
        ->and($request['payment_method_options']['pix']['expires_after_seconds'])->toBe(1800)
        ->and($charge->copyPasteCode)->toStartWith('000201')
        ->and($charge->qrCodeSvgUrl)->toEndWith('.svg')
        ->and($charge->expiresAt->getTimestamp())->toBe(now()->addMinutes(30)->getTimestamp());
});

it('refuses a Pix for a payment of someone else', function (): void {
    $payment = $this->adapter->startSubscriptionPayment(User::factory()->create(), embeddedCheckoutData());

    $this->adapter->generatePix($this->user, $payment->reference, pixPayer());
})->throws(ModelNotFoundException::class);

it('reads the receipt of a confirmed payment', function (): void {
    $payment = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());

    $receipt = $this->adapter->paymentReceipt($this->user, $payment->reference);

    expect($receipt->number)->toBe('FAKE-0001')
        ->and($receipt->amountPaidCents)->toBe(25_000)
        ->and($receipt->paymentMethod)->toBe('Cartão de crédito •••• 4242')
        ->and($receipt->nextChargeAt?->getTimestamp())->toBe(now()->addMonth()->getTimestamp())
        ->and($receipt->nextChargeCents)->toBe(25_000);
});

it('shows no next charge for a subscription already cancelled at period end', function (): void {
    $payment = $this->adapter->startSubscriptionPayment($this->user, embeddedCheckoutData());
    $this->api->subscriptions[$payment->reference]['cancel_at_period_end'] = true;

    $receipt = $this->adapter->paymentReceipt($this->user, $payment->reference);

    expect($receipt->nextChargeAt)->toBeNull()
        ->and($receipt->nextChargeCents)->toBeNull();
});
