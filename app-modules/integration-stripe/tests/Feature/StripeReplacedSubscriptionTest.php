<?php

declare(strict_types=1);

use App\Models\Users\User;
use Illuminate\Support\Facades\Mail;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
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
    $this->user = User::factory()->create();

    $plan = Plan::factory()->create(['slug' => 'stripe-gold', 'provider' => BillingProviderEnum::Stripe]);
    Price::factory()->for($plan, 'plan')->create(['provider_price_id' => 'price_gold', 'unit_amount_decimal' => 25_000]);
});

function purchaseActivatedByTheWebhook(User $user, FakeStripeApi $api): string
{
    $subscriptionId = resolve(StripeAdapter::class)->startSubscriptionPayment($user, new CheckoutData(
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

    $api->subscriptions[$subscriptionId]['status'] = 'active';

    resolve(HandleStripeWebhook::class)->handle(
        new StripeWebhookDTO('evt_' . uniqid(), 'customer.subscription.updated', $subscriptionId, now()->getTimestamp()),
    );

    return $subscriptionId;
}

it('cancels at the end of the period the subscription a new purchase replaced', function (): void {
    $this->user->subscriptions()->create([
        'type' => 'stripe-subsidized',
        'stripe_id' => 'sub_subsidized',
        'stripe_status' => 'active',
        'quantity' => 1,
    ]);

    $newSubscriptionId = purchaseActivatedByTheWebhook($this->user, $this->api);

    expect($this->api->cancelledAtPeriodEnd)->toBe(['sub_subsidized'])
        ->and($this->api->cancelledAtPeriodEnd)->not->toContain($newSubscriptionId);
});

it('cancels nothing on a first purchase', function (): void {
    purchaseActivatedByTheWebhook($this->user, $this->api);

    expect($this->api->cancelledAtPeriodEnd)->toBe([]);
});
