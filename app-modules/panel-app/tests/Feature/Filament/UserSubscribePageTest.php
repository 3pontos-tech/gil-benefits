<?php

declare(strict_types=1);

use App\Filament\FilamentPanel;
use App\Models\Users\Detail;
use App\Models\Users\User;
use Illuminate\Support\Facades\Cache;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Database\Factories\DiscountFactory;
use TresPontosTech\Discounts\Models\Discount;
use TresPontosTech\Discounts\Models\DiscountGrant;
use TresPontosTech\IntegrationStripe\StripeApi;
use TresPontosTech\IntegrationStripe\Testing\FakeStripeApi;
use TresPontosTech\PanelApp\Filament\Pages\UserCheckoutPage;
use TresPontosTech\PanelApp\Filament\Pages\UserDashboard;
use TresPontosTech\PanelApp\Filament\Pages\UserSubscribePage;
use TresPontosTech\PanelApp\Filament\Pages\UserSubscriptionPage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Cache::flush();
    $this->app->instance(StripeApi::class, new FakeStripeApi);

    $this->employee = User::factory()->employee()->create(['name' => 'Marina Costa', 'email' => 'marina@example.com']);
    $this->company = Company::factory()->recycle(User::factory()->companyOwner()->create())->create();
    $this->company->employees()->attach($this->employee->getKey());
    Detail::factory()->for($this->employee)->create([
        'company_id' => $this->company->getKey(),
        'tax_id' => '52998224725',
        'phone_number' => '+5511900000000',
    ]);

    $this->plan = Plan::factory()->active()
        ->forProvider(BillingProviderEnum::Stripe)
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Flamma Gold'])
        ->create();

    Price::factory()->for($this->plan, 'plan')->standalone()->create([
        'provider_price_id' => 'price_gold',
        'unit_amount_decimal' => 25_000,
    ]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);
});

it('walks through the questions with the answers the account already has', function (): void {
    livewire(UserSubscribePage::class)
        ->assertSee('Flamma Gold')
        ->assertSee('250,00 por mês')
        ->call('next')
        ->assertSet('step', UserSubscribePage::STEP_NAME)
        ->assertSet('name', 'Marina Costa')
        ->call('next')
        ->assertSee('Prazer,')
        ->assertSee('marina@example.com')
        ->call('next')
        ->assertSee('529.982.247-25')
        ->call('next')
        ->assertSet('phone', '(11) 90000-0000')
        ->call('next')
        ->assertSet('step', UserSubscribePage::STEP_COMMITMENT)
        ->assertSee('8,40')
        ->assertSee('CPF •••25');
});

it('asks for the surname before moving on', function (): void {
    livewire(UserSubscribePage::class, ['step' => UserSubscribePage::STEP_NAME])
        ->set('name', 'marina')
        ->call('next')
        ->assertHasErrors(['name'])
        ->assertSee('Falta o sobrenome.')
        ->assertSet('step', UserSubscribePage::STEP_NAME);
});

it('asks for a mobile number with area code', function (): void {
    livewire(UserSubscribePage::class, ['step' => UserSubscribePage::STEP_PHONE])
        ->set('phone', '(11) 3000-0000')
        ->call('next')
        ->assertHasErrors(['phone'])
        ->assertSet('step', UserSubscribePage::STEP_PHONE);
});

it('saves the name and the WhatsApp and sends the buyer to the payment with the coupon', function (): void {
    livewire(UserSubscribePage::class, ['plan' => $this->plan->slug, 'offer' => 'grant:abc', 'step' => UserSubscribePage::STEP_COMMITMENT])
        ->set('name', '  Marina   Souza ')
        ->set('phone', '(21) 98888-7777')
        ->call('next')
        ->assertRedirect(UserCheckoutPage::getUrl(['plan' => $this->plan->slug, 'offer' => 'grant:abc']));

    expect($this->employee->refresh()->name)->toBe('Marina Souza')
        ->and($this->employee->detail->phone_number)->toBe('+5521988887777');
});

it('sends back to the question when the commitment is reached with a bad answer', function (): void {
    livewire(UserSubscribePage::class, ['step' => UserSubscribePage::STEP_COMMITMENT])
        ->set('name', 'Marina')
        ->call('next')
        ->assertHasErrors(['name'])
        ->assertSet('step', UserSubscribePage::STEP_NAME)
        ->assertNoRedirect();
});

it('sends someone who already has access to the dashboard', function (): void {
    $this->company->subscriptions()->create(['type' => 'company', 'stripe_id' => 'sub_company', 'stripe_status' => 'active']);
    $this->employee->subscriptions()->create([
        'type' => $this->plan->slug,
        'stripe_id' => 'sub_active',
        'stripe_status' => 'active',
        'stripe_price' => 'price_gold',
        'quantity' => 1,
    ]);

    livewire(UserSubscribePage::class)->assertRedirect(UserDashboard::getUrl());
});

it('sends a link to a plan that is not on sale back to the plan list with a message', function (): void {
    $retired = Plan::factory()->inactive()
        ->forProvider(BillingProviderEnum::Stripe)
        ->state(['type' => BillableTypeEnum::User, 'slug' => 'plano-antigo'])
        ->create();
    Price::factory()->for($retired, 'plan')->standalone()->create();

    livewire(UserSubscribePage::class, ['plan' => 'plano-antigo'])
        ->assertNotified('Este plano não está mais disponível. Confira o plano atual na lista.')
        ->assertRedirect(UserSubscriptionPage::getUrl());
});

describe('o compromisso com cupom', function (): void {
    /** @param  Closure(DiscountFactory): DiscountFactory  $duration */
    function couponKey(User $user, Closure $duration): string
    {
        $grant = DiscountGrant::factory()
            ->for($duration(Discount::factory()->active()))
            ->claimedBy($user)
            ->create();

        return 'grant:' . $grant->getKey();
    }

    it('mostra o preço com desconto como mensalidade quando o desconto é vitalício', function (): void {
        $offer = couponKey($this->employee, fn (DiscountFactory $factory): DiscountFactory => $factory);

        livewire(UserSubscribePage::class, ['plan' => $this->plan->slug, 'offer' => $offer, 'step' => UserSubscribePage::STEP_COMMITMENT])
            ->assertSeeHtml('<span class="text-[110px] leading-none">175</span>')
            ->assertSee('30% de desconto em todas as mensalidades')
            ->assertSee('5,90')
            ->assertSee('175,00 todo mês, com o desconto para sempre, na mesma forma de pagamento.');
    });

    it('volta ao preço cheio depois das cobranças com desconto', function (): void {
        $offer = couponKey($this->employee, fn (DiscountFactory $factory): DiscountFactory => $factory->repeating(3));

        livewire(UserSubscribePage::class, ['plan' => $this->plan->slug, 'offer' => $offer, 'step' => UserSubscribePage::STEP_COMMITMENT])
            ->assertSeeHtml('<span class="text-[110px] leading-none">250</span>')
            ->assertSee('8,40')
            ->assertSee('175,00 até o 3º mês e R$')
            ->assertSee('250,00 depois, na mesma forma de pagamento.');
    });

    it('cobra o preço cheio a partir do 2º mês quando o desconto vale só na primeira cobrança', function (): void {
        $offer = couponKey($this->employee, fn (DiscountFactory $factory): DiscountFactory => $factory->repeating(1));

        livewire(UserSubscribePage::class, ['plan' => $this->plan->slug, 'offer' => $offer, 'step' => UserSubscribePage::STEP_COMMITMENT])
            ->assertSeeHtml('<span class="text-[110px] leading-none">250</span>')
            ->assertSee('1º mês · R$')
            ->assertSee('250,00 todo mês, na mesma forma de pagamento.');
    });
});
