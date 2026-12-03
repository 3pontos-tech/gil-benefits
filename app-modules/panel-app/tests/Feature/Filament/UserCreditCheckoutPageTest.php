<?php

declare(strict_types=1);

use App\Filament\FilamentPanel;
use App\Models\Users\User;
use Filament\Actions\Testing\TestAction;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Enums\CreditOrderStatusEnum;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;
use TresPontosTech\PanelApp\Filament\Pages\UserCreditCheckoutPage;
use TresPontosTech\PanelApp\Filament\Pages\UserCreditsPage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    config(['stripe.key' => 'pk_test_flamma', 'stripe.pix_max_amount_cents' => 1_500_000, 'credits.price_in_cents' => 15_000]);

    $this->api = new FakeStripeApi;
    $this->app->instance(StripeApi::class, $this->api);

    $this->employee = User::factory()->employee()->create();
    $this->company = Company::factory()->recycle(User::factory()->companyOwner()->create())->create();
    $this->company->employees()->attach($this->employee->getKey());

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);
});

it('sends the person buying credits to the checkout inside the panel', function (): void {
    livewire(UserCreditsPage::class)
        ->callAction(TestAction::make('purchase_credits')->table(), data: ['quantity' => 2])
        ->assertRedirect(UserCreditCheckoutPage::getUrl(['quantity' => 2]));

    expect($this->api->checkoutSessions)->toBeEmpty();
});

it('keeps the Pix tab on credits while Pix Automático is turned off', function (): void {
    config(['stripe.pix_recurring_enabled' => false]);

    livewire(UserCreditCheckoutPage::class, ['quantity' => 2])
        ->assertViewHas('pixAvailable', true);
});

it('buys the credits for the person, in the current company', function (): void {
    livewire(UserCreditCheckoutPage::class, ['quantity' => 2])
        ->assertSee('Seus créditos')
        ->assertDontSee('Créditos da empresa')
        ->call('preparePayment');

    $order = CreditOrder::query()->sole();

    expect($order->billable_id)->toBe($this->employee->getKey())
        ->and($order->company_id)->toBe($this->company->getKey())
        ->and($order->status)->toBe(CreditOrderStatusEnum::Pending);
});

it('waits instead of opening another order when the credits were paid and the webhook is late', function (): void {
    $page = livewire(UserCreditCheckoutPage::class, ['quantity' => 2]);
    $page->call('preparePayment');

    $intentId = CreditOrder::query()->sole()->checkout_id;

    $this->api->paymentIntents[$intentId]['status'] = 'succeeded';

    expect($page->call('preparePayment')->effects['returns'][0] ?? null)->toBeNull();

    $page->assertSet('awaitingConfirmation', true);
    expect(CreditOrder::query()->count())->toBe(1)
        ->and($this->api->createdPaymentIntents)->toHaveCount(1);
});

it('refuses a quantity the browser changed out of range', function (int $quantity): void {
    livewire(UserCreditCheckoutPage::class, ['quantity' => 2])
        ->set('quantity', $quantity)
        ->call('preparePayment')
        ->assertNotFound();

    expect(CreditOrder::query()->count())->toBe(0);
})->with([
    'zero' => [0],
    'above the limit' => [CreditOrder::MAX_QUANTITY + 1],
]);
