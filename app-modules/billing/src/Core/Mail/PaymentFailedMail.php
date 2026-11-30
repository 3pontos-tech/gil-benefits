<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Mail;

use App\Models\Users\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Not queued itself: the listener that builds it already runs in the e-mail queue.
 */
class PaymentFailedMail extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $planName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('emails.billing.payment_failed.subject', ['plan' => $this->planName]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.billing.payment-failed',
            with: [
                'firstName' => Str::of((string) $this->user->name)->trim()->before(' ')->toString(),
                'planName' => $this->planName,
                'loginUrl' => route('filament.app.auth.login'),
            ],
        );
    }
}
