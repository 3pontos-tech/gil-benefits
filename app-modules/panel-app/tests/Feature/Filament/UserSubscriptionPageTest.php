<?php

use App\Filament\FilamentPanel;
use App\Models\Users\User;
use Illuminate\Support\Facades\Cache;
use Tests\Fakes\FakeBillingContract;
use Tests\Fakes\FakeDiscountableBillingContract;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Enums\PriceAudienceEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Actions\ReserveDiscountRedemption;
use TresPontosTech\Discounts\Models\Discount;
use TresPontosTech\Discounts\Models\DiscountGrant;
use TresPontosTech\Discounts\Models\DiscountRedemption;
use TresPontosTech\PanelApp\Filament\Pages\UserSubscriptionPage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Cache::flush();

    $owner = User::factory()->companyOwner()->create();
    $this->employee = User::factory()->employee()->create();

    $this->flamma = Company::factory()->recycle($owner)->create(['slug' => 'flamma-company']);
    $this->flamma->employees()->attach($this->employee->getKey());

    $this->company = Company::factory()->recycle(User::factory()->companyOwner()->create())->create();
    $this->company->employees()->attach($this->employee->getKey());

    $this->plan = Plan::factory()->active()
        ->forProvider(BillingProviderEnum::checkoutCases()[0])
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Plano Teste'])
        ->create();

    Price::factory()->for($this->plan, 'plan')->create([
        'provider_price_id' => 'price-standard',
        'unit_amount_decimal' => 19900,
        'audience' => PriceAudienceEnum::Subsidized,
    ]);

    Price::factory()->for($this->plan, 'plan')->create([
        'provider_price_id' => 'price-standalone-user',
        'unit_amount_decimal' => 35000,
        'audience' => PriceAudienceEnum::Standalone,
    ]);
});

it('displays the full price in any tenant', function (string $tenant): void {
    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->{$tenant});

    livewire(UserSubscriptionPage::class)
        ->assertSee('350')
        ->assertDontSee('199');
})->with([
    'no employer behind the user' => ['flamma'],
    'employer without a contractual plan' => ['company'],
]);

it('checks out with the full price in any tenant', function (string $tenant, string $expectedPriceId): void {
    $captured = null;

    $fake = new FakeBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
        $captured = $data;

        return 'https://checkout.test';
    });

    $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
        $mock->makePartial();
        $mock->shouldReceive('getDriver')->andReturn($fake);
    }));

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->{$tenant});

    livewire(UserSubscriptionPage::class)->call('checkout', $this->plan->slug);

    expect($captured?->priceId)->toBe($expectedPriceId);
})->with([
    'employer without a contractual plan' => ['company', 'price-standalone-user'],
    'no employer behind the user' => ['flamma', 'price-standalone-user'],
]);

it('hides a plan that has only the subsidized price, even in an employer tenant', function (): void {
    $subsidizedOnly = Plan::factory()->active()
        ->forProvider(BillingProviderEnum::checkoutCases()[0])
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Somente Subsidiado'])
        ->create();

    Price::factory()->for($subsidizedOnly, 'plan')->create([
        'provider_price_id' => 'price-subsidized-only',
        'unit_amount_decimal' => 12300,
        'audience' => PriceAudienceEnum::Subsidized,
    ]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);

    livewire(UserSubscriptionPage::class)
        ->assertSee('Plano Teste')
        ->assertDontSee('Somente Subsidiado');
});

it('shows the plan subtitle, its benefits and the monthly price', function (): void {
    $this->plan->update([
        'name' => 'Para você',
        'description' => "Cuidado financeiro no seu ritmo, com suporte de um especialista\nAtendimento individual com planejador financeiro\nRelatórios personalizados\nConteúdos e Trilhas\nAcesso ao Canal de Produtos",
    ]);
    Price::query()->where('provider_price_id', 'price-standalone-user')->update(['unit_amount_decimal' => 20_400]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);

    livewire(UserSubscriptionPage::class)
        ->assertSeeInOrder([
            'Para você',
            'Cuidado financeiro no seu ritmo, com suporte de um especialista',
            'Atendimento individual com planejador financeiro',
            'Relatórios personalizados',
            'Conteúdos e Trilhas',
            'Acesso ao Canal de Produtos',
            '204,00',
        ]);
});

it('centers a single plan instead of leaving empty columns beside it', function (): void {
    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);

    livewire(UserSubscriptionPage::class)
        ->assertSeeHtml('class="mb-10 mx-auto max-w-xl"')
        ->assertDontSeeHtml('sm:grid-cols-1 lg:grid-cols-3');
});

it('lays several plans side by side', function (): void {
    $other = Plan::factory()->active()
        ->forProvider(BillingProviderEnum::checkoutCases()[0])
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Plano Completo'])
        ->create();
    Price::factory()->for($other, 'plan')->create([
        'provider_price_id' => 'price-other',
        'unit_amount_decimal' => 50000,
        'audience' => PriceAudienceEnum::Standalone,
    ]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->company);

    livewire(UserSubscriptionPage::class)
        ->assertSeeHtml('class="mb-10 grid gap-3 sm:grid-cols-1 lg:grid-cols-3"')
        ->assertDontSeeHtml('max-w-xl');
});

it('hides an inactive plan', function (): void {
    $retired = Plan::factory()->inactive()
        ->forProvider(BillingProviderEnum::checkoutCases()[0])
        ->state(['type' => BillableTypeEnum::User, 'name' => 'Plano Antigo'])
        ->create();
    Price::factory()->for($retired, 'plan')->standalone()->create();

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->flamma);

    livewire(UserSubscriptionPage::class)
        ->assertSee('Plano Teste')
        ->assertDontSee('Plano Antigo');
});

it('says no plan is available when the plan prices were all switched off', function (): void {
    Price::query()->update(['active' => false]);

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->flamma);

    livewire(UserSubscriptionPage::class)
        ->assertSee('Nenhum plano disponível no momento. Tente de novo mais tarde ou fale com o suporte.')
        ->assertDontSee('Finalizar Assinatura');
});

it('refuses to check out a plan that is not on sale', function (): void {
    $retired = Plan::factory()->inactive()
        ->forProvider(BillingProviderEnum::checkoutCases()[0])
        ->state(['type' => BillableTypeEnum::User, 'slug' => 'plano-antigo'])
        ->create();
    Price::factory()->for($retired, 'plan')->standalone()->create();

    $captured = null;
    $fake = new FakeBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
        $captured = $data;

        return 'https://checkout.test';
    });

    $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
        $mock->makePartial();
        $mock->shouldReceive('getDriver')->andReturn($fake);
    }));

    filament()->setCurrentPanel(FilamentPanel::User->value);
    $this->actingAs($this->employee);
    filament()->setTenant($this->flamma);

    livewire(UserSubscriptionPage::class)
        ->call('checkout', 'plano-antigo')
        ->assertNotified('Este plano não está mais disponível. Confira o plano atual na lista.')
        ->assertNoRedirect();

    expect($captured)->toBeNull();
});

describe('desconto do convite da Clau', function (): void {
    beforeEach(function (): void {
        $this->clau = Discount::query()->where('slug', 'clau-diagnostico')->sole();
        $this->clau->update(['active' => true]);

        $this->grant = DiscountGrant::factory()
            ->for($this->clau)
            ->claimedBy($this->employee)
            ->create();
    });

    it('mostra o preço com desconto no tenant flamma', function (): void {
        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn(new FakeDiscountableBillingContract);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->assertSee('350')
            ->assertSee('245')
            ->assertSee('30% de desconto');
    });

    it('cobra o checkout com o percentual do desconto escolhido', function (): void {
        $captured = null;

        $fake = new FakeDiscountableBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
            $captured = $data;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($fake);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        $offerKey = 'grant:' . DiscountGrant::query()->value('id');

        livewire(UserSubscriptionPage::class)
            ->assertSet('selectedOffers.' . $this->plan->slug, $offerKey)
            ->call('checkout', $this->plan->slug, $offerKey);

        expect($captured?->discount?->percentOff)->toBe(30);
        expect(DiscountRedemption::query()->where('plan_slug', $this->plan->slug)->where('status', 'reserved')->count())->toBe(1);
    });

    it('não oferece desconto quando o driver não suporta desconto no checkout', function (): void {
        $captured = null;

        $fake = new FakeBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
            $captured = $data;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($fake);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->assertDontSee('30% de desconto')
            ->call('checkout', $this->plan->slug);

        expect($captured?->discount)->toBeNull();
    });

    it('aplica o desconto também no tenant de uma empresa sem plano contratual', function (): void {
        $captured = null;

        $fake = new FakeDiscountableBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
            $captured = $data;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($fake);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->company);

        $offerKey = 'grant:' . DiscountGrant::query()->value('id');

        livewire(UserSubscriptionPage::class)
            ->assertSee('30% de desconto')
            ->call('checkout', $this->plan->slug, $offerKey);

        expect($captured?->discount?->percentOff)->toBe(30);
    });

    it('não aplica desconto com o grant vencido', function (): void {
        DiscountGrant::query()->update(['expires_at' => now()->subDay()]);

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn(new FakeDiscountableBillingContract);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->assertSee('350')
            ->assertDontSee('30% de desconto');
    });

    it('não aplica desconto quando o grant está travado em outro plano', function (): void {
        DiscountGrant::query()->update(['plan_slug' => 'outro-plano']);

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn(new FakeDiscountableBillingContract);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->assertSee('350')
            ->assertDontSee('30% de desconto');
    });

    it('mantém o cupom ao voltar ao mesmo plano dentro da janela, com a reserva anterior ativa', function (): void {
        $this->grant->update(['plan_slug' => $this->plan->slug]);
        DiscountRedemption::factory()->for($this->clau)->forBillable($this->employee)->active()->create([
            'discount_grant_id' => $this->grant->getKey(),
            'plan_slug' => $this->plan->slug,
        ]);

        $captured = null;
        $fake = new FakeDiscountableBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
            $captured = $data;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($fake): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($fake);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        $offerKey = 'grant:' . $this->grant->getKey();

        livewire(UserSubscriptionPage::class)
            ->assertSee('30% de desconto')
            ->assertSet('selectedOffers.' . $this->plan->slug, $offerKey)
            ->call('checkout', $this->plan->slug, $offerKey);

        $reserved = DiscountRedemption::query()->where('status', 'reserved')->sole();

        expect($captured?->discount?->percentOff)->toBe(30)
            ->and($captured?->discount?->reference)->toBe($reserved->getKey());
    });

    it('não oferece o cupom travado em um plano nos outros planos', function (): void {
        $this->grant->update(['plan_slug' => $this->plan->slug]);

        $outroPlano = Plan::factory()->active()
            ->forProvider(BillingProviderEnum::checkoutCases()[0])
            ->state(['type' => BillableTypeEnum::User, 'name' => 'Plano Outro'])
            ->create();

        Price::factory()->for($outroPlano, 'plan')->create([
            'provider_price_id' => 'price-plano-outro',
            'unit_amount_decimal' => 35000,
            'audience' => PriceAudienceEnum::Standalone,
        ]);

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn(new FakeDiscountableBillingContract);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->assertSet('selectedOffers.' . $this->plan->slug, 'grant:' . $this->grant->getKey())
            ->assertSet('selectedOffers.' . $outroPlano->slug, '');
    });

    it('avisa que o cupom atingiu o limite quando a reserva falha na corrida', function (): void {
        // Uma reserva que falha depois da listagem simula o último uso sendo levado por outra pessoa.
        $this->app->instance(ReserveDiscountRedemption::class, new class
        {
            public function handle(mixed ...$arguments): null
            {
                return null;
            }
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn(new FakeDiscountableBillingContract);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);

        livewire(UserSubscriptionPage::class)
            ->call('checkout', $this->plan->slug, 'grant:' . $this->grant->getKey())
            ->assertNotified('Este cupom atingiu o limite de usos');

        expect(DiscountRedemption::query()->count())->toBe(0);
    });
});

describe('seletor de cupons', function (): void {
    beforeEach(function (): void {
        $this->gateway = new FakeDiscountableBillingContract;
        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($this->gateway);
        }));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        $this->actingAs($this->employee);
        filament()->setTenant($this->flamma);
    });

    it('pré-seleciona o cupom mais vantajoso e lista a quantidade disponível', function (): void {
        $weakGrant = DiscountGrant::factory()
            ->for(Discount::factory()->active()->state(['name' => 'Cupom Fraco', 'percent_off' => 10]))
            ->claimedBy($this->employee)
            ->create();

        $strongGrant = DiscountGrant::factory()
            ->for(Discount::factory()->active()->state(['name' => 'Cupom Forte', 'percent_off' => 50]))
            ->claimedBy($this->employee)
            ->create();

        livewire(UserSubscriptionPage::class)
            ->assertSee('2 cupons disponíveis')
            ->assertSee('Sem cupom')
            ->assertSet('selectedOffers.' . $this->plan->slug, 'grant:' . $strongGrant->getKey())
            ->assertSee('Cupom Fraco')
            ->assertSee('10% de desconto em todas as mensalidades');
    });

    it('não oferece cupom com duração limitada enquanto o gateway não suporta', function (): void {
        DiscountGrant::factory()
            ->for(Discount::factory()->active()->repeating(3)->state(['name' => 'Cupom Limitado']))
            ->claimedBy($this->employee)
            ->create();

        livewire(UserSubscriptionPage::class)
            ->assertDontSee('Cupom Limitado')
            ->assertDontSee('cupom disponível');
    });

    it('faz checkout sem cupom quando a pessoa escolhe sem cupom', function (): void {
        $captured = null;
        $this->gateway = new FakeDiscountableBillingContract(createCheckoutUsing: function ($billable, CheckoutData $data) use (&$captured): string {
            $captured = $data;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($this->gateway);
        }));

        DiscountGrant::factory()->for(Discount::factory()->active())->claimedBy($this->employee)->create();

        livewire(UserSubscriptionPage::class)
            ->call('checkout', $this->plan->slug, '');

        expect($captured?->discount)->toBeNull();
        expect(DiscountRedemption::query()->count())->toBe(0);
    });

    it('libera a reserva quando o gateway recusa o checkout', function (): void {
        $discount = Discount::factory()->automatic()->create();

        $failing = new FakeDiscountableBillingContract(createCheckoutUsing: fn (): never => throw new RuntimeException('Gateway indisponível'));
        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock) use ($failing): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($failing);
        }));

        expect(fn () => livewire(UserSubscriptionPage::class)->call('checkout', $this->plan->slug, 'discount:' . $discount->getKey()))
            ->toThrow(RuntimeException::class);

        expect(DiscountRedemption::query()->where('status', 'released')->count())->toBe(1)
            ->and(DiscountRedemption::query()->where('status', 'reserved')->count())->toBe(0);
    });

    it('não trata a segunda tentativa com a mesma key como cupom indisponível', function (): void {
        $discount = Discount::factory()->automatic()->create(['max_redemptions' => 1]);
        $offerKey = 'discount:' . $discount->getKey();

        livewire(UserSubscriptionPage::class)
            ->call('checkout', $this->plan->slug, $offerKey)
            ->call('checkout', $this->plan->slug, $offerKey)
            ->assertNotNotified('Este cupom não está mais disponível');

        expect(DiscountRedemption::query()->where('status', 'released')->count())->toBe(1)
            ->and(DiscountRedemption::query()->where('status', 'reserved')->count())->toBe(1);
    });

    it('recusa uma key adulterada sem gerar link nem reserva', function (): void {
        $called = false;
        $this->gateway = new FakeDiscountableBillingContract(createCheckoutUsing: function () use (&$called): string {
            $called = true;

            return 'https://checkout.test';
        });

        $this->instance(BillingManager::class, Mockery::mock(new BillingManager(app()), function ($mock): void {
            $mock->makePartial();
            $mock->shouldReceive('getDriver')->andReturn($this->gateway);
        }));

        DiscountGrant::factory()->for(Discount::factory()->active())->claimedBy($this->employee)->create();

        livewire(UserSubscriptionPage::class)
            ->call('checkout', $this->plan->slug, 'grant:chave-inventada')
            ->assertNotified('Este cupom não está mais disponível');

        expect($called)->toBeFalse();
        expect(DiscountRedemption::query()->count())->toBe(0);
    });

    it('recusa o cupom que deixou de valer entre a renderização e o checkout', function (): void {
        $grant = DiscountGrant::factory()
            ->for(Discount::factory()->active())
            ->claimedBy($this->employee)
            ->create();

        $component = livewire(UserSubscriptionPage::class);
        $offerKey = 'grant:' . $grant->getKey();

        $grant->update(['revoked_at' => now()]);

        $component
            ->call('checkout', $this->plan->slug, $offerKey)
            ->assertNotified('Este cupom não está mais disponível');

        expect(DiscountRedemption::query()->count())->toBe(0);
    });

    it('recusa o cupom quando o limite total já foi atingido', function (): void {
        $discount = Discount::factory()->active()->state(['max_redemptions' => 1])->create();
        $grant = DiscountGrant::factory()->for($discount)->claimedBy($this->employee)->create();

        DiscountRedemption::factory()->for($discount)->active()->create();

        livewire(UserSubscriptionPage::class)
            ->call('checkout', $this->plan->slug, 'grant:' . $grant->getKey())
            ->assertNotified('Este cupom não está mais disponível');

        expect(DiscountRedemption::query()->where('discount_id', $discount->getKey())->count())->toBe(1);
    });

    it('aplica um código digitado e pré-seleciona o novo cupom', function (): void {
        Discount::factory()->code('CLAU30')->active()->state(['name' => 'Cupom por código', 'percent_off' => 25])->create();

        livewire(UserSubscriptionPage::class)
            ->set('discountCode', 'clau 30')
            ->call('applyCode')
            ->assertHasNoErrors()
            ->assertSet('discountCode', '')
            ->assertSee('Cupom por código')
            ->assertSet('selectedOffers.' . $this->plan->slug, 'grant:' . DiscountGrant::query()->where('source', 'code')->value('id'));
    });

    it('avisa quando o cupom guardado não vale para os planos disponíveis', function (): void {
        Discount::factory()->code('FORAPLANO')->active()->state(['eligible_plan_slugs' => ['outro-plano']])->create();

        livewire(UserSubscriptionPage::class)
            ->set('discountCode', 'FORAPLANO')
            ->call('applyCode')
            ->assertHasNoErrors()
            ->assertNotified('Cupom guardado, mas ele não vale para os planos disponíveis agora');
    });

    it('bloqueia novos códigos depois de cinco tentativas seguidas', function (): void {
        Discount::factory()->code('CLAU30')->active()->create();

        $component = livewire(UserSubscriptionPage::class);

        foreach (range(1, 5) as $tentativa) {
            $component->set('discountCode', 'INVALIDO' . $tentativa)->call('applyCode');
        }

        $component
            ->set('discountCode', 'CLAU30')
            ->call('applyCode')
            ->assertSee('Muitas tentativas. Tente de novo em alguns minutos.');

        expect(DiscountGrant::query()->where('source', 'code')->count())->toBe(0);
    });

    it('mostra erro para um código inválido', function (): void {
        livewire(UserSubscriptionPage::class)
            ->set('discountCode', 'NAOEXISTE')
            ->call('applyCode')
            ->assertHasErrors(['discountCode']);
    });

    it('não duplica o cupom do mesmo código', function (): void {
        Discount::factory()->code('DUPLICADO')->active()->create();

        $component = livewire(UserSubscriptionPage::class)
            ->set('discountCode', 'DUPLICADO')
            ->call('applyCode')
            ->assertHasNoErrors();

        $component
            ->set('discountCode', 'DUPLICADO')
            ->call('applyCode')
            ->assertHasErrors(['discountCode']);

        expect(DiscountGrant::query()->where('user_id', $this->employee->getKey())->where('source', 'code')->count())->toBe(1);
    });
});
