<?php

declare(strict_types=1);

namespace App\Filament\Shared\Concerns;

use App\Models\Users\User;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Contracts\SupportsEmbeddedCreditPurchase;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\Credits\Models\UserCredit;

/**
 * Credits bought on the same payment screen as the personal plan (story 671): a one-off
 * payment with no monthly charge. The buyer is already known, so the journey questions are
 * skipped. The credits are issued only when the webhook confirms the payment. The company
 * panel buys for the company; the person buys for themself, in their current company.
 *
 * @property int $quantity
 */
trait BuysCreditsInsideThePage
{
    use InteractsWithEmbeddedPayment;

    abstract protected function creditBillable(): Company|User;

    abstract protected function creditsUrl(): string;

    public function mountBuysCreditsInsideThePage(): void
    {
        abort_unless($this->quantityIsInRange(), 404);

        $billable = $this->creditBillable();
        $this->holderName = (string) $billable->name;
        $this->taxId = (string) ($billable instanceof Company ? $billable->tax_id : $billable->detail?->tax_id);

        $this->restoreOpenPayment();
    }

    /**
     * @return array<string, mixed>
     */
    protected function creditViewData(): array
    {
        $amountCents = UserCredit::priceFor($this->quantity);

        /** @var User $user */
        $user = auth()->user();

        return [
            'forCompany' => $this->creditBillable() instanceof Company,
            'companyName' => $this->creditCompany()->name,
            'quantity' => $this->quantity,
            'unitPriceCents' => (int) config('credits.price_in_cents'),
            'amountCents' => $amountCents,
            'publishableKey' => $this->embeddedCheckout()->publishableKey(),
            'pixAvailable' => $this->embeddedCheckout()->offersPix($amountCents),
            'buyerName' => (string) $user->name,
            'buyerEmail' => (string) $user->email,
            'creditsUrl' => $this->creditsUrl(),
        ];
    }

    /**
     * The quantity comes from the URL and can be changed by the browser after the page loads,
     * so it is checked again before every payment.
     */
    protected function startPayment(): EmbeddedPayment
    {
        abort_unless($this->quantityIsInRange(), 404);

        $driver = $this->embeddedCheckout();

        abort_unless($driver instanceof SupportsEmbeddedCreditPurchase, 404);

        return $driver->startCreditPayment($this->creditBillable(), $this->creditCompany(), $this->quantity, $this->paymentReference, $this->pixPayerEmail());
    }

    protected function embeddedCheckout(): SupportsEmbeddedCheckout
    {
        $driver = resolve(BillingManager::class)->getDriver();

        abort_unless($driver instanceof SupportsEmbeddedCheckout, 404);

        return $driver;
    }

    protected function paymentBillable(): Company|User
    {
        return $this->creditBillable();
    }

    protected function purchaseDelivered(): bool
    {
        return $this->paymentReference !== null && CreditOrder::query()
            ->where('checkout_id', $this->paymentReference)
            ->whereMorphedTo('billable', $this->creditBillable())
            ->first()?->isPaid() === true;
    }

    protected function paymentSessionKey(): string
    {
        $billable = $this->creditBillable();

        return sprintf('checkout.credits.%s.%s.%s.%d', $billable->getMorphClass(), $billable->getKey(), $this->creditCompany()->getKey(), $this->quantity);
    }

    protected function pixPayerEmail(): string
    {
        /** @var User $user */
        $user = auth()->user();

        return (string) $user->email;
    }

    /**
     * The payer of a company purchase may be the company itself (CNPJ) or a person (CPF).
     */
    protected function taxIdRule(): string
    {
        return $this->creditBillable() instanceof Company ? 'cpf_ou_cnpj' : 'cpf';
    }

    private function quantityIsInRange(): bool
    {
        return $this->quantity >= 1 && $this->quantity <= CreditOrder::MAX_QUANTITY;
    }

    protected function creditCompany(): Company
    {
        /** @var Company $company */
        $company = filament()->getTenant();

        return $company;
    }
}
