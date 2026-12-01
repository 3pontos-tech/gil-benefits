<?php

declare(strict_types=1);

use App\Models\Users\User;
use Illuminate\Support\Facades\Event;
use TresPontosTech\Billing\Core\Actions\UpsertSubscription;
use TresPontosTech\Billing\Core\DTOs\SubscriptionDTO;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionPaymentFailed;
use TresPontosTech\Billing\Core\Events\Subscription\SubscriptionStarted;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

function startedDto(User $user, string $status): SubscriptionDTO
{
    return new SubscriptionDTO(
        billableType: $user->getMorphClass(),
        billableId: $user->getKey(),
        subscriptionExternalId: 'sub_started',
        status: $status,
        planExternalId: 'price_gold',
        planSlug: 'stripe-gold',
        quantity: 1,
        endsAt: null,
    );
}

it('announces the purchase only the first time the subscription becomes active', function (): void {
    Event::fake([SubscriptionStarted::class]);
    $user = User::factory()->create();
    $upsert = resolve(UpsertSubscription::class);

    $upsert->handle(startedDto($user, 'pending'));
    Event::assertNotDispatched(SubscriptionStarted::class);

    $upsert->handle(startedDto($user, 'active'));
    $upsert->handle(startedDto($user, Subscription::STATUS_DEFAULTER));
    $upsert->handle(startedDto($user, 'active'));

    Event::assertDispatchedTimes(SubscriptionStarted::class, 1);
    Event::assertDispatched(
        SubscriptionStarted::class,
        fn (SubscriptionStarted $event): bool => $event->subscriptionId === Subscription::query()->sole()->getKey(),
    );
});

it('announces a failed renewal once per default, and never for a purchase that did not start', function (): void {
    Event::fake([SubscriptionPaymentFailed::class]);
    $user = User::factory()->create();
    $upsert = resolve(UpsertSubscription::class);

    $upsert->handle(startedDto($user, 'pending'));
    $upsert->handle(startedDto($user, Subscription::STATUS_DEFAULTER));
    Event::assertNotDispatched(SubscriptionPaymentFailed::class);

    $upsert->handle(startedDto($user, 'active'));
    $upsert->handle(startedDto($user, Subscription::STATUS_DEFAULTER));
    $upsert->handle(startedDto($user, Subscription::STATUS_DEFAULTER));
    Event::assertDispatchedTimes(SubscriptionPaymentFailed::class, 1);

    $upsert->handle(startedDto($user, 'active'));
    $upsert->handle(startedDto($user, Subscription::STATUS_DEFAULTER));
    Event::assertDispatchedTimes(SubscriptionPaymentFailed::class, 2);
});
