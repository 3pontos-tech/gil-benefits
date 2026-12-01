<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Events\Subscription;

/**
 * The first time a subscription row became active through a gateway: a purchase, not a
 * renewal nor the return from default.
 */
final readonly class SubscriptionStarted
{
    public function __construct(
        public int $subscriptionId,
    ) {}
}
