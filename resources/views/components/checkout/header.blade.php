{{-- Header of the purchase screens: logo, the act of the journey and the way out. --}}
@props(['act', 'title', 'exitUrl' => null, 'dark' => false])
<header {{ $attributes->class(['relative flex items-center justify-between px-4 py-5 sm:px-16 sm:py-6']) }}>
    <x-logo :color="$dark ? 'white' : 'dark'" class="!h-6 sm:!h-7" />
    <div @class(['flex items-center gap-4 text-xs font-bold uppercase tracking-[0.2em]', 'text-[#D4D4D8]' => $dark, 'text-[#3F3F46]' => ! $dark])>
        <span>{{ $act }}</span>
        <span class="hidden h-px w-6 bg-[#A1A1AA] sm:block"></span>
        <span class="hidden sm:inline">{{ $title }}</span>
    </div>
    @if (filled($exitUrl))
        <a href="{{ $exitUrl }}" class="flex items-center gap-2 text-sm font-bold">
            Sair
            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
        </a>
    @else
        <span class="w-12"></span>
    @endif
</header>
