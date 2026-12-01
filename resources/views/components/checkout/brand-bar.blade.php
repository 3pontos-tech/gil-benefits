{{-- The black Flamma bar over the payment card; the slot, when given, is the red strip below it. --}}
<div class="flex items-center justify-between bg-black px-4 py-4 sm:px-6 sm:py-5">
    <x-logo color="white" class="!h-6 sm:!h-7" />
    <div class="flex items-center gap-2 border border-[#52525B] px-3 py-2 text-[10px] font-medium uppercase leading-tight text-white">
        <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
        <span class="hidden sm:inline">Pagamento<br><span class="text-[#A1A1AA]">100% seguro</span></span>
    </div>
</div>
@if ($slot->isNotEmpty())
    <div class="bg-[#E00339] px-4 py-3 text-center text-[11px] font-bold uppercase tracking-[0.15em] text-white sm:px-6 sm:text-xs">
        {{ $slot }}
    </div>
@endif
