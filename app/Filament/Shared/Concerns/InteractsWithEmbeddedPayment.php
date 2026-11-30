<?php

declare(strict_types=1);

namespace App\Filament\Shared\Concerns;

use App\Models\Users\User;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Throwable;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\Enums\EmbeddedPaymentStateEnum;
use TresPontosTech\Company\Models\Company;

/**
 * The payment part shared by every checkout drawn by us (the subscription of a person, the
 * credits of a company): card fields of the gateway's script, our Pix screen and the wait for
 * the webhook. The page never confirms a purchase by itself.
 *
 * The reference of the open payment is kept in the session, so a page reloaded after a
 * dropped connection shows the real state of the payment and paying again reuses it instead
 * of charging twice.
 */
trait InteractsWithEmbeddedPayment
{
    #[Locked]
    public ?string $paymentReference = null;

    public string $holderName = '';

    public string $taxId = '';

    /** @var array{code: string, qrCodeUrl: string, secondsLeft: int, expiresAt: int}|null */
    #[Locked]
    public ?array $pix = null;

    /** The gateway says the Pix on screen expired or was refused by the bank. */
    #[Locked]
    public bool $pixFailed = false;

    #[Locked]
    public int $statusChecks = 0;

    #[Locked]
    public bool $awaitingConfirmation = false;

    #[Locked]
    public bool $purchaseCompleted = false;

    /** @var array{number: ?string, amountPaidCents: int, paidAt: string, paymentMethod: string, paidWithPix: bool, receiptUrl: ?string, nextChargeAt: ?string, nextChargeCents: ?int}|null */
    #[Locked]
    public ?array $receipt = null;

    abstract protected function startPayment(): EmbeddedPayment;

    abstract protected function embeddedCheckout(): SupportsEmbeddedCheckout;

    abstract protected function paymentBillable(): Company|User;

    /** Whether the webhook already delivered what was bought. */
    abstract protected function purchaseDelivered(): bool;

    /** Separates the open payments of different purchases (plan and coupon, quantity). */
    abstract protected function paymentSessionKey(): string;

    abstract protected function pixPayerEmail(): string;

    /**
     * Called by the card form right before Stripe.js confirms the card.
     */
    public function preparePayment(): string
    {
        $payment = $this->startPayment();

        $this->paymentReference = $payment->reference;
        session()->put($this->paymentSessionKey(), $payment->reference);

        return $payment->clientSecret;
    }

    public function cardConfirmed(): void
    {
        $this->awaitingConfirmation = true;
    }

    /**
     * A gateway that answers without a code (or does not answer) leaves the buyer on the Pix
     * tab with a message; the payment stays open and trying again reuses it.
     */
    public function generatePix(): void
    {
        $this->validate([
            'holderName' => ['required', 'string', 'max:255'],
            'taxId' => ['required', $this->taxIdRule()],
        ], attributes: ['holderName' => 'nome', 'taxId' => 'CPF']);

        $this->preparePayment();

        try {
            $charge = $this->embeddedCheckout()->generatePix($this->paymentBillable(), (string) $this->paymentReference, new PixPayer(
                name: $this->holderName,
                email: $this->pixPayerEmail(),
                taxId: (string) preg_replace('/\D/', '', $this->taxId),
                ipAddress: (string) request()->ip(),
                userAgent: (string) request()->userAgent(),
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->addError('pix', 'Não foi possível gerar o Pix agora. Tente de novo em instantes ou pague com cartão.');

            return;
        }

        $this->pix = [
            'code' => $charge->copyPasteCode,
            'qrCodeUrl' => $charge->qrCodeSvgUrl,
            'secondsLeft' => max(0, (int) now()->diffInSeconds($charge->expiresAt)),
            'expiresAt' => $charge->expiresAt->getTimestamp(),
        ];
        $this->pixFailed = false;
        $this->awaitingConfirmation = true;
    }

    /**
     * A new code for the same payment: confirming it again opens another attempt, so the order
     * stays the same and nothing is charged twice.
     */
    public function regeneratePix(): void
    {
        $this->pix = null;
        $this->generatePix();
    }

    public function reportStripeLoadFailure(string $reason): void
    {
        Log::warning('Checkout: os campos de cartão da Stripe não carregaram.', [
            'reason' => mb_substr($reason, 0, 200),
            'user_id' => auth()->id(),
        ]);
    }

    public function checkPaymentStatus(): void
    {
        if (! $this->purchaseDelivered()) {
            $this->checkPixAtGateway();

            return;
        }

        session()->forget($this->paymentSessionKey());

        if ($this->paymentReference === null) {
            $this->deliveredElsewhere();

            return;
        }

        $this->purchaseCompleted = true;
        $this->receipt = $this->readReceipt($this->paymentReference);
    }

    /**
     * The page polls every few seconds; the gateway is asked only every fourth time, and always
     * once the code expired on screen. Only the webhook confirms a payment: a Pix paid right at
     * the deadline still goes through and the screen moves on.
     */
    private function checkPixAtGateway(): void
    {
        if ($this->pix === null || $this->pixFailed || $this->paymentReference === null) {
            return;
        }

        ++$this->statusChecks;

        if ($this->statusChecks % 4 !== 0 && now()->getTimestamp() < $this->pix['expiresAt']) {
            return;
        }

        try {
            $state = $this->embeddedCheckout()->paymentState($this->paymentBillable(), $this->paymentReference);
        } catch (Throwable $throwable) {
            report($throwable);

            return;
        }

        $this->pixFailed = $state === EmbeddedPaymentStateEnum::Failed;
    }

    /**
     * What was bought was delivered by a payment this page did not open (another tab, an
     * earlier visit): there is no receipt to show here.
     */
    protected function deliveredElsewhere(): void {}

    protected function taxIdRule(): string
    {
        return 'cpf';
    }

    /**
     * Brings back the payment this purchase opened before a reload. A payment the bank is
     * still processing goes straight to the wait; a closed one is forgotten.
     */
    protected function restoreOpenPayment(): void
    {
        $reference = session()->get($this->paymentSessionKey());

        if (! is_string($reference)) {
            return;
        }

        try {
            $state = $this->embeddedCheckout()->paymentState($this->paymentBillable(), $reference);
        } catch (Throwable $throwable) {
            report($throwable);
            session()->forget($this->paymentSessionKey());

            return;
        }

        if ($state === EmbeddedPaymentStateEnum::Closed) {
            session()->forget($this->paymentSessionKey());

            return;
        }

        $this->paymentReference = $reference;
        $this->awaitingConfirmation = $state === EmbeddedPaymentStateEnum::Processing;
    }

    /**
     * Without the receipt (gateway unreachable) the confirmation still shows, only without the
     * payment details.
     *
     * @return array{number: ?string, amountPaidCents: int, paidAt: string, paymentMethod: string, paidWithPix: bool, receiptUrl: ?string, nextChargeAt: ?string, nextChargeCents: ?int}|null
     */
    private function readReceipt(string $paymentReference): ?array
    {
        try {
            $receipt = $this->embeddedCheckout()->paymentReceipt($this->paymentBillable(), $paymentReference);
        } catch (Throwable $throwable) {
            report($throwable);

            return null;
        }

        return [
            'number' => $receipt->number,
            'amountPaidCents' => $receipt->amountPaidCents,
            'paidAt' => $receipt->paidAt->format('d/m/Y, H:i'),
            'paymentMethod' => $receipt->paymentMethod,
            'paidWithPix' => $receipt->paidWithPix,
            'receiptUrl' => $receipt->receiptUrl,
            'nextChargeAt' => $receipt->nextChargeAt?->format('d/m'),
            'nextChargeCents' => $receipt->nextChargeCents,
        ];
    }
}
