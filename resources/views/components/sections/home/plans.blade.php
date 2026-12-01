@php
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;

    // O texto do WhatsApp muda por botão para o time comercial saber de qual pedido veio a conversa.
    $whatsapp = fn (string $message): string => Str::before((string) config('services.whatsapp.url'), '?') . '?text=' . rawurlencode($message);

    $quoteUrl = $whatsapp('Olá! Quero uma cotação personalizada do Plano Cuidado da Flamma para a minha empresa.');
    $secrecyUrl = $whatsapp('Olá! Quero entender como a Flamma cuida do sigilo das conversas com o consultor.');
    $registerUrl = route('filament.app.auth.register');

    [$priceWhole, $priceCents] = explode(',', Number::format((float) config('services.plans.personal.price'), precision: 2, locale: 'pt_BR'));

    $companyItems = [
        'Campanhas do calendário padrão Flamma',
        ['Atendimento individual com planejador financeiro', '(até 1h por mês)'],
        '2 palestras personalizadas por ano',
        'Reunião mensal de indicadores',
        '2 ativações personalizadas por semestre',
    ];

    $personItems = [
        'Atendimento individual com planejador financeiro',
        'Relatórios personalizados',
        'Conteúdos e Trilhas',
        'Acesso ao Canal de Produtos',
    ];
@endphp

<section id="planos"
         x-data="{
             tab: 'company',
             tabs: ['company', 'person'],
             select(tab, focus = false) {
                 this.tab = tab;
                 if (focus) this.$nextTick(() => this.$refs[tab].focus());
             },
             move(step) {
                 this.select(this.tabs[(this.tabs.indexOf(this.tab) + step + this.tabs.length) % this.tabs.length], true);
             },
         }"
         {{ $attributes->class('relative isolate mx-auto mt-24 max-w-[1800px] scroll-mt-28 px-5 sm:px-8 lg:mt-20 lg:px-[62px]') }}>
    <x-graphism type="arrow" data-fm-static class="absolute left-1/2 top-0 -z-10 -ml-[50vw] hidden h-[135px] w-[122px] lg:block" />
    <div class="absolute left-1/2 top-[268px] -z-10 -ml-[50vw] hidden h-[187px] w-[104px] bg-brand-primary/12 lg:block" aria-hidden="true"></div>
    <div class="absolute right-1/2 top-[331px] -z-10 -mr-[50vw] hidden h-[288px] w-[245px] bg-elevation-01dp lg:block" aria-hidden="true"></div>

    <header class="mx-auto flex max-w-[880px] flex-col items-center gap-2.5 text-center">
        <p class="fm-reveal text-xs font-bold uppercase tracking-[0.14em] text-brand-primary">Planos Flamma</p>
        <h2 class="fm-reveal text-balance text-[22px] font-bold leading-[1.14] tracking-[-0.01em] text-high lg:text-[33px]" data-fm-delay="1">
            O plano acompanha o <span class="text-brand-primary">crescimento</span> do seu time
        </h2>
        <p class="fm-reveal text-pretty text-[13px] leading-[1.6] text-medium lg:text-[14.4px]" data-fm-delay="2">
            Soluções completas para pessoas e empresas. Escolha por onde começar.
        </p>
    </header>

    <div class="fm-reveal mx-auto mt-6 flex max-w-[620px] flex-col gap-1.5 rounded border border-outline-light bg-elevation-01dp p-1.5 shadow-[0_4px_14px_rgba(16,16,30,0.06)] sm:flex-row"
         role="tablist"
         aria-label="Para quem é o plano?"
         @keydown.arrow-right.prevent="move(1)"
         @keydown.arrow-down.prevent="move(1)"
         @keydown.arrow-left.prevent="move(-1)"
         @keydown.arrow-up.prevent="move(-1)"
         @keydown.home.prevent="select('company', true)"
         @keydown.end.prevent="select('person', true)">
        <button type="button"
                id="planos-tab-company"
                x-ref="company"
                role="tab"
                aria-controls="planos-panel-company"
                :aria-selected="tab === 'company'"
                :tabindex="tab === 'company' ? 0 : -1"
                @click="select('company')"
                class="flex flex-1 cursor-pointer items-center gap-3 rounded-[2px] px-4 py-3 text-left transition-all duration-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-primary sm:justify-center sm:py-2.5"
                :class="tab === 'company' ? 'bg-brand-primary text-light shadow-[0_12px_28px_rgba(253,3,66,0.35)]' : 'text-medium hover:text-high'">
            <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" />
                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" />
                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" />
                <path d="M10 6h4M10 10h4M10 14h4M10 18h4" />
            </svg>
            <span class="flex flex-col gap-0.5">
                <span class="text-[13px] font-bold leading-tight sm:text-[14.4px]">Para a minha empresa</span>
                <span class="text-[10.5px] font-medium opacity-80 sm:text-[11.5px]">RH, lideranças e times</span>
            </span>
        </button>
        <button type="button"
                id="planos-tab-person"
                x-ref="person"
                role="tab"
                aria-controls="planos-panel-person"
                :aria-selected="tab === 'person'"
                :tabindex="tab === 'person' ? 0 : -1"
                @click="select('person')"
                class="flex flex-1 cursor-pointer items-center gap-3 rounded-[2px] px-4 py-3 text-left transition-all duration-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-primary sm:justify-center sm:py-2.5"
                :class="tab === 'person' ? 'bg-gray-900 text-light shadow-[0_12px_28px_rgba(16,16,30,0.3)]' : 'text-medium hover:text-high'">
            <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="8" r="5" />
                <path d="M20 21a8 8 0 0 0-16 0" />
            </svg>
            <span class="flex flex-col gap-0.5">
                <span class="text-[13px] font-bold leading-tight sm:text-[14.4px]">Para mim</span>
                <span class="text-[10.5px] font-medium opacity-80 sm:text-[11.5px]">Pessoa física</span>
            </span>
        </button>
    </div>

    <div class="fm-reveal relative mt-6" data-fm-delay="1">
        <x-graphism type="asterisk" data-fm-static class="absolute -right-2 -top-[15px] z-10 size-[54px] lg:-right-3.5 lg:-top-6 lg:size-[78px]" />

        <div id="planos-panel-company"
             role="tabpanel"
             aria-labelledby="planos-tab-company"
             x-show="tab === 'company'"
             class="grid gap-5 rounded border border-outline-light bg-white p-3.5 shadow-[0_14px_17px_rgba(16,16,30,0.1)] lg:grid-cols-[minmax(0,500fr)_minmax(0,750fr)] lg:gap-8 lg:p-[17px]">
            <div class="relative min-h-[194px] lg:min-h-[300px]">
                <div class="absolute -bottom-3 -left-3 h-[86px] w-[141px] bg-linear-to-br from-[#f1785a] via-brand-primary to-[#ff7b33] lg:-left-4 lg:bottom-[-16px] lg:h-[196px] lg:w-[290px]" aria-hidden="true"></div>
                <img src="{{ asset('img/home/planos-empresa.webp') }}"
                     alt="Time trabalhando lado a lado em um escritório"
                     width="1527" height="1030" loading="lazy"
                     class="relative h-full w-full rounded object-cover">
                <p class="absolute bottom-2 right-2.5 flex flex-col gap-0.5 bg-white/95 px-[13px] py-2 shadow-[0_14px_34px_rgba(16,16,30,0.1)] backdrop-blur-sm lg:bottom-3.5 lg:right-3.5">
                    <span class="text-sm font-bold leading-tight text-high lg:text-[15px]">Até 1h por mês</span>
                    <span class="text-xs font-medium text-medium">para cada pessoa do time</span>
                </p>
            </div>

            <div class="flex flex-col items-start justify-center gap-[9px] px-1.5 py-1 lg:p-3">
                <p class="bg-brand-primary px-3 py-[5px] text-[11px] font-bold uppercase tracking-[0.14em] text-light">Para sua empresa</p>
                <h3 class="text-2xl font-bold leading-[1.1] tracking-[-0.01em] text-high lg:text-[34.5px]">Plano <span class="text-brand-primary">Cuidado</span></h3>
                <p class="max-w-[443px] text-pretty text-[13px] leading-[1.5] text-medium lg:text-[14.4px]">
                    Educação + cuidado individual para um time mais tranquilo, produtivo e preparado para o futuro.
                </p>

                <ul class="mt-0.5 grid w-full gap-x-6 lg:grid-cols-2">
                    @foreach ($companyItems as $item)
                        <li class="flex items-center gap-2.5 py-2 text-[12.5px] font-medium leading-[1.35] text-dark lg:py-[7px] lg:text-[13.25px] {{ $loop->first ? '' : 'border-t border-outline-light' }} {{ $loop->iteration === 2 ? 'lg:border-t-0' : '' }}">
                            <x-graphism type="asterisk" class="size-5 lg:size-[17px]" />
                            <span>
                                @if (is_array($item))
                                    {{ $item[0] }} <span class="text-medium">{{ $item[1] }}</span>
                                @else
                                    {{ $item }}
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>

                <div class="flex w-full flex-col gap-[9px] pt-1 lg:flex-row lg:items-center lg:gap-[18px]">
                    <x-button class="fm-btn border-transparent! bg-[#e00339]! py-3.5!" variant="flat" size="xl" href="{{ $quoteUrl }}" data-lead-capture target="_blank" rel="noopener">
                        Obter cotação personalizada <span aria-hidden="true">→</span>
                    </x-button>
                    <p class="max-w-[247px] text-xs leading-[1.4] text-medium">Nossos consultores montam o escopo junto com o seu RH.</p>
                </div>
            </div>
        </div>

        <div id="planos-panel-person"
             role="tabpanel"
             aria-labelledby="planos-tab-person"
             x-show="tab === 'person'"
             x-cloak
             class="grid gap-5 rounded border border-transparent bg-gray-900 p-3.5 shadow-[0_28px_30px_rgba(16,16,30,0.16)] lg:grid-cols-[minmax(0,500fr)_minmax(0,750fr)] lg:gap-8 lg:p-[17px]">
            <div class="relative min-h-[194px] lg:min-h-[300px]">
                <div class="absolute -bottom-3 -left-3 h-[86px] w-[141px] bg-linear-to-br from-brand-primary to-[#ff803c] lg:-left-4 lg:bottom-[-16px] lg:h-[196px] lg:w-[290px]" aria-hidden="true"></div>
                <img src="{{ asset('img/home/planos-pessoa.webp') }}"
                     alt="Mulher analisando um relatório financeiro na mesa de trabalho"
                     width="1527" height="1030" loading="lazy"
                     class="relative h-full w-full rounded object-cover">
                <p class="absolute bottom-2 right-2.5 flex flex-col gap-0.5 bg-white/95 px-[13px] py-2 shadow-[0_14px_34px_rgba(16,16,30,0.1)] backdrop-blur-sm lg:bottom-3.5 lg:right-3.5">
                    <span class="text-sm font-bold leading-tight text-high lg:text-[15px]">No seu ritmo</span>
                    <span class="text-xs font-medium text-medium">com apoio de um especialista</span>
                </p>
            </div>

            <div class="flex flex-col items-start justify-center gap-[9px] px-1.5 py-1 lg:p-3">
                <p class="bg-brand-primary px-3 py-[5px] text-[11px] font-bold uppercase tracking-[0.14em] text-light">Para você</p>
                <h3 class="text-2xl font-bold leading-[1.1] tracking-[-0.01em] text-light lg:text-[34.5px]">Para <span class="text-brand-primary">Você</span></h3>
                <p class="max-w-[443px] text-pretty text-[13px] leading-[1.5] text-light/70 lg:text-[14.4px]">
                    Cuidado financeiro no seu ritmo, com o suporte de um especialista.
                </p>

                <p class="mt-0.5 flex items-baseline gap-2 text-[#ff2f63]">
                    <span class="text-[13px] font-medium text-light/70">A partir de</span>
                    <span class="flex items-baseline font-bold">
                        <span class="text-sm lg:text-[17px]">R$</span>
                        <span class="mx-1.5 text-[30px] leading-none tracking-[-0.02em] lg:text-[40px]" data-testid="personal-plan-price">{{ $priceWhole }}</span>
                        <span class="text-sm lg:text-[17px]">,{{ $priceCents }}</span>
                    </span>
                </p>

                <ul class="mt-0.5 grid w-full gap-x-6 lg:grid-cols-2">
                    @foreach ($personItems as $item)
                        <li class="flex items-center gap-2.5 py-2 text-[12.5px] font-medium leading-[1.35] text-light lg:py-[7px] lg:text-[13.25px] {{ $loop->first ? '' : 'border-t border-white/15' }} {{ $loop->iteration === 2 ? 'lg:border-t-0' : '' }}">
                            <x-graphism type="asterisk" class="size-5 lg:size-[17px]" />
                            <span>{{ $item }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="flex w-full flex-col gap-[9px] pt-1 lg:flex-row lg:items-center lg:gap-[18px]">
                    <x-button class="fm-btn border-transparent! bg-[#e00339]! py-3.5!" variant="flat" size="xl" href="{{ $registerUrl }}">
                        Cuide do seu futuro agora <span aria-hidden="true">→</span>
                    </x-button>
                    <p class="max-w-[247px] text-xs leading-[1.4] text-light/70">Fale com a gente para começar o seu acompanhamento.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="fm-reveal mt-6 hidden items-center gap-8 bg-gray-900 px-7 py-[18px] lg:flex" data-fm-delay="2">
        <x-logo color="light" class="h-[22px] w-[108px] shrink-0" />
        <p class="border-l-2 border-white/25 pl-[34px] text-[17px] font-bold text-light">
            Saúde financeira <span class="text-brand-primary">é saúde</span>.
        </p>
        <p class="ml-auto max-w-[333px] text-[13px] leading-normal text-light/70">
            Sigilo total: o que é conversado com o consultor fica entre vocês.
            <a href="{{ $secrecyUrl }}" data-lead-capture target="_blank" rel="noopener"
               class="border-b border-[#ff6f92] font-bold text-[#ff6f92] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ff6f92]">
                Como cuidamos disso <span aria-hidden="true">→</span>
            </a>
        </p>
    </div>
</section>
