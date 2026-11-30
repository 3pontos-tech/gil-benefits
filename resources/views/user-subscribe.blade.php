@php
    use Illuminate\Support\Number;
    use TresPontosTech\PanelApp\Filament\Pages\UserSubscribePage as Journey;
@endphp

@php
    $money = fn (int $cents): string => Number::currency($cents / 100, 'BRL', 'pt_BR');
    $step = $this->step;
    $dark = $step === Journey::STEP_COMMITMENT;
    $act = match (true) {
        $step === Journey::STEP_PROLOGUE => ['Prólogo', $planName],
        $dark => ['Ato II', 'O compromisso'],
        default => ['Ato I', 'Você'],
    };
    $progress = [Journey::STEP_NAME => 15, Journey::STEP_EMAIL => 25, Journey::STEP_TAX_ID => 35, Journey::STEP_PHONE => 45, Journey::STEP_COMMITMENT => 70][$step] ?? 0;
    $chips = array_values(array_filter([
        $step > Journey::STEP_NAME ? $this->name : null,
        $step > Journey::STEP_EMAIL ? $email : null,
        $step > Journey::STEP_TAX_ID && filled($taxIdEnding) ? 'CPF •••' . $taxIdEnding : null,
        $step > Journey::STEP_PHONE && filled($this->phone) ? $this->phone : null,
    ]));
    $accent = $dark ? 'text-[#FF6B8B]' : 'text-[#E00339]';
    $muted = $dark ? 'text-[#D4D4D8]' : 'text-[#52525B]';
    $input = 'w-full border-0 border-b bg-transparent px-0 pb-3 text-3xl outline-none placeholder:text-[#A1A1AA] focus:ring-0';
@endphp

<div x-data x-on:keydown.enter.window="if (! $event.target.closest('form, a, button')) { $event.preventDefault(); $wire.next() }" @class([
    'relative flex min-h-screen flex-col overflow-hidden font-[\'Space_Grotesk\',sans-serif] transition-colors',
    'bg-[#3A3A3A] text-white' => $dark,
    'bg-[#F8F8FC] text-[#0B0B0F]' => ! $dark,
])>
    <div aria-hidden="true" class="pointer-events-none hidden lg:block">
        <svg class="absolute right-[110px] top-[100px] h-10 w-10 text-[#FF0A4E]" viewBox="0 0 40 40" fill="currentColor">
            <rect x="16" y="0" width="8" height="40" />
            <rect x="16" y="0" width="8" height="40" transform="rotate(60 20 20)" />
            <rect x="16" y="0" width="8" height="40" transform="rotate(-60 20 20)" />
        </svg>
        <div @class(['absolute left-0 top-[410px] h-[145px] w-[95px]', 'bg-[#5B2F3B]' => $dark, 'bg-[#FDE7EE]' => ! $dark])></div>
        <div @class(['absolute right-0 top-[250px] h-[310px] w-[245px]', 'bg-[#484848]' => $dark, 'bg-[#F1F2F6]' => ! $dark])></div>
        <svg class="absolute bottom-[110px] left-0 h-[105px] w-[95px] text-[#FF1F5A]" viewBox="0 0 95 105" fill="currentColor">
            <path d="M0 0h92v22H38l56 56-16 16-56-56v66H0z" />
        </svg>
    </div>

    <header class="relative flex items-center justify-between px-6 py-6 sm:px-16">
        <x-logo :color="$dark ? 'white' : 'dark'" class="!h-7" />
        <div @class(['hidden items-center gap-4 text-xs font-bold uppercase tracking-[0.2em] sm:flex', 'text-[#D4D4D8]' => $dark, 'text-[#3F3F46]' => ! $dark])>
            <span>{{ $act[0] }}</span>
            <span class="h-px w-6 bg-[#A1A1AA]"></span>
            <span>{{ $act[1] }}</span>
        </div>
        <a href="{{ $plansUrl }}" class="flex items-center gap-2 text-sm font-bold">
            Sair
            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
        </a>
    </header>

    <main class="relative flex flex-1 items-center px-6 py-10 sm:px-16 lg:px-[180px]">
        <form wire:submit="next" class="w-full max-w-[720px]" wire:key="step-{{ $step }}">
            @if ($step === Journey::STEP_PROLOGUE)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">
                    {{ $planName }} · {{ $money($priceInCents) }} por mês
                </p>
                <h1 class="mt-6 text-5xl font-bold leading-tight">
                    Você escolheu<br><span class="text-[#E00339]">cuidar do seu futuro.</span>
                </h1>
                <p class="mt-6 text-lg text-[#52525B]">São 4 perguntas e o pagamento. Leva uns 2 minutos.</p>
            @elseif ($step === Journey::STEP_NAME)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">1 de 4</p>
                <h1 class="mt-6 text-5xl font-bold leading-tight">Como a gente<br><span class="text-[#E00339]">te chama?</span></h1>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-[#52525B]">Nome e sobrenome. É assim que seu planejador vai te conhecer.</p>
                <input type="text" wire:model="name" autofocus autocomplete="name" placeholder="Seu nome" aria-label="Seu nome"
                    @class([$input, 'mt-10', 'border-[#E00339]' => $errors->has('name'), 'border-[#D4D4D8]' => ! $errors->has('name')]) />
            @elseif ($step === Journey::STEP_EMAIL)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">2 de 4</p>
                <h1 class="mt-6 text-5xl font-bold leading-tight">Prazer, <span class="text-[#E00339]">{{ $firstName }}.</span><br>Qual o seu e-mail?</h1>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-[#52525B]">É lá que chegam o seu acesso e o convite para a primeira conversa.</p>
                <input type="email" value="{{ $email }}" readonly aria-label="Seu e-mail" class="{{ $input }} mt-10 border-[#D4D4D8] text-[#3F3F46]" />
                <p class="mt-3 text-sm text-[#71717A]">É o e-mail da sua conta.</p>
            @elseif ($step === Journey::STEP_TAX_ID)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">3 de 4</p>
                <h1 class="mt-6 text-5xl font-bold leading-tight">Agora, <span class="text-[#E00339]">seu CPF.</span></h1>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-[#52525B]">Serve só para a nota fiscal. O que você conversa com seu planejador fica entre vocês.</p>
                @if (filled($taxId))
                    <input type="text" value="{{ $taxId }}" readonly aria-label="Seu CPF" class="{{ $input }} mt-10 border-[#D4D4D8] text-[#3F3F46]" />
                    <p class="mt-3 text-sm text-[#71717A]">É o CPF da sua conta.</p>
                @else
                    <p class="mt-10 text-base text-[#3F3F46]">Você informa o CPF no pagamento.</p>
                @endif
            @elseif ($step === Journey::STEP_PHONE)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">4 de 4</p>
                <h1 class="mt-6 text-5xl font-bold leading-tight">{{ $firstName }}, e o<br>seu <span class="text-[#E00339]">WhatsApp?</span></h1>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-[#52525B]">É por lá que seu planejador te chama para marcar a primeira conversa.</p>
                <div class="mt-10 flex items-end gap-3">
                    <span class="pb-3 text-3xl text-[#71717A]">+55</span>
                    <input type="tel" wire:model="phone" autofocus autocomplete="tel-national" x-mask:dynamic="$input.replace(/\D/g, '').length > 10 ? '(99) 99999-9999' : '(99) 9999-99999'" placeholder="(11) 90000-0000" aria-label="Seu WhatsApp"
                        @class([$input, 'border-[#E00339]' => $errors->has('phone'), 'border-[#D4D4D8]' => ! $errors->has('phone')]) />
                </div>
            @else
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#FF6B8B]">O compromisso</p>
                <p class="mt-6 flex items-start gap-3 font-bold">
                    <span class="mt-3 text-3xl text-[#D4D4D8]">R$</span>
                    <span class="text-[110px] leading-none">{{ Number::format($priceInCents / 100, precision: $priceInCents % 100 === 0 ? 0 : 2, locale: 'pt_BR') }}</span>
                    <span class="mt-auto pb-2 text-3xl font-normal text-[#D4D4D8]">/mês</span>
                </p>
                <p class="mt-8 max-w-md text-2xl leading-snug">
                    Menos de <span class="font-bold text-[#FF6B8B]">{{ $money($perDayCents) }}</span> por dia para ter um especialista do seu lado.
                </p>
                <div class="mt-8 grid gap-6 border-t border-[#52525B] pt-5 sm:grid-cols-2">
                    <div class="flex gap-3">
                        <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-[#FF6B8B]"></span>
                        <div>
                            <p class="font-bold">Hoje</p>
                            <p class="text-sm text-[#D4D4D8]">1º mês · {{ $money($todayCents) }}</p>
                            @if ($coupon)
                                <p class="text-sm text-[#D4D4D8]">{{ $coupon->summary() }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full border border-[#FF6B8B]"></span>
                        <div>
                            <p class="font-bold">A partir de {{ $nextChargeOn->format('d/m') }}</p>
                            <p class="text-sm text-[#D4D4D8]">Todo mês, na mesma forma de pagamento. Cancele quando quiser.</p>
                        </div>
                    </div>
                </div>
            @endif

            @if ($errors->any())
                <p class="mt-3 text-sm font-bold text-[#E00339]">{{ $errors->first() }}</p>
            @endif

            <div class="mt-10 flex items-center gap-5">
                <button type="submit" wire:loading.attr="disabled"
                    class="inline-flex h-[54px] items-center gap-3 rounded-[6px] bg-[#E00339] px-8 text-sm font-bold text-white disabled:opacity-60">
                    {{ match (true) { $step === Journey::STEP_PROLOGUE => 'Começar', $dark => 'Ir para o pagamento', default => 'OK' } }}
                    <x-filament::icon icon="heroicon-o-arrow-right" class="h-4 w-4" />
                </button>
                @unless ($dark)
                    <span class="hidden items-center gap-2 text-xs text-[#52525B] sm:flex">
                        @if ($step === Journey::STEP_PROLOGUE) ou aperte @endif
                        <kbd class="border border-[#D4D4D8] bg-white px-1.5 py-0.5 font-sans font-bold text-[#0B0B0F]">Enter ↵</kbd>
                        @unless ($step === Journey::STEP_PROLOGUE) para confirmar @endunless
                    </span>
                @endunless
            </div>
        </form>
    </main>

    @unless ($step === Journey::STEP_PROLOGUE)
        <footer class="relative flex flex-col gap-4 px-6 pb-6 sm:px-16 lg:flex-row lg:items-center">
            <button type="button" wire:click="back" class="flex items-center gap-2 text-sm font-bold">
                <x-filament::icon icon="heroicon-o-arrow-left" class="h-4 w-4" /> Voltar
            </button>
            <div @class(['h-0.5 flex-1 lg:mx-8', 'bg-[#52525B]' => $dark, 'bg-[#E4E4E7]' => ! $dark])>
                <div class="h-full bg-[#FF3D6E]" style="width: {{ $progress }}%"></div>
            </div>
            @if ($chips !== [])
                <div class="flex flex-wrap gap-2 text-sm">
                    @foreach ($chips as $chip)
                        <span @class(['border px-3 py-2', 'border-[#71717A]' => $dark, 'border-[#E4E4E7] bg-white' => ! $dark])>{{ $chip }}</span>
                    @endforeach
                </div>
            @endif
        </footer>
    @endunless
</div>
