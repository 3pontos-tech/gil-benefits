<?php

use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\PanelAdmin\Filament\Resources\Plans\Pages\EditPlan;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    actingAsSuperAdmin();
});

it('should render', function (): void {
    $plan = Plan::factory()->create(['provider' => BillingProviderEnum::Stripe]);

    livewire(EditPlan::class, ['record' => $plan->getKey()])
        ->assertOk();
});

it('saves the subtitle and the benefits written in the description', function (): void {
    $plan = Plan::factory()->stripe()->create(['description' => 'Para você']);
    $description = "Cuidado financeiro no seu ritmo, com suporte de um especialista\nAtendimento individual com planejador financeiro";

    livewire(EditPlan::class, ['record' => $plan->getKey()])
        ->fillForm(['description' => $description])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($plan->refresh()->description)->toBe($description);
});
