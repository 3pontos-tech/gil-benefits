{{-- Waiting for the webhook: polls the page until what was bought is delivered. --}}
<div wire:poll.3000ms="checkPaymentStatus" class="flex flex-col items-center gap-4 py-16 text-center">
    <x-filament::loading-indicator class="h-10 w-10 text-[#E00339]" />
    <h2 class="text-xl font-bold">Estamos confirmando seu pagamento</h2>
    <p class="text-sm text-[#71717A]">{{ $slot }}</p>
</div>
