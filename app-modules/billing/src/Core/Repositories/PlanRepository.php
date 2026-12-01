<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Repositories;

use Illuminate\Support\Collection;
use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;

interface PlanRepository
{
    /**
     * @return array<string, PlanEntity>
     */
    public function all(): array;

    public function get(string $name): PlanEntity;

    /**
     * @return Collection<array-key, PlanEntity>
     */
    public function getPlansFor(string $name = 'user_'): Collection;

    /**
     * Planos disponíveis para NOVAS assinaturas (usa checkoutCases).
     *
     * @return Collection<array-key, PlanEntity>
     */
    public function getCheckoutPlansFor(string $name): Collection;

    /**
     * Person plans on sale with a price for the audience sold to people (ADR billing/2026-12-01).
     *
     * @return Collection<int, PlanEntity>
     */
    public function getPlansOnSaleToPeople(): Collection;

    public function getActiveTenantPlan(BillingProviderEnum $provider): PlanEntity;
}
