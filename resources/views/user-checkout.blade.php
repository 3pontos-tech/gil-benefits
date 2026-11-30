@php use Illuminate\Support\Carbon; use Illuminate\Support\Number; use TresPontosTech\Discounts\DTOs\DiscountOffer; @endphp
@props([
    'planName',
    'priceInCents',
    'coupon' => null,
    'publishableKey' => null,
    'buyerName' => '',
    'buyerEmail' => '',
    'buyerTaxIdEnding' => '',
    'buyerPhone' => null,
    'nextChargeOn' => null,
    'plansUrl' => '#',
    'dashboardUrl' => '#',
    'anamneseCompleted' => false,
])

@php
    /** @var DiscountOffer|null $coupon */
    /** @var Carbon $nextChargeOn */
    $amountDueCents = $coupon?->discountedAmountCents ?? $priceInCents;
    $money = fn (int $cents): string => Number::currency($cents / 100, 'BRL', 'pt_BR');
    $pixGenerated = $this->pix !== null;
@endphp

<div
    x-data="{ method: 'card' }"
    class="flex min-h-screen flex-col bg-[#F8F8FC] font-['Space_Grotesk',sans-serif] text-[#0B0B0F]"
>
    @if ($this->purchaseCompleted)
        @include('user-checkout-welcome', [
            'planName' => $planName,
            'buyerName' => $buyerName,
            'buyerEmail' => $buyerEmail,
            'buyerTaxIdEnding' => $buyerTaxIdEnding,
            'buyerPhone' => $buyerPhone,
            'holderName' => $this->holderName,
            'receipt' => $this->receipt,
            'dashboardUrl' => $dashboardUrl,
            'anamneseCompleted' => $anamneseCompleted,
        ])
    @else
    <header class="flex items-center justify-between px-6 py-6 sm:px-16">
        <x-logo color="dark" class="!h-7" />
        <div class="hidden items-center gap-4 text-xs font-medium uppercase tracking-[0.2em] text-[#3F3F46] sm:flex">
            <span>Ato II</span>
            <span class="h-px w-6 bg-[#A1A1AA]"></span>
            <span>O compromisso</span>
        </div>
        <a href="{{ $plansUrl }}" class="flex items-center gap-2 text-sm font-medium">
            Sair
            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
        </a>
    </header>

    <main class="grid flex-1 gap-10 px-6 pb-10 sm:px-16 lg:grid-cols-[280px_1fr]">
        <section class="pt-4 lg:pt-16">
            @if ($pixGenerated)
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Pagamento</p>
                <h1 class="mt-6 text-4xl font-bold leading-tight">Esperando <span class="text-[#E00339]">o seu banco.</span></h1>
                <p class="mt-6 text-base leading-relaxed text-[#52525B]">Assim que o Pix cair, esta tela avança sozinha. Pode deixar ela aberta.</p>
            @else
                <div x-show="method === 'card'">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Último passo</p>
                    <h1 class="mt-6 text-4xl font-bold leading-tight">Pagamento <span class="block text-[#E00339]">100% seguro.</span></h1>
                    <p class="mt-6 text-base leading-relaxed text-[#52525B]">Os dados do cartão vão criptografados direto para o processador. A Flamma não vê nem guarda o número.</p>
                </div>
                <div x-show="method === 'pix'" x-cloak>
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">Pagamento</p>
                    <h1 class="mt-6 text-4xl font-bold leading-tight">Pix, <span class="text-[#E00339]">na hora.</span></h1>
                    <p class="mt-6 text-base leading-relaxed text-[#52525B]">Pague pelo app do seu banco. A confirmação chega em segundos, sem digitar cartão.</p>
                </div>
            @endif
        </section>

        <section class="border border-[#E4E4E7] bg-white p-3">
            <div class="flex items-center justify-between bg-black px-6 py-5">
                <x-logo color="white" class="!h-7" />
                <div class="flex items-center gap-2 border border-[#52525B] px-3 py-2 text-[10px] font-medium uppercase leading-tight text-white">
                    <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                    <span>Pagamento<br><span class="text-[#A1A1AA]">100% seguro</span></span>
                </div>
            </div>
            <div class="bg-[#E00339] px-6 py-3 text-center text-xs font-bold uppercase tracking-[0.15em] text-white">
                Garanta seu acesso agora e comece a implementar hoje mesmo
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_340px]">
                <div>
                    <div class="flex items-center gap-3 px-1">
                        <div class="flex flex-col items-center gap-2">
                            <span class="flex h-11 w-11 items-center justify-center bg-[#FDECEF] text-[#E00339]">
                                <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
                            </span>
                            <span class="text-xs font-medium">Informações pessoais</span>
                        </div>
                        <span class="mb-6 h-px flex-1 bg-[#E00339]/50"></span>
                        <div class="flex flex-col items-center gap-2">
                            <span class="flex h-11 w-11 items-center justify-center bg-black text-white">
                                <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                            </span>
                            <span class="text-xs font-medium">Pagamento</span>
                        </div>
                    </div>

                    <div class="mt-4 border border-[#E4E4E7] p-6">
                        @if ($this->awaitingConfirmation && ! $pixGenerated)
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
                            <div class="flex items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[4px] bg-[#FDECEF] text-[#E00339]">
                                    <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" />
                                </span>
                                <div>
                                    <h2 class="text-lg font-bold">Pagamento</h2>
                                    <p class="text-sm text-[#52525B]">Escolha a forma de pagamento e conclua a compra.</p>
                                </div>
                            </div>

                            <div
                                x-data="{
                                    stripe: null,
                                    fields: [],
                                    cardNumber: null,
                                    loaded: false,
                                    loadFailed: false,
                                    paying: false,
                                    cardError: null,
                                    fieldErrors: { cardNumber: null, cardExpiry: null, cardCvc: null },
                                    init() {
                                        const timeout = setTimeout(() => {
                                            if (! this.loaded) {
                                                this.loadFailed = true;
                                                $wire.reportStripeLoadFailure('timeout');
                                            }
                                        }, 15000);

                                        const mount = () => {
                                            if (typeof window.Stripe !== 'function') {
                                                return setTimeout(mount, 200);
                                            }

                                            try {
                                                this.stripe = window.Stripe(@js($publishableKey), { locale: 'pt-BR' });
                                            } catch (error) {
                                                this.loadFailed = true;
                                                $wire.reportStripeLoadFailure(String(error?.message ?? error));

                                                return;
                                            }

                                            const elements = this.stripe.elements({
                                                fonts: [{ cssSrc: 'https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500&display=swap' }],
                                            });
                                            const style = {
                                                base: {
                                                    fontFamily: '\'Space Grotesk\', sans-serif',
                                                    fontSize: '16px',
                                                    color: '#0B0B0F',
                                                    '::placeholder': { color: '#A1A1AA' },
                                                },
                                                invalid: { color: '#E00339', iconColor: '#E00339' },
                                            };

                                            this.cardNumber = elements.create('cardNumber', { style, showIcon: true, placeholder: '0000 0000 0000 0000' });
                                            const cardExpiry = elements.create('cardExpiry', { style, placeholder: 'MM/AA' });
                                            const cardCvc = elements.create('cardCvc', { style, placeholder: '3 ou 4 dígitos' });

                                            [[this.cardNumber, 'cardNumber'], [cardExpiry, 'cardExpiry'], [cardCvc, 'cardCvc']].forEach(([field, name]) => {
                                                field.mount(this.$refs[name]);
                                                field.on('change', (event) => this.fieldErrors[name] = event.error?.message ?? null);
                                                this.fields.push(field);
                                            });

                                            this.cardNumber.on('ready', () => {
                                                this.loaded = true;
                                                clearTimeout(timeout);
                                            });
                                        };

                                        mount();
                                    },
                                    destroy() {
                                        this.fields.forEach((field) => field.destroy());
                                    },
                                    async pay() {
                                        if (this.paying) {
                                            return;
                                        }

                                        this.paying = true;
                                        this.cardError = null;

                                        try {
                                            const clientSecret = await $wire.preparePayment();

                                            if (! clientSecret) {
                                                this.cardError = 'Confira o valor atualizado e tente de novo.';

                                                return;
                                            }

                                            const { error } = await this.stripe.confirmCardPayment(clientSecret, {
                                                payment_method: {
                                                    card: this.cardNumber,
                                                    billing_details: { name: $wire.holderName },
                                                },
                                            });

                                            if (error) {
                                                this.cardError = error.message;

                                                return;
                                            }

                                            await $wire.cardConfirmed();
                                        } finally {
                                            this.paying = false;
                                        }
                                    },
                                }"
                                class="mt-5 space-y-5"
                            >
                                @unless ($pixGenerated)
                                    <div class="grid grid-cols-2 gap-3">
                                        <button type="button" @click="method = 'card'"
                                            :class="method === 'card' ? 'border-[#F9A8B8] bg-[#FDECEF]' : 'border-[#D4D4D8] bg-white'"
                                            class="flex h-[46px] items-center justify-center gap-2 rounded-[4px] border text-sm font-medium">
                                            <x-filament::icon icon="heroicon-o-credit-card" class="h-4 w-4" /> Cartão
                                        </button>
                                        <button type="button" @click="method = 'pix'"
                                            :class="method === 'pix' ? 'border-[#F9A8B8] bg-[#FDECEF]' : 'border-[#D4D4D8] bg-white'"
                                            class="flex h-[46px] items-center justify-center gap-2 rounded-[4px] border text-sm font-medium">
                                            <x-filament::icon icon="heroicon-o-qr-code" class="h-4 w-4" /> Pix
                                        </button>
                                    </div>
                                @endunless

                                <div class="rounded-[4px] border border-[#E4E4E7] bg-[#F4F4F8] p-4">
                                    <p class="text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">Contato</p>
                                    <p class="mt-1 font-bold">{{ $buyerName }}</p>
                                    <p class="text-sm text-[#52525B]">{{ $buyerEmail }}</p>
                                </div>

                                <div x-show="loadFailed" x-cloak class="rounded-[4px] border border-[#E00339] bg-[#FDECEF] p-4 text-sm">
                                    <p class="font-medium">Não foi possível carregar o pagamento.</p>
                                    <button type="button" class="mt-2 underline" @click="window.location.reload()">Tentar de novo</button>
                                </div>

                                <form x-show="method === 'card'" @submit.prevent="pay" class="space-y-4">
                                    <label class="block text-sm font-medium">
                                        Nome do titular
                                        <input type="text" wire:model="holderName" autocomplete="cc-name"
                                            class="mt-2 h-[54px] w-full rounded-[4px] border border-[#D4D4D8] px-4 uppercase focus:border-[#E00339] focus:ring-0" />
                                    </label>

                                    <div wire:ignore class="space-y-4">
                                        <div>
                                            <span class="block text-sm font-medium">Número do cartão</span>
                                            <div x-ref="cardNumber" class="mt-2 flex h-[54px] items-center rounded-[4px] border border-[#D4D4D8] px-4 [&>*]:w-full"></div>
                                            <p x-show="fieldErrors.cardNumber" x-text="fieldErrors.cardNumber" class="mt-1 text-xs text-[#E00339]"></p>
                                        </div>
                                        <div class="grid grid-cols-2 gap-3">
                                            <div>
                                                <span class="block text-sm font-medium">Validade</span>
                                                <div x-ref="cardExpiry" class="mt-2 flex h-[54px] items-center rounded-[4px] border border-[#D4D4D8] px-4 [&>*]:w-full"></div>
                                                <p x-show="fieldErrors.cardExpiry" x-text="fieldErrors.cardExpiry" class="mt-1 text-xs text-[#E00339]"></p>
                                            </div>
                                            <div>
                                                <span class="flex items-center gap-2 text-sm font-medium">
                                                    CVV
                                                    <x-filament::icon icon="heroicon-o-question-mark-circle" class="h-4 w-4" title="Os 3 ou 4 dígitos no verso do cartão" />
                                                </span>
                                                <div x-ref="cardCvc" class="mt-2 flex h-[54px] items-center rounded-[4px] border border-[#D4D4D8] px-4 [&>*]:w-full"></div>
                                                <p x-show="fieldErrors.cardCvc" x-text="fieldErrors.cardCvc" class="mt-1 text-xs text-[#E00339]"></p>
                                            </div>
                                        </div>
                                    </div>

                                    <p x-show="cardError" x-text="cardError" class="text-sm text-[#E00339]"></p>

                                    <div class="grid grid-cols-2 gap-3">
                                        <a href="{{ $plansUrl }}" class="flex h-[52px] items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
                                        <button type="submit" :disabled="paying || ! loaded"
                                            class="h-[52px] rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">
                                            <span x-show="! paying">Finalizar Compra</span>
                                            <span x-show="paying" x-cloak>Processando…</span>
                                        </button>
                                    </div>
                                </form>

                                <div x-show="method === 'pix'" x-cloak class="space-y-4">
                                    @if (! $pixGenerated)
                                        @if (blank($this->taxId) || $errors->has('taxId'))
                                            <label class="block text-sm font-medium">
                                                CPF
                                                <input type="text" wire:model="taxId" inputmode="numeric" placeholder="000.000.000-00"
                                                    class="mt-2 h-[54px] w-full rounded-[4px] border border-[#D4D4D8] px-4 focus:border-[#E00339] focus:ring-0" />
                                                @error('taxId') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                                            </label>
                                        @endif
                                        <div class="flex items-center justify-between rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] px-4 py-4">
                                            <span class="text-sm">Valor do Pix</span>
                                            <span class="text-xl font-bold text-[#E00339]">{{ $money($amountDueCents) }}</span>
                                        </div>
                                        <ol class="space-y-2 text-sm">
                                            <li><span class="mr-2 font-bold text-[#E00339]">1.</span>Clique em "Gerar Pix".</li>
                                            <li><span class="mr-2 font-bold text-[#E00339]">2.</span>Abra o app do seu banco e escaneie o QR Code ou use o Pix Copia e Cola.</li>
                                            <li><span class="mr-2 font-bold text-[#E00339]">3.</span>Autorize também as próximas mensalidades pelo Pix Automático.</li>
                                        </ol>
                                        <p class="text-xs text-[#71717A]">O código vale por 30 minutos.</p>
                                        <div class="grid grid-cols-2 gap-3">
                                            <a href="{{ $plansUrl }}" class="flex h-[52px] items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
                                            <button type="button" wire:click="generatePix" wire:loading.attr="disabled"
                                                class="h-[52px] rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">
                                                Gerar Pix
                                            </button>
                                        </div>
                                    @else
                                        <div
                                            wire:poll.3000ms="checkPaymentStatus"
                                            x-init="method = 'pix'"
                                            x-data="{ secondsLeft: @js($this->pix['secondsLeft']), copied: false }"
                                            x-effect="if (secondsLeft > 0) setTimeout(() => secondsLeft--, 1000)"
                                            class="grid gap-6 rounded-[4px] border border-[#E4E4E7] p-5 sm:grid-cols-[170px_1fr]"
                                        >
                                            <div class="text-center">
                                                <img src="{{ $this->pix['qrCodeUrl'] }}" alt="QR Code do Pix" class="h-[170px] w-[170px] border border-[#E4E4E7] p-2" />
                                                <p class="mt-2 text-xs text-[#52525B]">Valor do Pix <strong>{{ $money($amountDueCents) }}</strong></p>
                                            </div>
                                            <div class="space-y-3">
                                                <span class="block text-sm font-medium">Pix Copia e Cola</span>
                                                <div class="flex gap-2">
                                                    <input type="text" readonly value="{{ $this->pix['code'] }}"
                                                        class="h-[46px] min-w-0 flex-1 rounded-[4px] border border-[#D4D4D8] px-3 text-sm" />
                                                    <button type="button"
                                                        @click="navigator.clipboard.writeText(@js($this->pix['code'])); copied = true"
                                                        class="h-[46px] rounded-[4px] border border-[#D4D4D8] px-4 text-sm font-bold"
                                                        x-text="copied ? 'Copiado' : 'Copiar'"></button>
                                                </div>
                                                <p class="flex items-center gap-2 text-sm text-[#E00339]">
                                                    <span class="h-3 w-3 rounded-full border border-[#E00339]"></span>
                                                    Aguardando pagamento…
                                                </p>
                                                <p class="text-sm" x-show="secondsLeft > 0">
                                                    Expira em <strong x-text="String(Math.floor(secondsLeft / 60)).padStart(2, '0') + ':' + String(secondsLeft % 60).padStart(2, '0')"></strong>
                                                </p>
                                                <p class="text-sm text-[#E00339]" x-show="secondsLeft === 0" x-cloak>Este Pix expirou.</p>
                                            </div>
                                        </div>
                                        <a href="{{ $plansUrl }}" class="flex h-[52px] w-1/2 items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <aside class="h-fit border border-[#E4E4E7] p-4">
                    <div class="flex items-baseline justify-between">
                        <h3 class="text-base font-bold">Resumo da compra</h3>
                        <span class="text-xs text-[#71717A]">(1 item)</span>
                    </div>

                    <div class="mt-4 rounded-[4px] border border-[#E00339] border-l-4 p-4">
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

                        <div class="mt-4 space-y-4 bg-[#FDECEF] p-4 text-sm">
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
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex gap-3">
                                    <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full border border-[#E00339]"></span>
                                    <div>
                                        <p class="font-bold">A partir de {{ $nextChargeOn->format('d/m') }}</p>
                                        <p class="text-xs text-[#52525B]" x-text="method === 'pix' ? 'Todo mês, cobrança via Pix' : 'Todo mês, no mesmo cartão'">Todo mês, no mesmo cartão</p>
                                    </div>
                                </div>
                                <p class="whitespace-nowrap font-bold">{{ $money($priceInCents) }}<span class="text-xs font-normal">/mês</span></p>
                            </div>
                        </div>
                    </div>

                    <dl class="mt-4 divide-y divide-[#E4E4E7] text-sm">
                        <div class="flex justify-between py-3">
                            <dt class="text-[#52525B]">Produtos</dt>
                            <dd class="font-bold">{{ $money($priceInCents) }}</dd>
                        </div>
                        @if ($coupon)
                            <div class="flex justify-between py-3">
                                <dt class="text-[#52525B]">Desconto <span class="block text-xs">{{ $coupon->summary() }}</span></dt>
                                <dd class="font-bold text-[#E00339]">-{{ $money($priceInCents - $coupon->discountedAmountCents) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between py-3">
                            <dt class="text-[#52525B]">Subtotal</dt>
                            <dd class="font-bold">{{ $money($amountDueCents) }}{{ $coupon ? ' · 1º mês' : '/mês' }}</dd>
                        </div>
                    </dl>

                    <div class="mt-2 flex items-center justify-between rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] px-4 py-4">
                        <span class="text-xs font-bold uppercase tracking-[0.1em]">Total</span>
                        <span class="text-lg font-bold text-[#E00339]">{{ $money($amountDueCents) }}{{ $coupon ? ' · 1º mês' : '/mês' }}</span>
                    </div>
                </aside>
            </div>
        </section>
    </main>

    <footer class="flex flex-col gap-4 px-6 pb-6 sm:px-16 lg:flex-row lg:items-center">
        <a href="{{ $plansUrl }}" class="flex items-center gap-2 text-sm font-bold">
            <x-filament::icon icon="heroicon-o-arrow-left" class="h-4 w-4" /> Voltar
        </a>
        <div class="h-0.5 flex-1 bg-[#E4E4E7] lg:mx-8">
            <div class="h-full w-[85%] bg-[#E00339]"></div>
        </div>
        <div class="flex flex-wrap gap-2 text-sm">
            <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerName }}</span>
            <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerEmail }}</span>
            @if (filled($buyerTaxIdEnding))
                <span class="border border-[#E4E4E7] bg-white px-3 py-2">CPF •••{{ $buyerTaxIdEnding }}</span>
            @endif
            @if (filled($buyerPhone))
                <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerPhone }}</span>
            @endif
        </div>
    </footer>
    @endif
</div>

@assets
    <script src="https://js.stripe.com/v3/"></script>
@endassets
