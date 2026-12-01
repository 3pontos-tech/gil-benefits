<?php

namespace TresPontosTech\Billing\Core\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Billing\Core\Entities\PriceEntity;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Enums\PriceAudienceEnum;
use TresPontosTech\Billing\Core\Models\Plan;

class EloquentPlanRepository implements PlanRepository
{
    /**
     * @return array<string, PlanEntity>
     */
    public function all(): array
    {
        return Plan::query()
            ->where('active', true)
            ->whereIn('provider', BillingProviderEnum::activeCases())
            ->get()
            // Chave composta provider:slug — slug não é único entre providers (constraint unique(['provider','slug'])),
            // então keyar só por slug colapsaria planos homônimos se houver mais de um provider em activeCases().
            ->mapWithKeys(fn (Plan $plan): array => [sprintf('%s:%s', $plan->provider->value, $plan->slug) => PlanEntity::fromEloquent($plan)])
            ->all();
    }

    public function get(string $name): PlanEntity
    {
        return collect($this->all())->firstOrFail(fn (PlanEntity $plan): bool => $plan->slug === $name);
    }

    /**
     * @return Collection<int, PlanEntity>
     */
    public function getPlansFor(string $name = 'user_'): Collection
    {
        return Cache::remember('active_user_plans', 15, fn () => Plan::query()
            ->where('type', BillableTypeEnum::User)
            ->where('active', true)
            ->whereIn('provider', BillingProviderEnum::activeCases())
            ->get()
            ->map(fn (Plan $plan): PlanEntity => PlanEntity::fromEloquent($plan))
        );
    }

    /**
     * A plan without an active price has nothing to sell, so it is left out instead of
     * breaking the plan list (ADR billing/2026-12-01, D4).
     *
     * @return Collection<int, PlanEntity>
     */
    public function getCheckoutPlansFor(string $name): Collection
    {
        return Cache::remember('checkout_user_plans', 15, fn () => Plan::query()
            ->where('type', BillableTypeEnum::User)
            ->where('active', true)
            ->whereIn('provider', BillingProviderEnum::checkoutCases())
            ->whereHas('prices', fn (Builder $prices): Builder => $prices->where('active', true))
            ->get()
            ->map(fn (Plan $plan): PlanEntity => PlanEntity::fromEloquent($plan))
            ->values()
        );
    }

    /**
     * @return Collection<int, PlanEntity>
     */
    public function getPlansOnSaleToPeople(): Collection
    {
        $audience = PriceAudienceEnum::soldToPeople();

        return $this->getCheckoutPlansFor('user')
            ->filter(fn (PlanEntity $plan): bool => $plan->prices->contains(
                fn (PriceEntity $price): bool => $price->audience === $audience
            ))
            ->values();
    }

    public function getActiveTenantPlan(BillingProviderEnum $provider): PlanEntity
    {
        return Cache::remember('active_tenant_plan_' . $provider->value, 60, fn (): PlanEntity => PlanEntity::fromEloquent(
            Plan::query()
                ->where('type', BillableTypeEnum::Company)
                ->where('active', true)
                ->where('provider', $provider)
                ->firstOrFail()
        ));
    }
}
