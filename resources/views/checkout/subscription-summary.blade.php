{{-- The purchase summary of the subscription; included with planName, priceInCents, coupon and amountDueCents. --}}
@php
    $money = fn (int $cents): string => \Illuminate\Support\Number::currency($cents / 100, 'BRL', 'pt_BR');
    $cycles = $coupon?->checkoutDiscount->durationCycles;
    $period = match (true) {
        ! $coupon, $cycles === null => '/mês',
        $cycles === 1 => ' · 1º mês',
        default => '/mês por ' . $cycles . ' meses',
    };
@endphp

<div class="rounded-[4px] border border-[#E00339] border-l-4 p-4">
    <div class="flex items-start justify-between">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">Sua assinatura</p>
            <p class="font-bold">{{ $planName }}</p>
        </div>
        <div class="text-right">
            <p class="text-lg font-bold">{{ $money($priceInCents) }}</p>
            <p class="text-xs text-[#52525B]">por mês</p>
        </div>
    </div>

    <div class="mt-4 bg-[#FDECEF] p-4 text-sm">
        <div class="flex items-start justify-between gap-2">
            <div class="flex gap-3">
                <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-[#E00339]"></span>
                <div>
                    <p class="font-bold">Hoje</p>
                    <p class="text-xs text-[#52525B]">1º mês</p>
                </div>
            </div>
            <p class="font-bold">
                @if ($coupon)
                    <span class="mr-1 font-normal text-[#71717A] line-through">{{ $money($priceInCents) }}</span>
                @endif
                {{ $money($amountDueCents) }}
            </p>
        </div>
    </div>
</div>

<dl class="mt-4 divide-y divide-[#E4E4E7] text-sm">
    <div class="flex justify-between py-3">
        <dt class="text-[#52525B]">Produtos</dt>
        <dd class="font-bold">{{ $money($priceInCents) }}</dd>
    </div>
    @if ($coupon)
        <div class="flex justify-between gap-4 py-3">
            <dt class="text-[#52525B]">Desconto <span class="block text-xs">{{ $coupon->summary() }}</span></dt>
            <dd class="font-bold text-[#E00339]">-{{ $money($priceInCents - $coupon->discountedAmountCents) }}</dd>
        </div>
    @endif
    <div class="flex justify-between py-3">
        <dt class="text-[#52525B]">Subtotal</dt>
        <dd class="font-bold">{{ $money($amountDueCents) }}{{ $period }}</dd>
    </div>
</dl>

<div class="mt-2 flex items-center justify-between rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] px-4 py-4">
    <span class="text-xs font-bold uppercase tracking-[0.1em]">Total</span>
    <span class="text-lg font-bold text-[#E00339]">{{ $money($amountDueCents) }}{{ $period }}</span>
</div>
