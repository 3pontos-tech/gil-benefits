<?php

declare(strict_types=1);

use App\Filament\FilamentPanel;
use App\Models\Users\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\DTOs\BillingPortal;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Enums\DiscountDurationEnum;
use TresPontosTech\Discounts\Enums\DiscountRedemptionStatusEnum;
use TresPontosTech\Discounts\Models\Discount;
use TresPontosTech\Discounts\Models\DiscountGrant;
use TresPontosTech\Discounts\Models\DiscountRedemption;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;
use TresPontosTech\PanelApp\Filament\Pages\UserCheckoutPage;
use TresPontosTech\PanelApp\Filament\Pages\UserDashboard;
use TresPontosTech\PanelApp\Filament\Pages\UserSubscribePage;
use TresPontosTech\PanelApp\Filament\Pages\UserSubscriptionPage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Cache::flush();
    config(['stripe.key' => 'pk_test_flamma', 'stripe.pix_max_amount_cents' => 1_500_000, 'stripe.pix_recurring_enabled' => true]);

    $this->api = new FakeStripeApi;
    $this->app->instance(StripeApi::class, $this->api);

    $this->employee = User::factory()->employee()->create(['name' => 'Pessoa Teste']);
    $this->company = Company::factory()->recycle(User::factory()->companyOwner()->create())->create();
    $this->company->employees()->attach($this->employee->getKey());
    $this->company->subscriptions()->create(['type' => 'company', 'stripe_id' => 'sub_company', 'stripe_status' => 'active']);
    $this->plan = Plan::factory()->active()
        ->forProvider(BillingProviderEnum::Stripe)
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Flamma Gold'])
        ->create();
    $plan = $this->plan;

    Price::factory()->for($plan, 'plan')->standalone()->create([
        'provider_price_id' => 'price_gold',
        'unit_amount_decimal' => 25_000,
    ]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);
});

function confirmedCheckout(): Testable
{
    return livewire(UserCheckoutPage::class)
        ->set('phone', '(11) 98765-4321')
        ->set('taxId', '529.982.247-25')
        ->call('confirmDetails')
        ->assertHasNoErrors();
}

it('shows the plan and the card fields with the publishable key', function (): void {
    confirmedCheckout()
        ->assertOk()
        ->assertSee('Flamma Gold')
        ->assertSee('250,00')
        ->assertSee('pk_test_flamma')
        ->assertSee('Número do cartão');
});

it('shows only the card fields while Pix Automático is turned off', function (): void {
    config(['stripe.pix_recurring_enabled' => false]);

    confirmedCheckout()
        ->assertOk()
        ->assertViewHas('pixAvailable', false)
        ->assertDontSeeHtml("@click=\"method = 'pix'\"")
        ->assertSee('Número do cartão');
});

it('tells the buyer the payment is unavailable when the publishable key is missing', function (): void {
    config(['stripe.key' => null]);

    confirmedCheckout()
        ->assertSee('O pagamento não está disponível agora')
        ->assertDontSee('Número do cartão');
});

it('sends someone who already has access to the dashboard', function (): void {
    $this->employee->subscriptions()->create([
        'type' => $this->plan->slug,
        'stripe_id' => 'sub_active',
        'stripe_status' => 'active',
        'stripe_price' => 'price_gold',
        'quantity' => 1,
    ]);

    livewire(UserCheckoutPage::class)->assertRedirect(UserDashboard::getUrl());
});

it('lets someone buy when their valid subscription gives no access in this company', function (): void {
    $this->employee->subscriptions()->create([
        'type' => 'plan-of-another-company',
        'stripe_id' => 'sub_elsewhere',
        'stripe_status' => 'active',
        'quantity' => 1,
    ]);

    livewire(UserCheckoutPage::class)->assertNoRedirect();
    livewire(UserSubscribePage::class)->assertNoRedirect();
});

it('hands the card form the secret of the open subscription', function (): void {
    $secret = livewire(UserCheckoutPage::class)->call('preparePayment')->effects['returns'][0] ?? null;

    expect($secret)->toContain('_secret_')
        ->and($this->employee->subscriptions()->sole()->stripe_status)->toBe('pending');
});

it('draws the Pix returned by Stripe', function (): void {
    confirmedCheckout()
        ->set('taxId', '529.982.247-25')
        ->call('generatePix')
        ->assertHasNoErrors()
        ->assertSee('00020101021226850014br.gov.bcb.pix-fake')
        ->assertSee('Aguardando pagamento');

    expect($this->api->pixConfirmations[0]['confirmation']->payer->taxId)->toBe('52998224725');
});

it('asks for a valid CPF before generating the Pix', function (): void {
    livewire(UserCheckoutPage::class)
        ->set('taxId', '111.111.111-11')
        ->call('generatePix')
        ->assertHasErrors(['taxId']);

    expect($this->api->pixConfirmations)->toBeEmpty();
});

it('sends to the dashboard a subscription activated by a payment this page did not open', function (): void {
    $page = livewire(UserCheckoutPage::class)->call('cardConfirmed');

    $page->call('checkPaymentStatus')->assertNoRedirect();

    Subscription::query()->create([
        'subscriptionable_type' => $this->employee->getMorphClass(),
        'subscriptionable_id' => $this->employee->getKey(),
        'type' => $this->plan->slug,
        'stripe_id' => 'sub_paid',
        'stripe_status' => 'active',
        'stripe_price' => 'price_gold',
        'quantity' => 1,
    ]);

    $page->call('checkPaymentStatus')->assertRedirect(UserDashboard::getUrl());
});

it('is where the plan list sends every purchase', function (): void {
    livewire(UserSubscriptionPage::class)
        ->call('checkout', $this->plan->slug)
        ->assertRedirect(UserSubscribePage::getUrl(['plan' => $this->plan->slug]));

    expect($this->api->checkoutSessions)->toBeEmpty();
});

it('carries the coupon chosen in the plan list and charges it through Stripe', function (): void {
    $clau = Discount::query()->where('slug', 'clau-diagnostico')->sole();
    $clau->update(['active' => true, 'audience' => null, 'eligible_plan_slugs' => null]);

    $grant = DiscountGrant::factory()->for($clau)->claimedBy($this->employee)->create();
    $offerKey = 'grant:' . $grant->getKey();

    livewire(UserSubscriptionPage::class)
        ->call('checkout', $this->plan->slug, $offerKey)
        ->assertRedirect(UserSubscribePage::getUrl(['plan' => $this->plan->slug, 'offer' => $offerKey]));

    livewire(UserCheckoutPage::class, ['plan' => $this->plan->slug, 'offer' => $offerKey])
        ->assertSee('175,00')
        ->call('preparePayment')
        ->call('preparePayment');

    expect($this->api->createdSubscriptions)->toHaveCount(1)
        ->and($this->api->createdSubscriptions[0]->couponId)->not->toBeNull()
        ->and(DiscountRedemption::query()->sole()->subscription_external_id)->toStartWith('sub_');
});

it('shows the coupon period in the summary', function (?int $cycles, string $period): void {
    $discount = Discount::factory()->active()->create([
        'audience' => null,
        'duration' => $cycles === null ? DiscountDurationEnum::Forever : DiscountDurationEnum::Repeating,
        'duration_cycles' => $cycles,
    ]);
    $grant = DiscountGrant::factory()->for($discount)->claimedBy($this->employee)->create();

    livewire(UserCheckoutPage::class, ['plan' => $this->plan->slug, 'offer' => 'grant:' . $grant->getKey()])
        ->assertSee('175,00' . $period);
})->with([
    'vitalício' => [null, '/mês'],
    'uma cobrança' => [1, ' · 1º mês'],
    'três cobranças' => [3, '/mês por 3 meses'],
]);

it('does not charge when the chosen coupon is gone', function (): void {
    livewire(UserCheckoutPage::class, ['plan' => $this->plan->slug, 'offer' => 'grant:missing'])
        ->call('preparePayment')
        ->assertHasErrors(['offer'])
        ->assertSet('offer', '');

    expect($this->api->createdSubscriptions)->toBeEmpty();
});

it('welcomes the buyer on the same page once the webhook activated the subscription', function (): void {
    $page = livewire(UserCheckoutPage::class)->call('preparePayment')->call('cardConfirmed');

    $this->employee->subscriptions()->sole()->update(['stripe_status' => 'active']);

    $page->call('checkPaymentStatus')
        ->assertNoRedirect()
        ->assertSet('purchaseCompleted', true)
        ->assertSee('Boas-vindas à')
        ->assertSee('#FAKE-0001')
        ->assertSee('Cartão de crédito •••• 4242')
        ->assertSee('Enviamos o comprovante para')
        ->assertSee('Começar pela anamnese')
        ->assertSee(UserDashboard::getUrl(), escape: false);
});

it('starts by confirming the buyer details and saves the name and the WhatsApp', function (): void {
    livewire(UserCheckoutPage::class)
        ->assertSee('Confere se está')
        ->assertSee('Dados pessoais')
        ->assertDontSee('Número do cartão')
        ->set('name', 'Pessoa')
        ->set('taxId', '529.982.247-25')
        ->set('phone', '(11) 98888-7777')
        ->call('confirmDetails')
        ->assertHasErrors(['name'])
        ->set('name', 'Pessoa Teste Silva')
        ->call('confirmDetails')
        ->assertHasNoErrors()
        ->assertSet('detailsConfirmed', true)
        ->assertSee('Número do cartão');

    expect($this->employee->refresh()->name)->toBe('Pessoa Teste Silva');
});

it('sends the receipt of this purchase to the e-mail adjusted on the checkout', function (): void {
    livewire(UserCheckoutPage::class)
        ->set('email', 'outro@example.com')
        ->call('preparePayment');

    expect($this->api->createdSubscriptions[0]->metadata)->toBe(['receipt_email' => 'outro@example.com'])
        ->and($this->employee->refresh()->email)->not->toBe('outro@example.com');
});

it('shows the real state of the payment after a reload instead of charging again', function (): void {
    livewire(UserCheckoutPage::class)->call('preparePayment');
    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;

    livewire(UserCheckoutPage::class)
        ->assertSet('paymentReference', $subscriptionId)
        ->assertSet('awaitingConfirmation', false)
        ->call('preparePayment');

    $this->api->paymentIntents['pi_' . $subscriptionId] = ['status' => 'processing'];

    livewire(UserCheckoutPage::class)
        ->assertSet('awaitingConfirmation', true)
        ->assertSee('Estamos confirmando seu pagamento');

    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('waits instead of opening another subscription when the card was charged and the webhook is late', function (): void {
    $page = livewire(UserCheckoutPage::class);
    $page->call('preparePayment');

    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;

    $this->api->subscriptions[$subscriptionId]['status'] = 'active';

    expect($page->call('preparePayment')->effects['returns'][0] ?? null)->toBeNull();

    $page->assertSet('awaitingConfirmation', true);
    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('waits instead of charging again from a tab opened before the payment', function (): void {
    $oldTab = livewire(UserCheckoutPage::class);
    livewire(UserCheckoutPage::class)->call('preparePayment');
    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;
    $this->api->subscriptions[$subscriptionId]['status'] = 'active';

    $oldTab->call('preparePayment')
        ->assertSet('paymentReference', $subscriptionId)
        ->assertSet('awaitingConfirmation', true)
        ->assertHasNoErrors();

    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('waits for the payment made on another device instead of charging again', function (): void {
    livewire(UserCheckoutPage::class)->call('preparePayment');
    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;
    $this->api->paymentIntents['pi_' . $subscriptionId] = ['status' => 'processing'];
    session()->flush();

    livewire(UserCheckoutPage::class)
        ->call('preparePayment')
        ->assertSet('paymentReference', $subscriptionId)
        ->assertSet('awaitingConfirmation', true)
        ->assertHasNoErrors();

    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('opens nothing more once the webhook delivered the subscription', function (): void {
    $page = livewire(UserCheckoutPage::class);
    $page->call('preparePayment');
    $this->employee->subscriptions()->sole()->update(['stripe_status' => 'active']);

    expect($page->call('preparePayment')->effects['returns'][0] ?? null)->toBeNull();

    $page->assertSet('purchaseCompleted', true);
    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('keeps waiting on an expired Pix the bank is still processing', function (): void {
    $page = confirmedCheckout()->call('generatePix');
    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;
    $this->api->paymentIntents['pi_' . $subscriptionId] = ['status' => 'processing'];

    $this->travel(31)->minutes();

    $page->call('checkPaymentStatus')
        ->assertSet('pixFailed', false)
        ->assertDontSee('Gerar outro código');

    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('sends the receipt to the login again when the buyer undoes the adjusted e-mail', function (): void {
    $page = livewire(UserCheckoutPage::class)->set('email', 'typo@example.com');
    $page->call('preparePayment');

    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;

    $page->set('email', $this->employee->email)->call('preparePayment');

    expect($this->api->subscriptions[$subscriptionId]['metadata'])->not->toHaveKey('receipt_email');
});

it('keeps the CPF of the account whatever the browser sends', function (): void {
    $this->employee->detail()->updateOrCreate([], ['tax_id' => '52998224725']);

    livewire(UserCheckoutPage::class)
        ->set('taxId', '111.444.777-35')
        ->assertSet('taxId', '529.982.247-25')
        ->call('generatePix');

    expect($this->api->pixConfirmations[0]['confirmation']->payer->taxId)->toBe('52998224725');
});

it('does not let the browser skip the details step', function (): void {
    expect(fn () => livewire(UserCheckoutPage::class)->set('detailsConfirmed', true))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('tells the buyer the Pix expired or was refused and generates another code for the same payment', function (): void {
    $page = confirmedCheckout()
        ->set('taxId', '529.982.247-25')
        ->call('generatePix');

    $subscriptionId = $this->employee->subscriptions()->sole()->stripe_id;
    $this->api->paymentIntents['pi_' . $subscriptionId] = [
        'status' => 'requires_payment_method',
        'last_payment_error' => ['code' => 'payment_intent_payment_attempt_failed', 'type' => 'card_error'],
    ];

    $this->travel(31)->minutes();

    $page->call('checkPaymentStatus')
        ->assertSet('pixFailed', true)
        ->assertSee('Gerar outro código')
        ->call('regeneratePix')
        ->assertSet('pixFailed', false)
        ->assertSee('Aguardando pagamento');

    expect($this->api->pixConfirmations)->toHaveCount(2)
        ->and($this->api->pixConfirmations[1]['payment_intent'])->toBe('pi_' . $subscriptionId)
        ->and($this->api->createdSubscriptions)->toHaveCount(1)
        ->and($this->employee->subscriptions()->sole()->stripe_status)->toBe('pending');
});

it('lets a Pix paid right at the deadline through when the webhook confirms it', function (): void {
    $page = confirmedCheckout()
        ->set('taxId', '529.982.247-25')
        ->call('generatePix');

    $this->travel(31)->minutes();
    $this->employee->subscriptions()->sole()->update(['stripe_status' => 'active']);

    $page->call('checkPaymentStatus')
        ->assertSet('purchaseCompleted', true)
        ->assertSee('Boas-vindas à');

    expect($this->api->pixConfirmations)->toHaveCount(1);
});

it('releases the coupon when the subscription cannot be opened', function (): void {
    $clau = Discount::query()->where('slug', 'clau-diagnostico')->sole();
    $clau->update(['active' => true, 'audience' => null, 'eligible_plan_slugs' => null]);

    $grant = DiscountGrant::factory()->for($clau)->claimedBy($this->employee)->create();
    $this->api->nextWriteFails = new RuntimeException('Stripe down');

    livewire(UserCheckoutPage::class, ['plan' => $this->plan->slug, 'offer' => 'grant:' . $grant->getKey()])
        ->call('preparePayment')
        ->assertHasErrors(['payment']);

    expect(DiscountRedemption::query()->sole()->status)->toBe(DiscountRedemptionStatusEnum::Released);
});

it('keeps the buyer on the Pix tab with a message when Stripe returns no code', function (): void {
    $this->api->nextPixWithoutQrCode = true;

    confirmedCheckout()
        ->set('taxId', '529.982.247-25')
        ->call('generatePix')
        ->assertHasErrors(['pix'])
        ->assertSet('pix', null)
        ->assertSee('Não foi possível gerar o Pix agora');

    expect($this->api->createdSubscriptions)->toHaveCount(1);
});

it('opens normally when Stripe does not answer about the payment left open', function (): void {
    livewire(UserCheckoutPage::class)->call('preparePayment');
    $this->api->nextReadFails = new RuntimeException('Stripe down');

    livewire(UserCheckoutPage::class)
        ->assertOk()
        ->assertSet('paymentReference', null)
        ->assertSet('awaitingConfirmation', false);
});

it('does not open the page for a gateway that cannot pay inside it', function (): void {
    $this->instance(BillingManager::class, Mockery::mock(BillingManager::class, function ($mock): void {
        $mock->shouldReceive('getDriver')->andReturn(new class implements BillingContract
        {
            public function ensureCustomerExists(Company|User $billable): void {}

            public function createCheckout(Company|User $billable, CheckoutData $data): string
            {
                return 'https://checkout.test';
            }

            public function checkoutOpensInNewTab(): bool
            {
                return false;
            }

            public function billingPortal(Company|User $billable, string $returnUrl): BillingPortal
            {
                return BillingPortal::external('https://billing.test');
            }
        });
    }));

    livewire(UserCheckoutPage::class)->assertStatus(404);
});

it('sends a link to a plan that is not on sale back to the plan list with a message', function (): void {
    $retired = Plan::factory()->inactive()
        ->forProvider(BillingProviderEnum::Stripe)
        ->state(['type' => BillableTypeEnum::User, 'slug' => 'plano-antigo'])
        ->create();
    Price::factory()->for($retired, 'plan')->standalone()->create();

    livewire(UserCheckoutPage::class, ['plan' => 'plano-antigo'])
        ->assertNotified('Este plano não está mais disponível. Confira o plano atual na lista.')
        ->assertRedirect(UserSubscriptionPage::getUrl());
});
