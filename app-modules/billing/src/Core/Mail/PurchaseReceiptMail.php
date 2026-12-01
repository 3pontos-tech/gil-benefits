<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Mail;

use App\Models\Users\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use TresPontosTech\Billing\Core\DTOs\PaymentReceipt;

/**
 * Same data as the welcome screen (story 668). Not queued itself: the listener that builds it
 * already runs in the e-mail queue, after reading the receipt from the gateway.
 */
class PurchaseReceiptMail extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $planName,
        public readonly PaymentReceipt $receipt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('emails.billing.purchase_receipt.subject', ['app' => config('app.name')]),
        );
    }

    public function content(): Content
    {
        $money = fn (int $cents): string => (string) Number::currency($cents / 100, 'BRL', 'pt_BR');

        return new Content(
            view: 'emails.billing.purchase-receipt',
            with: [
                'firstName' => Str::of((string) $this->user->name)->trim()->before(' ')->toString(),
                'holderName' => (string) $this->user->name,
                'planName' => $this->planName,
                'number' => $this->receipt->number,
                'amountPaid' => $money($this->receipt->amountPaidCents),
                'paidAt' => $this->receipt->paidAt->format('d/m/Y, H:i'),
                'paymentMethod' => $this->receipt->paymentMethod,
                'paidWithPix' => $this->receipt->paidWithPix,
                'nextCharge' => $this->receipt->nextChargeAt instanceof Carbon && $this->receipt->nextChargeCents !== null
                    ? sprintf('%s · %s', $this->receipt->nextChargeAt->format('d/m/Y'), $money($this->receipt->nextChargeCents))
                    : null,
                'receiptUrl' => $this->receipt->receiptUrl,
                'loginUrl' => route('filament.app.auth.login'),
            ],
        );
    }
}
