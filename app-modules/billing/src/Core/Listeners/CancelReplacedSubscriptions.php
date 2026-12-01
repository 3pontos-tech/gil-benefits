<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Listeners;

use App\Models\Users\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\SupportsSubscriptionCancellation;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionStarted;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

/**
 * A person buys again only when the subscription they have gives no access where they are
 * now (a subsidized price after leaving the employer). The new purchase replaces it: the old
 * one is cancelled at the end of the period already paid, instead of both being charged
 * every month while only one gives access.
 *
 * Only people: a company keeps one subscription, changed through the gateway's portal.
 */
final class CancelReplacedSubscriptions implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(private readonly BillingManager $billing) {}

    public function handle(SubscriptionStarted $event): void
    {
        $subscription = Subscription::query()->with('plan')->find($event->subscriptionId);

        if (! $subscription instanceof Subscription || Relation::getMorphedModel($subscription->subscriptionable_type) !== User::class) {
            return;
        }

        $user = User::query()->find($subscription->subscriptionable_id);
        $plan = $subscription->plan;

        if (! $user instanceof User || ! $plan instanceof Plan) {
            return;
        }

        $hasOtherCurrentSubscription = $user->subscriptions()
            ->current()
            ->whereKeyNot($subscription->getKey())
            ->exists();

        $driver = $this->billing->getDriver($plan->provider);

        if (! $hasOtherCurrentSubscription || ! $driver instanceof SupportsSubscriptionCancellation) {
            return;
        }

        $driver->cancelSubscriptionsExcept($user, $subscription->stripe_id);
    }
}
