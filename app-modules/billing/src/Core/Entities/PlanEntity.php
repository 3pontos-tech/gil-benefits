<?php

namespace TresPontosTech\Billing\Core\Entities;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Price;
use TresPontosTech\Billing\Core\Support\PlanDescription;

final readonly class PlanEntity
{
    /**
     * @param  Collection<int, PriceEntity>  $prices
     */
    public function __construct(
        public string $name,
        public string $slug,
        public string $productId,
        public Collection $prices,
        public int|false|null $trialDays,
        public bool $hasGenericTrial,
        public bool $allowPromotionCodes,
        public bool $collectTaxIds,
        public bool $isMeteredPrice,
        public BillingProviderEnum $provider,
        public string $description = '',
    ) {
        throw_if($this->slug === '', InvalidArgumentException::class, message: 'Type cannot be empty.');

        throw_if($this->productId === '', InvalidArgumentException::class, message: 'Product ID cannot be empty.');

        throw_if($this->prices->isEmpty(), InvalidArgumentException::class, message: 'PriceEntity ID cannot be empty.');

        throw_if($this->trialDays !== false && $this->hasGenericTrial, InvalidArgumentException::class, message: 'Only "trial days" or "has generic trial" can be used.');

        throw_if($this->trialDays !== false && $this->trialDays < 0, InvalidArgumentException::class, message: 'Trial days must be greater than 0.');
    }

    /**
     * Only active prices are sold: a price change retires the old row and keeps it for the
     * subscriptions that still point at it, so the checkout must not pick it.
     */
    public static function fromEloquent(Plan $plan): self
    {
        throw_if(
            $plan->provider_product_id === null,
            InvalidArgumentException::class,
            message: 'PlanEntity requires a provider_product_id.'
        );

        return new self(
            name: $plan->name,
            slug: $plan->slug,
            productId: $plan->provider_product_id,
            prices: $plan->prices->where('active', true)->values()->map(fn (Price $price): PriceEntity => PriceEntity::fromEloquent($price->toArray())),
            trialDays: $plan->trial_days,
            hasGenericTrial: $plan->has_generic_trial,
            allowPromotionCodes: $plan->allow_promotion_codes,
            collectTaxIds: $plan->collect_tax_ids,
            isMeteredPrice: $plan->type->isMetered(),
            provider: $plan->provider,
            description: (string) $plan->description,
        );
    }

    public function summary(): string
    {
        return PlanDescription::fromText($this->description)->summary;
    }

    /**
     * @return list<string>
     */
    public function benefits(): array
    {
        return PlanDescription::fromText($this->description)->benefits;
    }

    public static function default(): self
    {
        return new self(
            name: 'Default Item',
            slug: 'default-plan',
            productId: 'prod_default',
            prices: collect([
                new PriceEntity(
                    type: 'one_time',
                    priceId: 'price_default',
                    metadata: []
                ),
            ]),
            trialDays: false,
            hasGenericTrial: false,
            allowPromotionCodes: false,
            collectTaxIds: false,
            isMeteredPrice: false,
            provider: BillingProviderEnum::checkoutCases()[0]
        );
    }
}
