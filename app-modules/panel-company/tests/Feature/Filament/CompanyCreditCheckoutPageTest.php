<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use TresPontosTech\Credits\Enums\CreditOrderStatusEnum;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;
use TresPontosTech\PanelCompany\Filament\Pages\CompanyCreditCheckoutPage;
use TresPontosTech\PanelCompany\Filament\Pages\CompanyCreditPage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    config(['stripe.key' => 'pk_test_flamma', 'stripe.pix_max_amount_cents' => 1_500_000, 'credits.price_in_cents' => 15_000]);

    $this->api = new FakeStripeApi;
    $this->app->instance(StripeApi::class, $this->api);

    $this->companyOwner = actingAsCompanyOwner();
    $this->company = filament()->getTenant();
});

it('sends the purchase of credits to the checkout inside the panel', function (): void {
    livewire(CompanyCreditPage::class)
        ->callAction(TestAction::make('purchase_credits')->table(), data: ['quantity' => 4])
        ->assertRedirect(CompanyCreditCheckoutPage::getUrl(['quantity' => 4]));

    expect($this->api->checkoutSessions)->toBeEmpty();
});

it('talks about company credits, with no monthly charge', function (): void {
    livewire(CompanyCreditCheckoutPage::class, ['quantity' => 4])
        ->assertOk()
        ->assertSee('4 créditos de consultoria')
        ->assertSee('600,00')
        ->assertSee('Pagamento único, sem cobrança mensal')
        ->assertSee('Número do cartão')
        ->assertDontSee('Flamma Gold')
        ->assertDontSee('Pix Automático');
});

it('pays by Pix with the company as payer and charges a single time', function (): void {
    livewire(CompanyCreditCheckoutPage::class, ['quantity' => 2])
        ->set('taxId', '11.222.333/0001-81')
        ->call('generatePix')
        ->assertHasNoErrors()
        ->assertSee('Aguardando pagamento');

    expect($this->api->pixConfirmations[0]['confirmation']->toArray())->not->toHaveKey('mandate_data')
        ->and(CreditOrder::query()->sole()->quantity)->toBe(2);
});

it('leaves the balance unchanged when the buyer leaves without paying', function (): void {
    livewire(CompanyCreditCheckoutPage::class, ['quantity' => 2])
        ->call('preparePayment')
        ->call('checkPaymentStatus')
        ->assertSet('purchaseCompleted', false);

    expect(CreditOrder::query()->sole()->status)->toBe(CreditOrderStatusEnum::Pending)
        ->and($this->companyOwner->credits()->count())->toBe(0);
});

it('shows the receipt once the webhook confirmed the payment', function (): void {
    $page = livewire(CompanyCreditCheckoutPage::class, ['quantity' => 2])->call('preparePayment')->call('cardConfirmed');

    CreditOrder::query()->sole()->update(['status' => CreditOrderStatusEnum::Paid, 'paid_at' => now()]);

    $page->call('checkPaymentStatus')
        ->assertSet('purchaseCompleted', true)
        ->assertSee('2 créditos entraram')
        ->assertSee('Cartão de crédito •••• 4242')
        ->assertSee(CompanyCreditPage::getUrl(), escape: false);
});

it('refuses a quantity outside the range of a purchase', function (): void {
    livewire(CompanyCreditPage::class)
        ->callAction(TestAction::make('purchase_credits')->table(), data: ['quantity' => CreditOrder::MAX_QUANTITY + 1])
        ->assertHasActionErrors(['quantity']);

    livewire(CompanyCreditCheckoutPage::class, ['quantity' => CreditOrder::MAX_QUANTITY + 1])->assertStatus(404);
    livewire(CompanyCreditCheckoutPage::class, ['quantity' => 0])->assertStatus(404);
});

it('sends Stripe the e-mail of whoever buys, for its receipt', function (): void {
    livewire(CompanyCreditCheckoutPage::class, ['quantity' => 1])->call('preparePayment');

    expect($this->api->createdPaymentIntents[0]->toArray()['receipt_email'])->toBe($this->companyOwner->email);
});
