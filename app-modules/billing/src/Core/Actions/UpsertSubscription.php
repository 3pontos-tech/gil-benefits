<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Actions;

use Illuminate\Support\Carbon;
use TresPontosTech\Billing\Core\DTOs\CheckoutDiscount;
use TresPontosTech\Billing\Core\DTOs\SubscriptionDTO;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionPaymentFailed;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionStarted;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

final class UpsertSubscription
{
    /**
     * Fills `quota_anchor_at` with the time the gateway stamped, when it sent one. The
     * `SubscriptionQuotaAnchorObserver` stamps `now()`, the moment THIS worker ran: a payment
     * approved at 23:58 and processed after midnight would move the cycle to the next day
     * for good. With the column already filled the observer stays quiet; a DTO without the
     * time still falls back to it.
     *
     * Only while it is still null: a renewal lands on the SAME row, and rewriting it would
     * push the cycle of someone who already subscribes.
     *
     * The discount follows the same idea: it is written only when the DTO carries it. It
     * comes with the checkout; the webhook does not carry it and must not erase the amount
     * the buyer paid.
     *
     * `SubscriptionStarted` follows the same anchor: it is filled only once, the first time
     * the row is active, so a renewal or the return from default does not announce a new
     * purchase. It is fired here, and not in the anchor observer, because only a gateway
     * write is a purchase; rows made by console commands and factories are not.
     *
     * `SubscriptionPaymentFailed` fires when a subscription that had started goes into default,
     * once: the gateway keeps reporting the same default on every retry.
     */
    public function handle(SubscriptionDTO $dto): void
    {
        $subscription = $this->find($dto) ?? new Subscription;
        $alreadyStarted = $subscription->quota_anchor_at !== null;
        $wasInDefault = $subscription->stripe_status === Subscription::STATUS_DEFAULTER;

        $subscription->fill([
            'stripe_id' => $dto->subscriptionExternalId,
            'subscriptionable_type' => $dto->billableType,
            'subscriptionable_id' => $dto->billableId,
            'type' => $dto->planSlug,
            'stripe_status' => $dto->status,
            'stripe_price' => $dto->planExternalId,
            'quantity' => $dto->quantity,
            'ends_at' => $dto->endsAt,
            'trial_ends_at' => $dto->trialEndsAt,
        ]);

        if ($dto->activatedAt instanceof Carbon && $subscription->quota_anchor_at === null) {
            $subscription->quota_anchor_at = $dto->activatedAt;
        }

        if ($dto->discount instanceof CheckoutDiscount) {
            $subscription->discount_percent = $dto->discount->percentOff;
            $subscription->discount_amount_cents = $dto->discount->amountOffCents;
        }

        $subscription->save();

        if (! $alreadyStarted && $subscription->quota_anchor_at !== null) {
            event(new SubscriptionStarted($subscription->getKey()));
        }

        if ($alreadyStarted && ! $wasInDefault && $subscription->stripe_status === Subscription::STATUS_DEFAULTER) {
            event(new SubscriptionPaymentFailed($subscription->getKey()));
        }
    }

    private function find(SubscriptionDTO $dto): ?Subscription
    {
        $subscription = Subscription::query()->where('stripe_id', $dto->subscriptionExternalId)->first();

        if ($subscription instanceof Subscription || $dto->checkoutReference === null) {
            return $subscription;
        }

        return Subscription::query()->where('stripe_id', $dto->checkoutReference)->first();
    }
}
