<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Actions;

use Illuminate\Support\Carbon;
use TresPontosTech\Billing\Core\DTOs\CheckoutDiscount;
use TresPontosTech\Billing\Core\DTOs\SubscriptionDTO;
use TresPontosTech\Billing\Core\Models\Subscriptions\Subscription;

final class UpsertSubscription
{
    /**
     * Grava a linha da assinatura, e a âncora do ciclo quando o provedor disse a hora.
     *
     * O `SubscriptionQuotaAnchorObserver` carimba `quota_anchor_at` com `now()`, que é
     * quando ESTE worker processou o evento — não quando a assinatura passou a valer. Um
     * pagamento aprovado às 23h58 e reprocessado depois da meia-noite faria a pessoa virar
     * no dia seguinte, para sempre. Preenchendo aqui, o observer encontra a coluna cheia e
     * se cala; quem não tem a hora no payload continua caindo nele.
     *
     * Só quando ainda está nula: uma cobrança recorrente cai na MESMA linha, e reescrever
     * empurraria o ciclo de quem já é assinante.
     *
     * O desconto segue a mesma lógica: só é gravado quando o DTO o traz, pois o webhook de
     * ativação da Virtu não o carrega e não pode apagar o valor com que a pessoa pagou.
     */
    public function handle(SubscriptionDTO $dto): void
    {
        $subscription = $this->find($dto) ?? new Subscription;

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
