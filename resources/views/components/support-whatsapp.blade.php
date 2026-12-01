@use('App\Enums\SupportAreaEnum')
@use('App\Support\Whatsapp\WhatsappWidget')

@props(['area'])

{{--
    Widget flutuante de atendimento pelo WhatsApp: um botão "Atendimento" que abre um menu
    com dois canais, Suporte (WHATSAPP_SUPPORT_PHONE) e Fale com o Flamma (comercial,
    número do WHATSAPP_URL). Cada canal leva uma mensagem com a página de origem.

    Tema: no claro (site e painéis) é a versão escura com degradê Flamma; no escuro dos
    painéis (classe .dark) é a versão rosa com menu branco. O rosa usado é #E8003C, e não
    #FD0342, para o texto branco do botão passar no contraste mínimo (4.5:1).

    Fica fora do login dos painéis e do checkout (WhatsappWidget::HIDDEN_ROUTES) e
    escondido para a equipe interna.

    O script de rastreio só mede o clique no Suporte, então só sai quando esse canal existe:
    com o widget só no comercial, a página não leva código do PostHog.
--}}

@php
    $area = $area instanceof SupportAreaEnum ? $area : SupportAreaEnum::from($area);
    $supportPhone = WhatsappWidget::supportPhone();
    $commercialPhone = WhatsappWidget::commercialPhone();
    $isInternalTeam = auth()->user()?->isInternalTeam() ?? false;
    $hiddenHere = WhatsappWidget::hiddenOnRoute(request()->route()?->getName());

    $channels = array_values(array_filter([
        filled($supportPhone) ? [
            'key' => 'suporte',
            'name' => 'Suporte',
            'description' => 'Dúvidas sobre o app, acesso e sua conta',
            'href' => WhatsappWidget::link($supportPhone, $area->whatsappMessage()),
            'tile' => 'bg-linear-to-br from-[#FD0342] to-[#FF7A33] text-white dark:bg-none dark:bg-[#FFE5EB] dark:text-[#E8003C]',
        ] : null,
        filled($commercialPhone) ? [
            'key' => 'comercial',
            'name' => 'Fale com o Flamma',
            'description' => 'Comercial: leve o Flamma para sua empresa',
            'href' => WhatsappWidget::link($commercialPhone, $area->commercialWhatsappMessage()),
            'tile' => 'bg-[#3A3A3B] text-[#FDFDFD] dark:bg-[#FFE5EB] dark:text-[#E8003C]',
        ] : null,
    ]));
@endphp

@if ($channels !== [] && ! $isInternalTeam && ! $hiddenHere)
    <div
        x-data="{ open: false }"
        x-on:keydown.escape.window="if (open) { open = false; $refs.toggle.focus() }"
        x-on:click.outside="open = false"
        data-whatsapp-widget="{{ $area->value }}"
        class="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] start-[max(1rem,env(safe-area-inset-left))] z-20 flex flex-col items-start gap-2.5"
    >
        <div
            id="atendimento-whatsapp-menu"
            x-cloak
            x-show="open"
            x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100 motion-reduce:transition-none"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="w-[min(18.75rem,calc(100vw-2rem))] overflow-hidden rounded-[1.25rem] bg-[#222221] shadow-[0_18px_40px_rgba(9,9,10,0.24),0_2px_6px_rgba(9,9,10,0.10)] dark:bg-white dark:ring-1 dark:ring-[#E8E9F1]"
        >
            <div class="flex flex-col gap-1 px-[1.125rem] pt-[1.125rem] pb-1.5">
                <p class="m-0 text-base leading-snug font-bold text-[#FDFDFD] dark:text-[#09090A]">Como podemos ajudar?</p>
                <p class="m-0 text-[0.8125rem] leading-snug text-[#B9B9BE] dark:text-[#4F4F4F]">Escolha um canal e converse com a gente pelo WhatsApp.</p>
            </div>

            <nav aria-label="Canais de atendimento" class="flex flex-col gap-0.5 p-2">
                @foreach ($channels as $channel)
                    <a
                        href="{{ $channel['href'] }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        x-on:click="open = false"
                        data-whatsapp-channel="{{ $channel['key'] }}"
                        @if ($channel['key'] === 'suporte') data-support-whatsapp="{{ $area->value }}" @endif
                        class="flex min-h-16 items-center gap-3 rounded-[0.875rem] p-3 text-[#FDFDFD] no-underline transition hover:bg-[#2E2E2F] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#FF7A33] dark:text-[#09090A] dark:hover:bg-[#F7F8FC] dark:focus-visible:outline-[#E8003C]"
                    >
                        <span @class(['flex size-[2.625rem] shrink-0 items-center justify-center rounded-xl', $channel['tile']])>
                            @if ($channel['key'] === 'suporte')
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" class="size-[1.375rem]">
                                    <path d="M8 3.5H16A5 5 0 0 1 21 8.5V12.5A5 5 0 0 1 16 17.5H11L8 21V17.5A5 5 0 0 1 3 12.5V8.5A5 5 0 0 1 8 3.5Z" />
                                    <path d="M13.6 10.5L15.9 10.5M12 12.1L12 14.4M10.4 10.5L8.1 10.5M12 8.9L12 6.6M13.13 11.63L14.76 13.26M10.87 11.63L9.24 13.26M10.87 9.37L9.24 7.74M13.13 9.37L14.76 7.74" />
                                </svg>
                            @else
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" class="size-[1.375rem]">
                                    <rect x="3" y="7" width="18" height="13" rx="3" />
                                    <path d="M9 7V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5V7" />
                                    <path d="M3 12.5h18" />
                                </svg>
                            @endif
                        </span>

                        <span class="flex flex-1 flex-col gap-0.5">
                            <span class="text-[0.9375rem] leading-tight font-bold">{{ $channel['name'] }}</span>
                            <span class="text-[0.8125rem] leading-snug text-[#B9B9BE] dark:text-[#4F4F4F]">{{ $channel['description'] }}</span>
                            <span class="sr-only">(abre o WhatsApp em nova aba)</span>
                        </span>

                        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" class="size-5 shrink-0 text-[#FF7A33] dark:text-[#E8003C]">
                            <x-whatsapp-glyph />
                        </svg>
                    </a>
                @endforeach
            </nav>
        </div>

        <button
            type="button"
            x-ref="toggle"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()"
            aria-expanded="false"
            aria-controls="atendimento-whatsapp-menu"
            aria-label="Atendimento pelo WhatsApp"
            class="inline-flex h-[3.25rem] min-w-11 cursor-pointer items-center gap-2.5 rounded-full border-0 bg-[#222221] ps-2 pe-4 text-[0.9375rem] font-bold text-[#FDFDFD] shadow-[0_8px_20px_rgba(9,9,10,0.20)] transition active:scale-[0.97] motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#09090A] dark:bg-[#E8003C] dark:text-white dark:focus-visible:outline-white"
        >
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-[#FD0342] to-[#FF7A33] text-white dark:bg-none dark:bg-white dark:text-[#E8003C]">
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor" class="size-5">
                    <x-whatsapp-glyph />
                </svg>
            </span>

            <span class="max-[22.5rem]:sr-only">Atendimento</span>

            <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="size-[1.125rem] shrink-0 transition-transform motion-reduce:transition-none" x-bind:class="open && 'rotate-180'">
                <path d="M6 15l6-6 6 6" />
            </svg>
        </button>
    </div>

    @once
        <style>
            .fi-body:has([data-whatsapp-widget]) .fi-sidebar-nav,
            .fi-body:has([data-whatsapp-widget]) .fi-main-ctn {
                padding-bottom: calc(var(--spacing) * 20);
            }
        </style>

        @if (filled($supportPhone))
            <script>
                document.addEventListener('click', function (event) {
                    if (! (event.target instanceof Element)) {
                        return;
                    }

                    var link = event.target.closest('[data-support-whatsapp]');

                    if (! link || ! window.posthog || typeof window.posthog.capture !== 'function') {
                        return;
                    }

                    try {
                        window.posthog.capture('suporte_whatsapp_clicado', {
                            area: link.dataset.supportWhatsapp,
                            button_location: 'floating_bottom_left',
                            product_name: 'Flamma',
                        });
                    } catch (error) {}
                });
            </script>
        @endif
    @endonce
@endif
