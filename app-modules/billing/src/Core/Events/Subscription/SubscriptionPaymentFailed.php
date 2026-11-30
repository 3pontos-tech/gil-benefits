<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Events\Subscription;

/**
 * A paid subscription just went into default: the gateway could not charge the renewal. Fired
 * once per default, not on every retry the gateway reports.
 */
final readonly class SubscriptionPaymentFailed
{
    public function __construct(
        public int $subscriptionId,
    ) {}
}
