@php use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp

@php
    $money = fn (int $cents): string => Number::currency($cents / 100, 'BRL', 'pt_BR');
    $firstName = Str::of($buyerName)->trim()->before(' ')->toString();
    $steps = [
        'Confira seu e-mail: o acesso e o comprovante já chegaram.',
        'Seu planejador te chama no WhatsApp para marcar a primeira conversa.',
        'Enquanto isso, comece pela trilha “Primeiros passos”.',
    ];
@endphp

<header class="flex items-center justify-between px-6 py-6 sm:px-16">
    <x-logo color="dark" class="!h-7" />
    <div class="hidden items-center gap-4 text-xs font-medium uppercase tracking-[0.2em] text-[#3F3F46] sm:flex">
        <span>Ato III</span>
        <span class="h-px w-6 bg-[#A1A1AA]"></span>
        <span>O começo</span>
    </div>
    <span class="w-12"></span>
</header>

<main class="grid flex-1 items-center gap-12 px-6 pb-10 sm:px-16 lg:grid-cols-[1fr_400px] lg:px-28">
    <section>
        <p class="flex items-center gap-3 text-xs font-bold uppercase tracking-[0.2em] text-[#E00339]">
            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#FDECEF]">
                <x-filament::icon icon="heroicon-o-check" class="h-3.5 w-3.5" />
            </span>
            Compra finalizada
        </p>
        <h1 class="mt-6 text-5xl font-bold leading-tight">
            Boas-vindas à<br>Flamma, <span class="text-[#E00339]">{{ $firstName }}.</span>
        </h1>
        <p class="mt-6 max-w-xl text-lg leading-relaxed text-[#52525B]">
            Sua assinatura do {{ $planName }} está ativa. A partir de agora, você tem um planejador do seu lado.
        </p>

        <ol class="mt-8 max-w-xl divide-y divide-[#E4E4E7] border-y border-[#E4E4E7]">
            @foreach ($steps as $index => $step)
                <li class="flex gap-6 py-4">
                    <span class="text-sm font-bold text-[#E00339]">{{ sprintf('%02d', $index + 1) }}</span>
                    <span class="text-base">{{ $step }}</span>
                </li>
            @endforeach
        </ol>

        <a href="{{ $dashboardUrl }}"
            class="mt-8 inline-flex h-[54px] items-center gap-3 rounded-[6px] bg-[#E00339] px-8 text-sm font-bold text-white">
            {{ $anamneseCompleted ? 'Entrar na plataforma' : 'Começar pela anamnese' }}
            <x-filament::icon icon="heroicon-o-arrow-right" class="h-4 w-4" />
        </a>
    </section>

    @if ($receipt)
        <aside class="bg-white p-8 shadow-[0_8px_30px_rgba(0,0,0,0.08)]">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold">Comprovante</h2>
                <span class="bg-[#E6F4EA] px-2 py-1 text-[10px] font-bold uppercase tracking-[0.1em] text-[#1E7B34]">Pagamento aprovado</span>
            </div>
            <p class="mt-6 text-[10px] font-bold uppercase tracking-[0.15em] text-[#52525B]">Pago hoje</p>
            <p class="text-3xl font-bold">{{ $money($receipt['amountPaidCents']) }}</p>

            <dl class="mt-4 divide-y divide-[#E4E4E7] border-t border-[#E4E4E7] text-sm">
                @if (filled($receipt['number']))
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-[#52525B]">Pedido</dt>
                        <dd class="font-bold">#{{ $receipt['number'] }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-3">
                    <dt class="text-[#52525B]">Plano</dt>
                    <dd class="font-bold">{{ $planName }} · mensal</dd>
                </div>
                <div class="flex justify-between gap-4 py-3">
                    <dt class="text-[#52525B]">Forma de pagamento</dt>
                    <dd class="text-right font-bold">{{ $receipt['paymentMethod'] }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-3">
                    <dt class="text-[#52525B]">Data</dt>
                    <dd class="font-bold">{{ $receipt['paidAt'] }}</dd>
                </div>
                @if (filled($receipt['nextChargeAt']) && $receipt['nextChargeCents'] !== null)
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-[#52525B]">Próxima cobrança</dt>
                        <dd class="text-right font-bold">{{ $receipt['nextChargeAt'] }} · {{ $money($receipt['nextChargeCents']) }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-3">
                    <dt class="text-[#52525B]">Titular</dt>
                    <dd class="font-bold">{{ $holderName }}</dd>
                </div>
            </dl>

            @if ($receipt['paidWithPix'])
                <p class="mt-4 text-sm text-[#52525B]">Você autorizou a cobrança mensal pelo Pix Automático.</p>
            @endif
            <p class="mt-4 text-sm text-[#52525B]">Enviamos o comprovante para <span class="font-bold text-[#18181B]">{{ $buyerEmail }}</span>.</p>
        </aside>
    @endif
</main>

<footer class="flex flex-wrap gap-2 px-6 pb-6 text-sm sm:px-16">
    <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerName }}</span>
    <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerEmail }}</span>
    @if (filled($buyerTaxIdEnding))
        <span class="border border-[#E4E4E7] bg-white px-3 py-2">CPF •••{{ $buyerTaxIdEnding }}</span>
    @endif
    @if (filled($buyerPhone))
        <span class="border border-[#E4E4E7] bg-white px-3 py-2">{{ $buyerPhone }}</span>
    @endif
</footer>
