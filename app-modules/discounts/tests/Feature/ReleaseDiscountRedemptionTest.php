<?php

declare(strict_types=1);

use TresPontosTech\Discounts\Actions\ReleaseDiscountRedemption;
use TresPontosTech\Discounts\Enums\DiscountRedemptionStatusEnum;
use TresPontosTech\Discounts\Models\DiscountRedemption;

it('gives back an open reservation', function (): void {
    $redemption = DiscountRedemption::factory()->reserved()->create();

    resolve(ReleaseDiscountRedemption::class)->handle($redemption);

    expect($redemption->refresh()->status)->toBe(DiscountRedemptionStatusEnum::Released)
        ->and($redemption->reserved_until)->toBeNull();
});

it('keeps a redemption the payment already confirmed', function (): void {
    $redemption = DiscountRedemption::factory()->active()->create();

    resolve(ReleaseDiscountRedemption::class)->handle($redemption);

    expect($redemption->refresh()->status)->toBe(DiscountRedemptionStatusEnum::Active);
});
