<?php

declare(strict_types=1);

use App\Models\Users\User;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\Enums\EmbeddedPaymentStateEnum;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Enums\CreditOrderStatusEnum;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\IntegrationStripe\Actions\HandleStripeWebhook;
use TresPontosTech\IntegrationStripe\DTO\StripeWebhookDTO;
use TresPontosTech\IntegrationStripe\StripeAdapter;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;

beforeEach(function (): void {
    config([
        'stripe.currency' => 'brl',
        'stripe.pix_max_amount_cents' => 1_500_000,
        'stripe.pix_expires_after_seconds' => 1800,
        'credits.price_in_cents' => 15_000,
    ]);

    $this->api = new FakeStripeApi;
    $this->app->instance(StripeApi::class, $this->api);
    $this->adapter = resolve(StripeAdapter::class);
    $this->company = Company::factory()->recycle(User::factory()->companyOwner()->create())->create();
});

function creditPaymentIntentSucceeded(string $paymentIntentId): void
{
    resolve(HandleStripeWebhook::class)->handle(
        new StripeWebhookDTO('evt_' . uniqid(), 'payment_intent.succeeded', $paymentIntentId, now()->getTimestamp()),
    );
}

it('opens a one-off payment for the credits and a pending order keyed by it', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 3);

    $order = CreditOrder::query()->sole();

    expect($payment->reference)->toStartWith('pi_')
        ->and($payment->amountCents)->toBe(45_000)
        ->and($this->api->createdPaymentIntents[0]->toArray()['allowed_payment_method_types'])->toBe(['card', 'pix'])
        ->and($order->checkout_id)->toBe($payment->reference)
        ->and($order->quantity)->toBe(3)
        ->and($order->status)->toBe(CreditOrderStatusEnum::Pending);
});

it('reuses the open payment of the same quantity and opens another for a new quantity', function (): void {
    $first = $this->adapter->startCreditPayment($this->company, $this->company, 3);

    expect($this->adapter->startCreditPayment($this->company, $this->company, 3, $first->reference)->reference)->toBe($first->reference)
        ->and($this->adapter->startCreditPayment($this->company, $this->company, 5, $first->reference)->reference)->not->toBe($first->reference)
        ->and(CreditOrder::query()->count())->toBe(2);
});

it('confirms the credits Pix without a monthly mandate', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 1);

    $this->adapter->generatePix($this->company, $payment->reference, new PixPayer('Empresa', 'rh@example.com', '11222333000181', '203.0.113.10', 'Browser/1.0'));

    expect($this->api->pixConfirmations[0]['payment_intent'])->toBe($payment->reference)
        ->and($this->api->pixConfirmations[0]['confirmation']->toArray())->not->toHaveKey('mandate_data');
});

it('issues the credits once when the payment succeeds, however many times the event arrives', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 2);
    $this->api->paymentIntents[$payment->reference]['status'] = 'succeeded';

    creditPaymentIntentSucceeded($payment->reference);
    creditPaymentIntentSucceeded($payment->reference);

    expect(CreditOrder::query()->sole()->status)->toBe(CreditOrderStatusEnum::Paid)
        ->and($this->company->owner->credits()->count())->toBe(2)
        ->and($this->adapter->paymentState($this->company, $payment->reference))->toBe(EmbeddedPaymentStateEnum::Processing);
});

it('leaves the order pending while the payment is not succeeded and ignores invoices of subscriptions', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 2);

    creditPaymentIntentSucceeded($payment->reference);
    creditPaymentIntentSucceeded('pi_of_some_subscription_invoice');

    expect(CreditOrder::query()->sole()->status)->toBe(CreditOrderStatusEnum::Pending)
        ->and($this->adapter->paymentState($this->company, $payment->reference))->toBe(EmbeddedPaymentStateEnum::Open);
});

it('reads the credits receipt as a single payment', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 2);
    $this->api->paymentIntents[$payment->reference]['amount_received'] = 30_000;

    $receipt = $this->adapter->paymentReceipt($this->company, $payment->reference);

    expect($receipt->amountPaidCents)->toBe(30_000)
        ->and($receipt->paymentMethod)->toBe('Cartão de crédito •••• 4242')
        ->and($receipt->nextChargeAt)->toBeNull()
        ->and($receipt->receiptUrl)->toBe('https://receipt.stripe.test/' . $payment->reference);
});

it('reports a Pix that expired or was refused and reuses that payment for the next attempt', function (): void {
    $payment = $this->adapter->startCreditPayment($this->company, $this->company, 2);
    $this->api->paymentIntents[$payment->reference]['last_payment_error'] = ['code' => 'payment_intent_payment_attempt_failed', 'type' => 'card_error'];

    expect($this->adapter->paymentState($this->company, $payment->reference))->toBe(EmbeddedPaymentStateEnum::Failed)
        ->and($this->adapter->startCreditPayment($this->company, $this->company, 2, $payment->reference)->reference)->toBe($payment->reference)
        ->and(CreditOrder::query()->count())->toBe(1);
});
