<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Listeners;

use App\Models\Users\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Mail;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionPaymentFailed;
use TresPontosTech\Billing\Core\Mail\PaymentFailedMail;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

/**
 * Story 670: a renewal that could not be charged tells the person how to fix it, while the
 * gateway still retries and access continues (ADR delinquency-keeps-access-until-cancellation).
 * Only people: a company's billing contact is handled by the gateway's own e-mails.
 */
final class SendPaymentFailedNotice implements ShouldQueue
{
    public string $queue = 'emails';

    public bool $afterCommit = true;

    public function handle(SubscriptionPaymentFailed $event): void
    {
        $subscription = Subscription::query()->with('plan')->find($event->subscriptionId);

        if (! $subscription instanceof Subscription || Relation::getMorphedModel($subscription->subscriptionable_type) !== User::class) {
            return;
        }

        $user = User::query()->find($subscription->subscriptionable_id);

        if (! $user instanceof User) {
            return;
        }

        $plan = $subscription->plan;

        Mail::to($user)->send(new PaymentFailedMail($user, $plan instanceof Plan ? $plan->name : (string) config('app.name')));
    }
}
