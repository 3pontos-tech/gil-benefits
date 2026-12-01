<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Listeners;

use App\Models\Users\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Mail;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionStarted;
use TresPontosTech\Billing\Core\Mail\PurchaseReceiptMail;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

/**
 * The receipt is read from the gateway when the e-mail goes out, not stored: the welcome
 * screen reads the same data the same way. Sent on the activation, not when the screen
 * opens, so it also reaches who closed the page before a Pix was paid. If the gateway does
 * not answer, the queue tries again later.
 *
 * Only people: a company buys through the hosted checkout, and the gateway sends its receipts.
 * It goes to the e-mail the buyer chose on the checkout, which may not be the login.
 */
final class SendPurchaseReceipt implements ShouldQueue
{
    public string $queue = 'emails';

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

        $driver = $this->billing->getDriver($plan->provider);

        if (! $driver instanceof SupportsEmbeddedCheckout) {
            return;
        }

        $receipt = $driver->paymentReceipt($user, $subscription->stripe_id);

        Mail::to($receipt->sentTo ?? $user)->send(new PurchaseReceiptMail(
            user: $user,
            planName: $plan->name,
            receipt: $receipt,
        ));
    }
}
