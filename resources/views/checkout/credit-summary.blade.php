{{-- The purchase summary of credits; included with forCompany, quantity, unitPriceCents and amountCents. --}}
@php
    $money = fn (int $cents): string => \Illuminate\Support\Number::currency($cents / 100, 'BRL', 'pt_BR');
@endphp

<div class="rounded-[4px] border border-[#E00339] border-l-4 p-4">
    <p class="text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">{{ $forCompany ? 'Créditos da empresa' : 'Seus créditos' }}</p>
    <div class="mt-1 flex items-start justify-between gap-3">
        <p class="font-bold">{{ $quantity }} {{ $quantity === 1 ? 'crédito' : 'créditos' }} de consultoria</p>
        <p class="text-lg font-bold">{{ $money($amountCents) }}</p>
    </div>
    <p class="mt-2 text-xs text-[#52525B]">Pagamento único, sem cobrança mensal. Cada crédito vale uma consultoria.</p>
</div>

<dl class="mt-4 divide-y divide-[#E4E4E7] text-sm">
    <div class="flex justify-between py-3">
        <dt class="text-[#52525B]">Preço por crédito</dt>
        <dd class="font-bold">{{ $money($unitPriceCents) }}</dd>
    </div>
    <div class="flex justify-between py-3">
        <dt class="text-[#52525B]">Quantidade</dt>
        <dd class="font-bold">{{ $quantity }}</dd>
    </div>
</dl>

<div class="mt-2 flex items-center justify-between rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] px-4 py-4">
    <span class="text-xs font-bold uppercase tracking-[0.1em]">Total</span>
    <span class="text-lg font-bold text-[#E00339]">{{ $money($amountCents) }}</span>
</div>
