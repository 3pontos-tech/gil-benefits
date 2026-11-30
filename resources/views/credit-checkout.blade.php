@php
    use Illuminate\Support\Number;

    $money = fn (int $cents): string => Number::currency($cents / 100, 'BRL', 'pt_BR');
    $pixGenerated = $this->pix !== null;
    $balance = $forCompany ? 'no saldo da empresa' : 'no seu saldo';
@endphp

<div
    x-data="{ method: 'card', summaryOpen: false }"
    class="flex min-h-screen flex-col overflow-x-hidden bg-[#F8F8FC] font-['Space_Grotesk',sans-serif] text-[#0B0B0F]"
>
    <header class="flex items-center justify-between px-4 py-5 sm:px-16 sm:py-6">
        <x-logo color="dark" class="!h-6 sm:!h-7" />
        <div class="flex items-center gap-4 text-xs font-bold uppercase tracking-[0.2em] text-[#3F3F46]">
            <span>Créditos</span>
            <span class="hidden h-px w-6 bg-[#A1A1AA] sm:block"></span>
            <span class="hidden sm:inline">{{ $companyName }}</span>
        </div>
        <a href="{{ $creditsUrl }}" class="flex items-center gap-2 text-sm font-bold">
            Sair
            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
        </a>
    </header>

    @if ($this->purchaseCompleted)
        <main class="grid flex-1 items-center gap-10 px-4 pb-10 sm:px-16 lg:grid-cols-[1fr_400px] lg:px-28">
            <section>
                <p class="flex items-center gap-3 text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#FDECEF]">
                        <x-filament::icon icon="heroicon-o-check" class="h-3.5 w-3.5" />
                    </span>
                    Compra confirmada
                </p>
                <h1 class="mt-6 text-4xl font-bold leading-tight sm:text-5xl">
                    {{ $quantity }} {{ $quantity === 1 ? 'crédito entrou' : 'créditos entraram' }}<br><span class="text-[#E00339]">{{ $balance }}.</span>
                </h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-[#52525B]">
                    {{ $forCompany ? 'Agora é só distribuir para os colaboradores na tela de créditos.' : 'Já dá para usar no agendamento das suas consultorias.' }} Cada crédito vale uma consultoria.
                </p>
                <a href="{{ $creditsUrl }}" class="mt-8 inline-flex h-[54px] items-center gap-3 rounded-[6px] bg-[#E00339] px-8 text-sm font-bold text-white">
                    Ver os créditos
                    <x-filament::icon icon="heroicon-o-arrow-right" class="h-4 w-4" />
                </a>
            </section>

            @if ($this->receipt)
                <aside class="bg-white p-6 shadow-[0_8px_30px_rgba(0,0,0,0.08)] sm:p-8">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-bold">Comprovante</h2>
                        <span class="bg-[#E6F4EA] px-2 py-1 text-[10px] font-bold uppercase tracking-[0.1em] text-[#1E7B34]">Pagamento aprovado</span>
                    </div>
                    <p class="mt-6 text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">Pago</p>
                    <p class="text-3xl font-bold">{{ $money($this->receipt['amountPaidCents']) }}</p>
                    <dl class="mt-4 divide-y divide-[#E4E4E7] border-t border-[#E4E4E7] text-sm">
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-[#52525B]">Créditos</dt>
                            <dd class="font-bold">{{ $quantity }} × {{ $money($unitPriceCents) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-[#52525B]">{{ $forCompany ? 'Empresa' : 'Usar em' }}</dt>
                            <dd class="text-right font-bold">{{ $companyName }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-[#52525B]">Forma de pagamento</dt>
                            <dd class="text-right font-bold">{{ $this->receipt['paymentMethod'] }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-[#52525B]">Data</dt>
                            <dd class="font-bold">{{ $this->receipt['paidAt'] }}</dd>
                        </div>
                    </dl>
                    <p class="mt-4 text-sm text-[#52525B]">Pagamento único, sem cobrança mensal.</p>
                    @if (filled($this->receipt['receiptUrl']))
                        <a href="{{ $this->receipt['receiptUrl'] }}" target="_blank" rel="noopener" class="mt-4 inline-block text-sm font-bold underline">Ver o comprovante</a>
                    @endif
                </aside>
            @endif
        </main>
    @else
        <main class="grid flex-1 gap-6 px-4 pb-10 sm:gap-10 sm:px-16 lg:grid-cols-[280px_1fr]">
            <section class="pt-2 lg:pt-16">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">{{ $forCompany ? 'Créditos da empresa' : 'Seus créditos' }}</p>
                @if ($pixGenerated)
                    <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">Copie o código <span class="text-[#E00339]">e cole no banco.</span></h1>
                    <p class="mt-4 text-base leading-relaxed text-[#52525B] sm:mt-6">Assim que o Pix cair, os créditos entram no saldo e esta tela avança sozinha.</p>
                @else
                    <h1 class="mt-4 text-3xl font-bold leading-tight sm:mt-6 sm:text-4xl">Pagamento <span class="text-[#E00339] lg:block">100% seguro.</span></h1>
                    <p class="mt-4 hidden text-base leading-relaxed text-[#52525B] sm:mt-6 sm:block">Pagamento único, sem cobrança mensal. Os créditos entram no saldo assim que o banco confirmar.</p>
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

                <div class="mt-3 border border-[#E4E4E7] xl:hidden">
                    <button type="button" @click="summaryOpen = ! summaryOpen" :aria-expanded="summaryOpen"
                        class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left">
                        <span>
                            <span class="block text-sm font-bold">Resumo da compra</span>
                            <span class="block text-xs text-[#52525B]">{{ $quantity }} {{ $quantity === 1 ? 'crédito' : 'créditos' }} de consultoria</span>
                        </span>
                        <span class="flex items-center gap-2 text-sm font-bold text-[#E00339]">
                            {{ $money($amountCents) }}
                            <x-filament::icon icon="heroicon-o-chevron-down" class="h-4 w-4" />
                        </span>
                    </button>
                    <div x-show="summaryOpen" x-cloak class="px-4 pb-4">
                        @include('checkout.credit-summary')
                    </div>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_340px]">
                    <div class="min-w-0 border border-[#E4E4E7] p-4 sm:p-6">
                        @if ($this->awaitingConfirmation && ! $pixGenerated)
                            <div wire:poll.3000ms="checkPaymentStatus" class="flex flex-col items-center gap-4 py-16 text-center">
                                <x-filament::loading-indicator class="h-10 w-10 text-[#E00339]" />
                                <h2 class="text-xl font-bold">Estamos confirmando seu pagamento</h2>
                                <p class="text-sm text-[#71717A]">Assim que o banco confirmar, os créditos entram no saldo.</p>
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

                            @include('checkout.payment-form', [
                                'publishableKey' => $publishableKey,
                                'amountDueCents' => $amountCents,
                                'backUrl' => $creditsUrl,
                                'contactName' => $buyerName,
                                'contactEmail' => $buyerEmail,
                                'recurring' => false,
                                'pixAvailable' => $pixAvailable,
                                'askTaxId' => $forCompany,
                                'taxIdLabel' => $forCompany ? 'CPF ou CNPJ de quem paga' : 'CPF',
                            ])
                        @endif
                    </div>

                    <aside class="hidden h-fit border border-[#E4E4E7] p-4 xl:block">
                        <h3 class="mb-4 text-base font-bold">Resumo da compra</h3>
                        @include('checkout.credit-summary')
                    </aside>
                </div>
            </section>
        </main>
    @endif
</div>

@assets
    <script src="https://js.stripe.com/v3/"></script>
@endassets
