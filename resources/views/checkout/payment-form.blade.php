{{--
    Card fields of Stripe.js and our Pix screen, shared by every checkout drawn by us. The
    Livewire component brings InteractsWithEmbeddedPayment; included with publishableKey,
    amountDueCents, backUrl, contactName and contactEmail. Messages are ours, in Portuguese,
    from Stripe's decline and field codes; the technical text never reaches the buyer.
    `recurring` says whether the Pix also authorizes the next monthly charges; `pixAvailable`
    hides the Pix tab above the gateway's ceiling and, on subscriptions, while Pix Automático
    is turned off.
--}}

@php
    $recurring ??= true;
    $pixAvailable ??= true;
    $askTaxId ??= false;
    $taxIdLabel ??= 'CPF';
    $money = fn (int $cents): string => \Illuminate\Support\Number::currency($cents / 100, 'BRL', 'pt_BR');
    $pixGenerated = $this->pix !== null;
@endphp

<div
    x-data="{
        stripe: null,
        fields: [],
        cardNumber: null,
        loaded: false,
        loadFailed: false,
        paying: false,
        cardError: null,
        complete: { cardNumber: false, cardExpiry: false, cardCvc: false },
        fieldErrors: { cardNumber: null, cardExpiry: null, cardCvc: null },
        messages: {
            incomplete_number: 'O número do cartão está incompleto.',
            invalid_number: 'O número do cartão não é válido.',
            incorrect_number: 'O número do cartão não é válido.',
            incomplete_expiry: 'A validade está incompleta.',
            invalid_expiry_month: 'O mês da validade não é válido.',
            invalid_expiry_year: 'O ano da validade não é válido.',
            invalid_expiry_month_past: 'Este cartão está vencido.',
            invalid_expiry_year_past: 'Este cartão está vencido.',
            expired_card: 'Este cartão está vencido. Use outro cartão.',
            incomplete_cvc: 'O código de segurança está incompleto.',
            invalid_cvc: 'O código de segurança não é válido.',
            incorrect_cvc: 'O código de segurança está incorreto.',
            insufficient_funds: 'O cartão foi recusado por falta de saldo ou limite. Tente outro cartão.',
            card_velocity_exceeded: 'O cartão foi recusado por falta de saldo ou limite. Tente outro cartão.',
            card_not_supported: 'Este cartão não aceita este tipo de compra. Tente outro cartão.',
            processing_error: 'Houve um erro ao processar o cartão. Tente de novo em instantes.',
            payment_intent_authentication_failure: 'A confirmação do banco não foi concluída. Nada foi cobrado; você pode tentar de novo.',
            authentication_required: 'O banco pediu uma confirmação que não foi concluída. Nada foi cobrado; tente de novo.',
            api_connection_error: 'A conexão caiu. Confira sua internet e tente de novo: nada será cobrado duas vezes.',
            rate_limit_error: 'Muitas tentativas seguidas. Espere um instante e tente de novo.',
        },
        declined: 'O banco recusou o cartão. Tente outro cartão ou fale com o seu banco.',
        fallback: 'Não foi possível concluir o pagamento. Tente de novo ou use outro cartão.',
        messageFor(error) {
            const key = error?.decline_code ?? error?.code ?? error?.type;

            if (this.messages[key]) {
                return this.messages[key];
            }

            return error?.type === 'card_error' ? this.declined : this.fallback;
        },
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
                    field.on('change', (event) => {
                        this.complete[name] = event.complete;
                        this.fieldErrors[name] = event.error ? this.messageFor(event.error) : null;
                    });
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
        fieldsAreComplete() {
            const empty = { cardNumber: 'incomplete_number', cardExpiry: 'incomplete_expiry', cardCvc: 'incomplete_cvc' };

            Object.keys(empty).forEach((name) => {
                if (! this.complete[name] && ! this.fieldErrors[name]) {
                    this.fieldErrors[name] = this.messages[empty[name]];
                }
            });

            return Object.values(this.complete).every(Boolean);
        },
        async pay() {
            if (this.paying || ! this.fieldsAreComplete()) {
                return;
            }

            this.paying = true;
            this.cardError = null;

            try {
                const clientSecret = await $wire.preparePayment();

                if (! clientSecret) {
                    return;
                }

                const { error } = await this.stripe.confirmCardPayment(clientSecret, {
                    payment_method: {
                        card: this.cardNumber,
                        billing_details: { name: $wire.holderName, email: @js($contactEmail) },
                    },
                });

                if (error) {
                    this.cardError = this.messageFor(error);

                    return;
                }

                await $wire.cardConfirmed();
            } catch (error) {
                this.cardError = this.messages.api_connection_error;
            } finally {
                this.paying = false;
            }
        },
    }"
    class="mt-5 space-y-5"
>
    @if (! $pixGenerated && $pixAvailable)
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
    @endif

    <div class="rounded-[4px] border border-[#E4E4E7] bg-[#F4F4F8] p-4">
        <p class="text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">Contato</p>
        <p class="mt-1 font-bold">{{ $contactName }}</p>
        <p class="break-all text-sm text-[#52525B]">{{ $contactEmail }}</p>
    </div>

    @error('payment') <p role="alert" class="rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] p-3 text-sm text-[#B0022C]">{{ $message }}</p> @enderror

    <div x-show="loadFailed" x-cloak class="rounded-[4px] border border-[#E00339] bg-[#FDECEF] p-4 text-sm">
        <p class="font-medium">Não foi possível carregar o pagamento.</p>
        <button type="button" class="mt-2 underline" @click="window.location.reload()">Tentar de novo</button>
    </div>

    <form x-show="method === 'card'" @submit.prevent="pay" class="space-y-4" novalidate>
        <label class="block text-sm font-medium">
            Nome do titular
            <input type="text" wire:model="holderName" autocomplete="cc-name"
                class="mt-2 h-[54px] w-full rounded-[4px] border border-[#D4D4D8] px-4 uppercase focus:border-[#E00339] focus:ring-0" />
        </label>

        <div wire:ignore class="space-y-4">
            <div>
                <span class="block text-sm font-medium">Número do cartão</span>
                <div x-ref="cardNumber" :class="fieldErrors.cardNumber ? 'border-[#E00339]' : 'border-[#D4D4D8]'" class="mt-2 flex h-[54px] items-center rounded-[4px] border px-4 [&>*]:w-full"></div>
                <p x-show="fieldErrors.cardNumber" x-text="fieldErrors.cardNumber" class="mt-1 text-xs text-[#E00339]"></p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <span class="block text-sm font-medium">Validade</span>
                    <div x-ref="cardExpiry" :class="fieldErrors.cardExpiry ? 'border-[#E00339]' : 'border-[#D4D4D8]'" class="mt-2 flex h-[54px] items-center rounded-[4px] border px-4 [&>*]:w-full"></div>
                    <p x-show="fieldErrors.cardExpiry" x-text="fieldErrors.cardExpiry" class="mt-1 text-xs text-[#E00339]"></p>
                </div>
                <div>
                    <span class="flex items-center gap-2 text-sm font-medium">
                        CVV
                        <x-filament::icon icon="heroicon-o-question-mark-circle" class="h-4 w-4" title="Os 3 ou 4 dígitos no verso do cartão" />
                    </span>
                    <div x-ref="cardCvc" :class="fieldErrors.cardCvc ? 'border-[#E00339]' : 'border-[#D4D4D8]'" class="mt-2 flex h-[54px] items-center rounded-[4px] border px-4 [&>*]:w-full"></div>
                    <p x-show="fieldErrors.cardCvc" x-text="fieldErrors.cardCvc" class="mt-1 text-xs text-[#E00339]"></p>
                </div>
            </div>
        </div>

        <p x-show="cardError" x-text="cardError" role="alert" class="rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] p-3 text-sm text-[#B0022C]"></p>

        <div class="grid grid-cols-2 gap-3">
            <a href="{{ $backUrl }}" class="flex h-[52px] items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
            <button type="submit" :disabled="paying || ! loaded"
                class="h-[52px] rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">
                <span x-show="! paying">Finalizar Compra</span>
                <span x-show="paying" x-cloak>Processando…</span>
            </button>
        </div>
    </form>

    <div x-show="method === 'pix'" x-cloak class="space-y-4">
        @if (! $pixGenerated)
            @if ($askTaxId || blank($this->taxId) || $errors->has('taxId'))
                <label class="block text-sm font-medium">
                    {{ $taxIdLabel }}
                    <input type="text" wire:model="taxId" inputmode="numeric" autocomplete="off"
                        class="mt-2 h-[54px] w-full rounded-[4px] border border-[#D4D4D8] px-4 focus:border-[#E00339] focus:ring-0" />
                    @error('taxId') <span class="mt-1 block text-xs text-[#E00339]">{{ $message }}</span> @enderror
                </label>
            @endif
            <div class="flex items-center justify-between rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] px-4 py-4">
                <span class="text-sm">Valor do Pix</span>
                <span class="text-xl font-bold text-[#E00339]">{{ $money($amountDueCents) }}</span>
            </div>
            <ol class="space-y-2 text-sm">
                <li><span class="mr-2 font-bold text-[#E00339]">1.</span>Toque em "Gerar Pix".</li>
                <li><span class="mr-2 font-bold text-[#E00339]">2.</span>Abra o app do seu banco e use o Pix Copia e Cola ou escaneie o QR Code.</li>
                @if ($recurring)
                    <li><span class="mr-2 font-bold text-[#E00339]">3.</span>Autorize também as próximas mensalidades pelo Pix Automático.</li>
                @endif
            </ol>
            <p class="text-xs text-[#71717A]">O código vale por 30 minutos.</p>
            @error('pix') <p role="alert" class="rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] p-3 text-sm text-[#B0022C]">{{ $message }}</p> @enderror
            <div class="grid grid-cols-2 gap-3">
                <a href="{{ $backUrl }}" class="flex h-[52px] items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
                <button type="button" wire:click="generatePix" wire:loading.attr="disabled"
                    class="h-[52px] rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">
                    Gerar Pix
                </button>
            </div>
        @else
            <div
                wire:poll.3000ms="checkPaymentStatus"
                wire:key="pix-{{ $this->pix['expiresAt'] }}"
                x-init="method = 'pix'"
                x-data="{ secondsLeft: @js($this->pix['secondsLeft']), copied: false, showQr: false }"
                x-effect="if (secondsLeft > 0) setTimeout(() => secondsLeft--, 1000)"
                class="grid gap-6 rounded-[4px] border border-[#E4E4E7] p-5 sm:grid-cols-[170px_1fr]"
            >
                <div class="space-y-3 sm:order-2">
                    <span class="block text-sm font-medium">Pix Copia e Cola</span>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input type="text" readonly value="{{ $this->pix['code'] }}" aria-label="Código Pix Copia e Cola"
                            class="h-[54px] min-w-0 flex-1 rounded-[4px] border border-[#D4D4D8] px-3 text-sm sm:h-[46px]" />
                        <button type="button"
                            @click="navigator.clipboard.writeText(@js($this->pix['code'])); copied = true"
                            class="h-[54px] rounded-[4px] bg-[#E00339] px-4 text-sm font-bold text-white sm:h-[46px] sm:border sm:border-[#D4D4D8] sm:bg-white sm:text-[#0B0B0F]"
                            x-text="copied ? 'Copiado' : 'Copiar'"></button>
                    </div>
                    @if ($this->pixFailed)
                        <div role="alert" class="rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] p-3 text-sm text-[#B0022C]">
                            <p x-show="secondsLeft === 0">Este Pix venceu e não foi pago. O pedido continua aberto: gere outro código para pagar.</p>
                            <p x-show="secondsLeft > 0">
                                O banco não concluiu o pagamento.
                                @if ($recurring) Se você recusou a autorização do Pix Automático, gere outro código e autorize de novo. @else Gere outro código para tentar de novo. @endif
                            </p>
                        </div>
                    @else
                        <p class="flex items-center gap-2 text-sm text-[#E00339]" x-show="secondsLeft > 0">
                            <span class="h-3 w-3 rounded-full border border-[#E00339]"></span>
                            Aguardando pagamento…
                        </p>
                        <p class="text-sm" x-show="secondsLeft > 0">
                            Expira em <strong x-text="String(Math.floor(secondsLeft / 60)).padStart(2, '0') + ':' + String(secondsLeft % 60).padStart(2, '0')"></strong>
                        </p>
                        <p role="alert" class="rounded-[4px] border border-[#F9A8B8] bg-[#FDECEF] p-3 text-sm text-[#B0022C]" x-show="secondsLeft === 0" x-cloak>
                            Este Pix venceu. Estamos conferindo com o banco: se você já pagou, a confirmação aparece aqui em instantes.
                        </p>
                    @endif
                    @if ($this->pixFailed)
                        <button type="button" wire:click="regeneratePix" wire:loading.attr="disabled"
                            class="h-[52px] w-full rounded-[6px] bg-[#E00339] text-sm font-bold text-white disabled:opacity-60">
                            Gerar outro código
                        </button>
                    @endif
                    <button type="button" class="text-sm underline sm:hidden" @click="showQr = ! showQr"
                        x-text="showQr ? 'Esconder QR Code' : 'Mostrar QR Code (pagar por outro aparelho)'"></button>
                </div>
                <div class="text-center sm:order-1" :class="showQr ? '' : 'hidden sm:block'">
                    <img src="{{ $this->pix['qrCodeUrl'] }}" alt="QR Code do Pix" class="mx-auto h-[170px] w-[170px] border border-[#E4E4E7] p-2" />
                    <p class="mt-2 text-xs text-[#52525B]">Valor do Pix <strong>{{ $money($amountDueCents) }}</strong></p>
                </div>
            </div>
            <a href="{{ $backUrl }}" class="flex h-[52px] w-1/2 items-center justify-center rounded-[6px] border border-[#D4D4D8] bg-white text-sm font-bold">Voltar</a>
        @endif
    </div>
</div>

@assets
    <script src="https://js.stripe.com/v3/"></script>
@endassets
