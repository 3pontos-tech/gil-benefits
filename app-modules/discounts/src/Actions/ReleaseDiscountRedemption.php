<?php

declare(strict_types=1);

namespace TresPontosTech\Discounts\Actions;

use TresPontosTech\Discounts\Enums\DiscountRedemptionStatusEnum;
use TresPontosTech\Discounts\Models\DiscountRedemption;

/**
 * Devolve a reserva quando o checkout não chegou a ser criado, para o cupom não ficar preso
 * até a reserva vencer. Só mexe em reserva aberta: um uso já confirmado pelo pagamento fica.
 */
final readonly class ReleaseDiscountRedemption
{
    public function handle(DiscountRedemption $redemption): void
    {
        if ($redemption->status !== DiscountRedemptionStatusEnum::Reserved) {
            return;
        }

        $redemption->update([
            'status' => DiscountRedemptionStatusEnum::Released,
            'reserved_until' => null,
        ]);
    }
}
