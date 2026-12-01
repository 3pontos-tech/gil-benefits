<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Contracts;

use App\Models\Users\User;
use TresPontosTech\Company\Models\Company;

/**
 * Cancelling an active subscription from our side.
 *
 * Deliberately not part of BillingContract: a gateway may expose no cancellation
 * endpoint at all (Virtu did not), so forcing every driver to declare the method
 * means shipping one that could only throw. Callers ask `instanceof` and hide the
 * action instead — a button that always fails is worse than no button.
 */
interface SupportsSubscriptionCancellation
{
    public function cancelSubscription(Company|User $billable): void;

    /**
     * Cancels at the end of the paid period every current subscription of the billable but
     * the one kept: a new purchase replaces the one that no longer gives access, instead of
     * both being charged.
     */
    public function cancelSubscriptionsExcept(Company|User $billable, string $keptSubscriptionId): void;
}
