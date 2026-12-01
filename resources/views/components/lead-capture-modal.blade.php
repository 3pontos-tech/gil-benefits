{{--
    Modal de captura aberto por qualquer link marcado com data-lead-capture (os botões
    que levam ao WhatsApp). A interceptação fica centralizada em resources/js/lead-capture.js.
    Os passos do fluxo entram nas stories 541 e 542; enquanto isso o modal oferece
    o link original, para ninguém ficar sem saída.
--}}
<div
    x-data="{
        isOpen: false,
        destination: @js(config('services.whatsapp.url')),
        origin: { label: null, page: null },
        open(detail) {
            this.destination = detail.destination || this.destination;
            this.origin = { label: detail.label ?? null, page: detail.page ?? null };
            this.isOpen = true;
        },
        close() {
            this.isOpen = false;
        },
    }"
    x-on:lead-capture:open.window="open($event.detail)"
    x-on:keydown.escape.window="isOpen && close()"
    x-show="isOpen"
    x-cloak
    data-lead-capture-modal
    class="fixed inset-0 z-60 flex items-center justify-center p-4"
>
    <div
        x-show="isOpen"
        x-transition.opacity
        x-on:click="close()"
        class="absolute inset-0 bg-black/50"
        aria-hidden="true"
    ></div>

    {{-- x-trap prende o foco, trava o scroll da página e devolve o foco ao botão de origem ao fechar. --}}
    <div
        x-show="isOpen"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-4"
        x-trap.noscroll="isOpen"
        role="dialog"
        aria-modal="true"
        aria-labelledby="lead-capture-title"
        class="relative max-h-[calc(100dvh-2rem)] w-full max-w-[420px] overflow-y-auto overscroll-contain bg-white px-6 py-8 text-left text-dark shadow-xl"
    >
        <button
            type="button"
            x-on:click="close()"
            aria-label="Fechar"
            class="absolute top-3 right-3 flex size-8 cursor-pointer items-center justify-center text-medium transition-colors hover:text-dark"
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>

        <h2 id="lead-capture-title" class="text-2xl leading-[1.5] font-bold">
            Fale com o time da Flamma
        </h2>

        <div data-lead-capture-steps class="mt-4">
            <p class="text-base text-medium">
                Em instantes você poderá responder algumas perguntas rápidas antes de abrir a conversa.
            </p>

            <x-button
                class="mt-6 w-full!"
                variant="flat"
                size="xl"
                :href="config('services.whatsapp.url')"
                x-bind:href="destination"
                data-lead-capture-destination
                target="_blank"
                rel="noopener noreferrer"
            >
                Abrir conversa no WhatsApp
            </x-button>
        </div>
    </div>
</div>
