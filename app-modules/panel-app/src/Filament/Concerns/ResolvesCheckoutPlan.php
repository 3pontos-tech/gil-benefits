<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Concerns;

use App\Models\Users\User;
use TresPontosTech\Billing\Core\Actions\ResolveBenefitAccess;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Billing\Core\Entities\PriceEntity;
use TresPontosTech\Billing\Core\Enums\PriceAudienceEnum;
use TresPontosTech\Billing\Core\Repositories\PlanRepository;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Actions\ListAvailableDiscounts;
use TresPontosTech\Discounts\DTOs\DiscountOffer;

/**
 * The plan, price and coupon of the purchase journey, read again on every request from the
 * `plan` and `offer` keys in the URL: the browser only ever sends keys, never amounts.
 *
 * @property string $plan
 * @property string $offer
 */
trait ResolvesCheckoutPlan
{
    protected function checkoutPlan(): PlanEntity
    {
        $audience = $this->audience();

        $plans = resolve(PlanRepository::class)
            ->getCheckoutPlansFor('user')
            ->filter(fn (PlanEntity $plan): bool => $plan->prices->contains(
                fn (PriceEntity $price): bool => $price->audience === $audience
            ));

        $plan = $plans->firstWhere('slug', $this->plan) ?? $plans->first();

        abort_unless($plan instanceof PlanEntity, 404);

        return $plan;
    }

    /**
     * Same rule as the plan list: never the price of the other audience, even as a fallback.
     */
    protected function priceFor(PlanEntity $plan): PriceEntity
    {
        $audience = $this->audience();

        return $plan->prices->firstOrFail(fn (PriceEntity $price): bool => $price->audience === $audience);
    }

    protected function selectedOffer(PlanEntity $plan): ?DiscountOffer
    {
        if (blank($this->offer)) {
            return null;
        }

        /** @var User $user */
        $user = auth()->user();

        return resolve(ListAvailableDiscounts::class)
            ->handle($user, $plan, $this->audience(), $this->driver($plan))
            ->first(fn (DiscountOffer $candidate): bool => $candidate->key === $this->offer);
    }

    /**
     * Same rule as RedirectUserIfNotSubscribed: a subscription that does not count in this
     * company (a subsidized price after the employer is gone) must not send the buyer back to
     * the dashboard, or the two redirects loop and the purchase never happens.
     */
    protected function hasBenefitInThisCompany(): bool
    {
        /** @var User $user */
        $user = auth()->user();
        $user->unsetRelation('subscriptions');

        /** @var Company $company */
        $company = filament()->getTenant();

        return resolve(ResolveBenefitAccess::class)->for($user, $company)->isGranted();
    }

    /**
     * A driver that cannot pay inside our page has no journey here: the plan list keeps
     * sending the buyer to the hosted checkout.
     */
    protected function driver(PlanEntity $plan): BillingContract&SupportsEmbeddedCheckout
    {
        $driver = resolve(BillingManager::class)->getDriver($plan->provider);

        abort_unless($driver instanceof SupportsEmbeddedCheckout, 404);

        return $driver;
    }

    protected function audience(): PriceAudienceEnum
    {
        /** @var Company|null $tenant */
        $tenant = filament()->getTenant();

        return $tenant?->subsidizesEmployees() ?? true
            ? PriceAudienceEnum::Subsidized
            : PriceAudienceEnum::Standalone;
    }
}
