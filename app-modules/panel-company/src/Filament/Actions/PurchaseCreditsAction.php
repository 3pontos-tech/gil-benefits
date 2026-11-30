<?php

declare(strict_types=1);

namespace TresPontosTech\PanelCompany\Filament\Actions;

use App\Models\Users\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Contracts\SupportsCreditPurchase;
use TresPontosTech\Credits\Contracts\SupportsEmbeddedCreditPurchase;
use TresPontosTech\Credits\Models\CreditOrder;
use TresPontosTech\PanelCompany\Filament\Pages\CompanyCreditCheckoutPage;
use TresPontosTech\PanelCompany\Filament\Pages\CompanyCreditPage;

class PurchaseCreditsAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'purchase_credits';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('panel-company::resources.actions.purchase_credits.label'))
            ->icon(Heroicon::OutlinedCreditCard)
            ->form([
                TextInput::make('quantity')
                    ->label(__('panel-company::resources.actions.purchase_credits.quantity'))
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(CreditOrder::MAX_QUANTITY)
                    ->required(),
            ]);

        $this->forBillable();
    }

    private function sellingDriver(): BillingContract
    {
        return resolve(BillingManager::class)->getDriver();
    }

    /**
     * @param  (Closure(int): string)|null  $embeddedCheckoutUrl  where the person's own purchase is paid inside
     *                                                            the panel; the company purchase has its page here.
     */
    public function forBillable(Company|User|null $billable = null, ?string $successUrl = null, ?string $cancelUrl = null, ?Closure $embeddedCheckoutUrl = null): static
    {
        return $this
            ->visible(fn (): bool => $this->sellingDriver() instanceof SupportsCreditPurchase)
            ->action(function (array $data, $livewire) use ($billable, $successUrl, $cancelUrl, $embeddedCheckoutUrl): void {
                /** @var Company $company */
                $company = filament()->getTenant();

                $resolvedBillable = $billable ?? $company;
                $resolvedSuccessUrl = $successUrl ?? CompanyCreditPage::getUrl();
                $resolvedCancelUrl = $cancelUrl ?? CompanyCreditPage::getUrl();

                $driver = $this->sellingDriver();

                $checkoutUrl = $billable === null
                    ? CompanyCreditCheckoutPage::getUrl(['quantity' => (int) $data['quantity']])
                    : ($embeddedCheckoutUrl instanceof Closure ? $embeddedCheckoutUrl((int) $data['quantity']) : null);

                if ($checkoutUrl !== null && $driver instanceof SupportsEmbeddedCreditPurchase && $driver instanceof SupportsEmbeddedCheckout) {
                    $livewire->redirect($checkoutUrl);

                    return;
                }

                if (! $driver instanceof SupportsCreditPurchase) {
                    return;
                }

                $url = $driver->purchaseCredits(
                    billable: $resolvedBillable,
                    company: $company,
                    quantity: (int) $data['quantity'],
                    successUrl: $resolvedSuccessUrl,
                    cancelUrl: $resolvedCancelUrl,
                );

                if ($driver->checkoutOpensInNewTab()) {
                    $livewire->js("window.open('" . addslashes($url) . "', '_blank')");
                } else {
                    $livewire->redirect($url);
                }
            });
    }
}
