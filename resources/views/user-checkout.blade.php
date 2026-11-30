@php use Illuminate\Support\Number; use TresPontosTech\Discounts\DTOs\DiscountOffer; @endphp

@php
    /** @var DiscountOffer|null $coupon */
    $amountDueCents = $coupon?->discountedAmountCents ?? $priceInCents;
    $money = fn (int $cents): string => Number::currency($cents / 100, 'BRL', 'pt_BR');
    $pixGenerated = $this->pix !== null;
    $details = ! $this->detailsConfirmed;
    $summary = ['planName' => $planName, 'priceInCents' => $priceInCents, 'coupon' => $coupon, 'amountDueCents' => $amountDueCents];
    $input = 'mt-1 h-[54px] w-full rounded-[4px] border px-4 focus:border-[#E00339] focus:ring-0';
@endphp

<div
    x-data="{ method: 'card', summaryOpen: false }"
    class="flex min-h-screen flex-col overflow-x-hidden bg-[#F8F8FC] font-['Space_Grotesk',sans-serif] text-[#0B0B0F]"
>
    @if ($this->purchaseCompleted)
        @include('user-checkout-welcome', [
            'planName' => $planName,
            'buyerName' => $this->name,
            'buyerEmail' => $this->email,
            'buyerTaxIdEnding' => $buyerTaxIdEnding,
            'buyerPhone' => $this->phone,
            'holderName' => $this->holderName,
            'receipt' => $this->receipt,
            'dashboardUrl' => $dashboardUrl,
            'anamneseCompleted' => $anamneseCompleted,
        ])
    @else
    <header class="flex items-center justify-between px-4 py-5 sm:px-16 sm:py-6">
        <x-logo color="dark" class="!h-6 sm:!h-7" />
        <div class="flex items-center gap-4 text-xs font-bold uppercase tracking-[0.2em] text-[#3F3F46]">
            <span>Ato II</span>
            <span class="hidden h-px w-6 bg-[#A1A1AA] sm:block"></span>
            <span class="hidden sm:inline">O compromisso</span>
        </div>
        <a href="{{ $plansUrl }}" class="flex items-center gap-2 text-sm font-bold">
            Sair
            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
        </a>
    </header>

    <main class="grid flex-1 gap-6 px-4 pb-10 sm:gap-10 sm:px-16 lg:grid-cols-[280px_1fr]">
        <section class="pt-2 lg:pt-16">
            @if ($details)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Seus dados</p>
                <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">Confere se está <span class="text-[#E00339]">tudo certo.</span></h1>
                <p class="mt-4 text-base leading-relaxed text-[#52525B] sm:mt-6">Trouxemos o que você já respondeu. É só ajustar se precisar.</p>
            @elseif ($pixGenerated)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Pagamento</p>
                <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">
                    <span class="sm:hidden">Copie o código <span class="text-[#E00339]">e cole no banco.</span></span>
                    <span class="hidden sm:inline">Esperando <span class="text-[#E00339]">o seu banco.</span></span>
                </h1>
                <p class="mt-4 text-base leading-relaxed text-[#52525B] sm:mt-6">Assim que o Pix cair, esta tela avança sozinha. Pode deixar ela aberta.</p>
            @else
                <div x-show="method === 'card'">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Último passo</p>
                    <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">Pagamento <span class="text-[#E00339] lg:block">100% seguro.</span></h1>
                    <p class="mt-4 hidden text-base leading-relaxed text-[#52525B] sm:mt-6 sm:block">Os dados do cartão vão criptografados direto para o processador. A Flamma não vê nem guarda o número.</p>
                </div>
                <div x-show="method === 'pix'" x-cloak>
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Pagamento</p>
                    <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">Pix, <span class="text-[#E00339]">na hora.</span></h1>
                    <p class="mt-4 hidden text-base leading-relaxed text-[#52525B] sm:mt-6 sm:block">Pague pelo app do seu banco. A confirmação chega em segundos, sem digitar cartão.</p>
                </div>
            @endif
        </section>

        <section class="min-w-0 border border-[#E4E4E7] bg-white p-2 sm:p-3">
            <div class="flex items-center justify-between bg-black px-4 py-4 sm:px-6 sm:py-5">
                <x-logo color="white" class="!h-6 sm:!h-7" />
                <div class="flex items-center gap-2 border border-[#52525B] px-3 py-2 text-[10px] font-medium uppercase leading-tight text-white">
                    <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                    <span class="hidden sm:inline">Pagamento<br><span class="text-[#A1A1AA]">100% seguro</span></span>
                </div>
            </div>
            <div class="bg-[#E00339] px-4 py-3 text-center text-[11px] font-bold uppercase tracking-[0.15em] text-white sm:px-6 sm:text-xs">
                Garanta seu acesso agora e comece a implementar hoje mesmo
            </div>

            <div class="mt-3 border border-[#E4E4E7] xl:hidden">
                <button type="button" @click="summaryOpen = ! summaryOpen" :aria-expanded="summaryOpen"
                    class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left">
                    <span>
                        <span class="block text-sm font-bold">Resumo da compra</span>
                        <span class="block text-xs text-[#52525B]">{{ $planName }}</span>
                    </span>
                    <span class="flex items-center gap-2 text-sm font-bold text-[#E00339]">
                        {{ $money($amountDueCents) }}{{ $coupon ? '' : '/mês' }}
                        <x-filament::icon icon="heroicon-o-chevron-down" class="h-4 w-4 transition" x-bind:class="summaryOpen && 'rotate-180'" />
                    </span>
                </button>
                <div x-show="summaryOpen" x-cloak class="px-4 pb-4">
                    @include('checkout.subscription-summary', $summary)
                </div>
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_340px]">
                <div class="min-w-0">
                    <div class="flex items-center gap-3 px-1">
                        <div class="flex flex-col items-center gap-2">
                            <span @class(['flex h-11 w-11 items-center justify-center', 'bg-black text-white' => $details, 'bg-[#FDECEF] text-[#E00339]' => ! $details])>
                                <x-filament::icon :icon="$details ? 'heroicon-o-user' : 'heroicon-o-check'" class="h-4 w-4" />
                            </span>
                            <span class="text-center text-xs font-medium">Informações pessoais</span>
                        </div>
                        <span @class(['mb-6 h-px flex-1', 'bg-[#E4E4E7]' => $details, 'bg-[#E00339]/50' => ! $details])></span>
                        <div class="flex flex-col items-center gap-2">
                            <span @class(['flex h-11 w-11 items-center justify-center', 'border border-[#D4D4D8] bg-white text-[#52525B]' => $details, 'bg-black text-white' => ! $details])>
                                <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                            </span>
                            <span class="text-xs font-medium">Pagamento</span>
                        </div>
                    </div>

                    <div class="mt-4 border border-[#E4E4E7] p-4 sm:p-6">
                        @if ($details)
                            <div class="flex items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[4px] bg-[#FDECEF] text-[#E00339]">
                                    <x-filament::icon icon="heroicon-o-user" class="h-4 w-4" />
                                </span>
                                <div>
                                    <h2 class="text-lg font-bold">Dados pessoais</h2>
                                    <p class="text-sm text-[#52525B]">Confira os dados para continuar.</p>
                                </div>
                            </div>

                            <form wire:submit="confirmDetails" class="mt-5 space-y-3" novalidate>
                                <label class="block text-sm font-medium">
                                    Nome e sobrenome
                                    <input type="text" wire:model="name" autocomplete="name" @class([$input, 'border-[#E00339]' => $errors->has('name'), 'border-[#D4D4D8]' => ! $errors->has('name')]) />
                                    @error('name') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                                </label>
                                <label class="block text-sm font-medium">
                                    E-mail
                                    <input type="email" wire:model="email" inputmode="email" autocomplete="email" @class([$input, 'border-[#E00339]' => $errors->has('email'), 'border-[#D4D4D8]' => ! $errors->has('email')]) />
                                    <span class="mt-1 block text-xs text-[#71717A]">O comprovante desta compra vai para este e-mail. Seu login continua o mesmo.</span>
                                    @error('email') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                                </label>
                                <label class="block text-sm font-medium">
                                    CPF
                                    <input type="text" wire:model="taxId" inputmode="numeric" x-mask="999.999.999-99" @readonly($accountHasTaxId)
                                        @class([$input, 'bg-[#F4F4F8] text-[#52525B]' => $accountHasTaxId, 'border-[#E00339]' => $errors->has('taxId'), 'border-[#D4D4D8]' => ! $errors->has('taxId')]) />
                                    @if ($accountHasTaxId)
                                        <span class="mt-1 block text-xs text-[#71717A]">É o CPF da sua conta.</span>
                                    @endif
                                    @error('taxId') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                                </label>
                                <label class="block text-sm font-medium">
                                    WhatsApp
                                    <span class="mt-1 flex gap-2">
                                        <span class="flex h-[54px] items-center rounded-[4px] border border-[#D4D4D8] px-3 text-[#52525B]">+55</span>
                                        <input type="tel" wire:model="phone" inputmode="numeric" autocomplete="tel-national"
                                            x-mask:dynamic="$input.replace(/\D/g, '').length > 10 ? '(99) 99999-9999' : '(99) 9999-99999'"
                                            @class(['h-[54px] min-w-0 flex-1 rounded-[4px] border px-4 focus:border-[#E00339] focus:ring-0', 'border-[#E00339]' => $errors->has('phone'), 'border-[#D4D4D8]' => ! $errors->has('phone')]) />
                                    </span>
                                    @error('phone') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                                </label>

                                <div class="grid grid-cols-2 gap-3 pt-2">
                                    <a href="{{ $backUrl }}" class="flex h-[52px] items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
                                    <button type="submit" wire:loading.attr="disabled" class="h-[52px] rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">Continuar</button>
                                </div>
                            </form>
                        @elseif ($this->awaitingConfirmation && ! $pixGenerated)
                            <div wire:poll.3000ms="checkPaymentStatus" class="flex flex-col items-center gap-4 py-16 text-center">
                                <x-filament::loading-indicator class="h-10 w-10 text-[#E00339]" />
                                <h2 class="text-xl font-bold">Estamos confirmando seu pagamento</h2>
                                <p class="text-sm text-[#71717A]">Assim que o banco confirmar, esta página avança sozinha.</p>
                            </div>
                        @elseif (blank($publishableKey))
                            <div class="py-16 text-center">
                                <h2 class="text-xl font-bold">O pagamento não está disponível agora</h2>
                                <p class="mt-2 text-sm text-[#71717A]">Tente de novo em alguns minutos.</p>
                            </div>
                        @else
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[4px] bg-[#FDECEF] text-[#E00339]">
                                        <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                                    </span>
                                    <div>
                                        <h2 class="text-lg font-bold">Pagamento</h2>
                                        <p class="text-sm text-[#52525B]">Escolha a forma de pagamento e conclua a compra.</p>
                                    </div>
                                </div>
                                @unless ($pixGenerated)
                                    <button type="button" wire:click="editDetails" class="shrink-0 text-sm underline">Ajustar dados</button>
                                @endunless
                            </div>

                            @include('checkout.payment-form', [
                                'publishableKey' => $publishableKey,
                                'amountDueCents' => $amountDueCents,
                                'backUrl' => $backUrl,
                                'contactName' => $this->name,
                                'contactEmail' => $this->email,
                                'recurring' => true,
                                'pixAvailable' => $pixAvailable,
                            ])
                        @endif
                    </div>
                </div>

                <aside class="hidden h-fit border border-[#E4E4E7] p-4 xl:block">
                    <div class="mb-4 flex items-baseline justify-between">
                        <h3 class="text-base font-bold">Resumo da compra</h3>
                        <span class="text-xs text-[#71717A]">(1 item)</span>
                    </div>
                    @include('checkout.subscription-summary', $summary)
                </aside>
            </div>
        </section>
    </main>

    <footer class="flex flex-col gap-4 px-4 pb-6 sm:px-16 lg:flex-row lg:items-center">
        <a href="{{ $backUrl }}" class="hidden items-center gap-2 text-sm font-bold lg:flex">
            <x-filament::icon icon="heroicon-o-arrow-left" class="h-4 w-4" /> Voltar
        </a>
        <div class="h-0.5 flex-1 bg-[#E4E4E7] lg:mx-8">
            <div @class(['h-full bg-[#E00339]', 'w-[78%]' => $details, 'w-[85%]' => ! $details])></div>
        </div>
        <div class="hidden flex-wrap gap-2 text-sm sm:flex">
            <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $this->name }}</span>
            <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $this->email }}</span>
            @if (filled($buyerTaxIdEnding))
                <span class="border border-[#E4E4E7] bg-white px-3 py-2">CPF •••{{ $buyerTaxIdEnding }}</span>
            @endif
            @if (filled($this->phone))
                <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $this->phone }}</span>
            @endif
        </div>
    </footer>
    @endif
</div>

@assets
    <script src="https://js.stripe.com/v3/"></script>
@endassets
