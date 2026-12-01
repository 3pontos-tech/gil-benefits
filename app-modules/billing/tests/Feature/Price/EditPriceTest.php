<?php

use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\PanelAdmin\Filament\Resources\Prices\Pages\EditPrice;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Livewire\livewire;

beforeEach(function (): void {
    actingAsAdmin();
    $this->price = Price::factory()->create();
});

it('should render', function (): void {
    livewire(EditPrice::class, ['record' => $this->price->getKey()])
        ->assertOk();
});

it('should be able to register a price', function (): void {
    $plan = Plan::factory()->create();
    livewire(EditPrice::class, ['record' => $this->price->getKey()])
        ->assertOk()
        ->fillForm([
            'billing_plan_id' => $plan->getKey(),
            'type' => 'one_time',
            'billing_scheme' => 'per_unit',
            'tiers_mode' => 'graduated',
            'monthly_appointments' => 1,
            'active' => true,
            'whatsapp_enabled' => false,
            'materials_enabled' => false,
            'metadata' => '{"key":"value"}',
        ])
        ->set('data.provider_price_id', '123786')
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseCount(Price::class, 1);
    assertDatabaseHas(Price::class, [
        'billing_plan_id' => $plan->getKey(),
        'type' => 'one_time',
        'billing_scheme' => 'per_unit',
        'tiers_mode' => 'graduated',
        'monthly_appointments' => 1,
        'active' => true,
        'whatsapp_enabled' => false,
        'materials_enabled' => false,
        'metadata' => '{"key":"value"}',
    ]);

});

it('keeps the amount of an existing price, since the Stripe price cannot change', function (): void {
    $this->price->update(['unit_amount_decimal' => 20_400]);

    livewire(EditPrice::class, ['record' => $this->price->getKey()])
        ->fillForm(['unit_amount_decimal' => 19_900])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->price->refresh()->unit_amount_decimal)->toBe(20_400);
});
