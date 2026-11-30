<?php

declare(strict_types=1);

use App\Models\Users\User;
use Illuminate\Support\Facades\Mail;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Mail\PaymentFailedMail;
use TresPontosTech\Billing\Core\Mail\PurchaseReceiptMail;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\IntegrationStripe\Actions\HandleStripeWebhook;
use TresPontosTech\IntegrationStripe\DTO\StripeWebhookDTO;
use TresPontosTech\IntegrationStripe\StripeAdapter;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;

beforeEach(function (): void {
    Mail::fake();
    config(['stripe.pix_max_amount_cents' => 1_500_000]);

    $this->api = new FakeStripeApi;
    $this->app->instance(StripeApi::class, $this->api);
    $this->user = User::factory()->create(['name' => 'Pessoa Teste', 'email' => 'pessoa@example.com']);

    $plan = Plan::factory()->create(['name' => 'Gold', 'slug' => 'stripe-gold', 'provider' => BillingProviderEnum::Stripe]);
    Price::factory()->for($plan, 'plan')->create(['provider_price_id' => 'price_gold', 'unit_amount_decimal' => 25_000]);

    $this->subscriptionId = resolve(StripeAdapter::class)->startSubscriptionPayment($this->user, new CheckoutData(
        planSlug: 'stripe-gold',
        priceId: 'price_gold',
        isMetered: false,
        quantity: 1,
        trialDays: null,
        allowPromotionCodes: false,
        collectTaxIds: false,
        successUrl: 'https://app.test/ok',
        cancelUrl: 'https://app.test/cancel',
    ))->reference;
});

function stripeSubscriptionUpdated(string $subscriptionId): void
{
    resolve(HandleStripeWebhook::class)->handle(
        new StripeWebhookDTO('evt_' . uniqid(), 'customer.subscription.updated', $subscriptionId, now()->getTimestamp()),
    );
}

it('e-mails the receipt of the screen once the webhook activates the purchase', function (): void {
    $this->api->subscriptions[$this->subscriptionId]['status'] = 'active';

    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertSent(PurchaseReceiptMail::class, function (PurchaseReceiptMail $mail): bool {
        $mail->assertSeeInHtml('#FAKE-0001')
            ->assertSeeInHtml('Cartão de crédito •••• 4242')
            ->assertSeeInHtml('https://invoice.stripe.test/in_' . $this->subscriptionId)
            ->assertDontSeeInHtml('Pix Automático');

        return $mail->hasTo('pessoa@example.com') && $mail->planName === 'Gold';
    });
});

it('says the monthly charge was authorized when the purchase was paid by Pix', function (): void {
    $this->api->subscriptions[$this->subscriptionId]['status'] = 'active';
    $this->api->subscriptions[$this->subscriptionId]['default_payment_method'] = ['object' => 'payment_method', 'type' => 'pix'];

    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertSent(PurchaseReceiptMail::class, function (PurchaseReceiptMail $mail): bool {
        $mail->assertSeeInHtml('cobrança mensal pelo Pix Automático')
            ->assertDontSeeInHtml('••••');

        return true;
    });
});

it('does not e-mail a receipt while the payment is pending nor again on the renewal', function (): void {
    stripeSubscriptionUpdated($this->subscriptionId);
    Mail::assertNothingSent();

    $this->api->subscriptions[$this->subscriptionId]['status'] = 'active';
    stripeSubscriptionUpdated($this->subscriptionId);
    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertSentCount(1);
});

it('e-mails the receipt to the address the buyer chose on the checkout', function (): void {
    $this->api->subscriptions[$this->subscriptionId]['status'] = 'active';
    $this->api->subscriptions[$this->subscriptionId]['metadata'] = ['receipt_email' => 'financeiro@example.com'];

    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertSent(PurchaseReceiptMail::class, fn (PurchaseReceiptMail $mail): bool => $mail->hasTo('financeiro@example.com') && ! $mail->hasTo('pessoa@example.com'));
});

it('warns the subscriber once when the renewal cannot be charged', function (): void {
    $this->api->subscriptions[$this->subscriptionId]['status'] = 'active';
    stripeSubscriptionUpdated($this->subscriptionId);

    $this->api->subscriptions[$this->subscriptionId]['status'] = 'past_due';
    stripeSubscriptionUpdated($this->subscriptionId);
    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertSent(PaymentFailedMail::class, 1);
    Mail::assertSent(PaymentFailedMail::class, function (PaymentFailedMail $mail): bool {
        $mail->assertSeeInHtml('Gold')->assertSeeInHtml('Pix Automático');

        return $mail->hasTo('pessoa@example.com');
    });
});

it('does not send the default warning for a purchase that was never paid', function (): void {
    $this->api->subscriptions[$this->subscriptionId]['status'] = 'past_due';

    stripeSubscriptionUpdated($this->subscriptionId);

    Mail::assertNotSent(PaymentFailedMail::class);
});
