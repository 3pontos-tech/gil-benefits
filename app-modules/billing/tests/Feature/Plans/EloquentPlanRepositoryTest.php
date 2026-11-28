<?php

use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Billing\Core\Repositories\EloquentPlanRepository;
use TresPontosTech\Billing\Core\Repositories\PlanRepository;

it('should be an instance of PlanRepository', function (): void {
    $repository = new EloquentPlanRepository;
    expect($repository)->toBeInstanceOf(PlanRepository::class);
});

it('all() returns only plans sold through checkout', function (): void {
    $stripePlan = Plan::factory()->active()->stripe()->create();
    Price::factory()->for($stripePlan, 'plan')->create();

    Plan::factory()->active()->contractual()->create();

    $repository = new EloquentPlanRepository;
    $plans = collect($repository->all());

    expect($plans)->toHaveCount(1);
    expect($plans->first())->toBeInstanceOf(PlanEntity::class);
    expect($plans->first()->productId)->toBe($stripePlan->provider_product_id);
});

it('getPlansFor() returns only plans sold through checkout', function (): void {
    $stripePlan = Plan::factory()->active()->stripe()->state(['type' => BillableTypeEnum::User])->create();
    Price::factory()->for($stripePlan, 'plan')->create();

    Plan::factory()->active()->contractual()->state(['type' => BillableTypeEnum::User])->create();

    $repository = new EloquentPlanRepository;
    $plans = $repository->getPlansFor('user');

    expect($plans)->toHaveCount(1);
    expect($plans->first()->productId)->toBe($stripePlan->provider_product_id);
});

it('all() leaves out a retired provider plan that reuses an active slug', function (): void {
    $stripePlan = Plan::factory()->active()->stripe()->state(['slug' => 'pro'])->create();
    Price::factory()->for($stripePlan, 'plan')->create();

    $bartePlan = Plan::factory()->active()->barte()->state(['slug' => 'pro'])->create();
    Price::factory()->for($bartePlan, 'plan')->create();

    $plans = collect((new EloquentPlanRepository)->all());

    expect($plans->pluck('productId')->all())->toBe([$stripePlan->provider_product_id]);
});

it('offers only the active price after a price change', function (): void {
    $plan = Plan::factory()->active()->stripe()->create();
    Price::factory()->for($plan, 'plan')->inactive()->create(['provider_price_id' => 'price_old']);
    Price::factory()->for($plan, 'plan')->create(['provider_price_id' => 'price_new']);

    $plans = collect((new EloquentPlanRepository)->all());

    expect($plans->sole()->prices->pluck('priceId')->all())->toBe(['price_new']);
});

it('getActiveTenantPlan() returns only stripe plan', function (): void {
    $stripePlan = Plan::factory()->active()->stripe()->state(['type' => BillableTypeEnum::Company])->create();
    Price::factory()->for($stripePlan, 'plan')->create();

    Plan::factory()->active()->contractual()->state(['type' => BillableTypeEnum::Company])->create();

    $repository = new EloquentPlanRepository;
    $plan = $repository->getActiveTenantPlan(BillingProviderEnum::Stripe);

    expect($plan)->toBeInstanceOf(PlanEntity::class);
    expect($plan->productId)->toBe($stripePlan->provider_product_id);
});
