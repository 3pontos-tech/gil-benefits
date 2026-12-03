<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Pages;

use App\Filament\Shared\Concerns\InteractsWithEmbeddedPayment;
use App\Models\Users\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\CheckoutDiscount;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Actions\ReleaseDiscountRedemption;
use TresPontosTech\Discounts\Actions\ReserveDiscountRedemption;
use TresPontosTech\Discounts\DTOs\DiscountOffer;
use TresPontosTech\Discounts\Models\DiscountRedemption;
use TresPontosTech\PanelApp\Filament\Concerns\ConfirmsBuyerDetails;
use TresPontosTech\PanelApp\Filament\Concerns\ResolvesCheckoutPlan;

/**
 * Checkout inside the panel: first "Seus dados" (the buyer confirms or adjusts the answers),
 * then card fields from Stripe.js or Pix drawn by us. The page never grants access; it waits
 * for the webhook to activate the subscription.
 *
 * The e-mail adjusted here is the e-mail of this purchase (Pix payer and receipt); the login
 * stays the account's.
 */
class UserCheckoutPage extends Page
{
    use ConfirmsBuyerDetails;
    use InteractsWithEmbeddedPayment;
    use ResolvesCheckoutPlan;

    protected static ?string $slug = 'checkout';

    /** Bare layout: the journey has its own header and footer, not the panel's. */
    protected static string $layout = 'filament-panels::components.layout.base';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'user-checkout';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $plan = '';

    /** Key of the coupon chosen in the plan list; empty means no coupon. */
    #[Url]
    public string $offer = '';

    #[Locked]
    public bool $detailsConfirmed = false;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public function mount(): void
    {
        /** @var User $user */
        $user = auth()->user();

        if ($this->hasBenefitInThisCompany()) {
            $this->redirect(UserDashboard::getUrl());

            return;
        }

        if ($this->leavesWhenPlanIsNotOnSale()) {
            return;
        }

        $this->plan = $this->checkoutPlan()->slug;
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->phone = $this->localPhone((string) $user->detail?->phone_number);
        $this->holderName = $this->name;
        $this->taxId = $this->maskedTaxId((string) $user->detail?->tax_id);

        $this->restoreOpenPayment();
        $this->detailsConfirmed = $this->paymentReference !== null;
    }

    protected function getViewData(): array
    {
        $plan = $this->checkoutPlan();

        /** @var User $user */
        $user = auth()->user();

        $priceInCents = $this->priceFor($plan)->priceInCents;

        return [
            'planName' => $plan->name,
            'priceInCents' => $priceInCents,
            'coupon' => $this->selectedOffer($plan),
            'publishableKey' => $this->driver($plan)->publishableKey(),
            'pixAvailable' => $this->driver($plan)->offersPixOnSubscription($priceInCents),
            'accountHasTaxId' => filled($user->detail?->tax_id),
            'buyerTaxIdEnding' => substr((string) preg_replace('/\D/', '', $this->taxId), -2),
            'nextChargeOn' => now()->addMonthNoOverflow(),
            'plansUrl' => UserSubscriptionPage::getUrl(),
            'backUrl' => UserSubscribePage::getUrl(array_filter(['plan' => $this->plan, 'offer' => $this->offer, 'step' => UserSubscribePage::STEP_COMMITMENT])),
            'dashboardUrl' => UserDashboard::getUrl(),
            'anamneseCompleted' => $user->anamnese?->isComplete() === true,
        ];
    }

    public function confirmDetails(): void
    {
        /** @var User $user */
        $user = auth()->user();

        $this->validate($this->nameRules() + $this->phoneRules() + [
            'email' => ['required', 'email:rfc', 'max:255'],
            'taxId' => ['required', 'cpf'],
        ], attributes: ['email' => 'e-mail', 'taxId' => 'CPF']);

        $this->saveBuyerDetails($user);
        $this->holderName = $this->name;
        $this->detailsConfirmed = true;
    }

    /**
     * An existing CPF identifies the account and is not changed in the purchase (ADR
     * panel-app D3): the field is read-only on screen, and whatever the browser sends is
     * replaced here, so the Pix payer and the mandate always carry the account's CPF.
     */
    public function updatedTaxId(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $accountTaxId = (string) $user->detail?->tax_id;

        if (filled($accountTaxId)) {
            $this->taxId = $this->maskedTaxId($accountTaxId);
        }
    }

    public function editDetails(): void
    {
        $this->detailsConfirmed = false;
    }

    protected function embeddedCheckout(): SupportsEmbeddedCheckout
    {
        return $this->driver($this->checkoutPlan());
    }

    protected function paymentBillable(): Company|User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * With a payment open, only that subscription counts: another valid row (one that gives
     * no access in this company) must not end the purchase with a receipt of an unpaid one.
     */
    protected function purchaseDelivered(): bool
    {
        if ($this->paymentReference === null) {
            return $this->hasBenefitInThisCompany();
        }

        /** @var User $user */
        $user = auth()->user();

        return $user->subscriptions()->where('stripe_id', $this->paymentReference)->first()?->valid() === true;
    }

    protected function deliveredElsewhere(): void
    {
        $this->redirect(UserDashboard::getUrl());
    }

    protected function paymentSessionKey(): string
    {
        return sprintf('checkout.subscription.%s.%s', $this->plan, $this->offer);
    }

    protected function pixPayerEmail(): string
    {
        return $this->email;
    }

    /**
     * The coupon is reserved only when the first subscription of this page is opened; later
     * calls get that same payment back. The server lists the offers again and never trusts
     * an amount from the browser, only the key.
     */
    protected function startPayment(): EmbeddedPayment
    {
        $this->validate(['email' => ['required', 'email:rfc', 'max:255']], attributes: ['email' => 'e-mail']);

        /** @var User $user */
        $user = auth()->user();
        $plan = $this->checkoutPlan();

        $redemption = $this->paymentReference === null ? $this->reserveCoupon($plan) : null;
        $discount = $redemption instanceof DiscountRedemption ? $this->checkoutDiscount($plan, $redemption) : null;

        try {
            return $this->driver($plan)->startSubscriptionPayment($user, $this->checkoutData($plan, $discount), $this->paymentReference);
        } catch (Throwable $throwable) {
            if ($redemption instanceof DiscountRedemption) {
                resolve(ReleaseDiscountRedemption::class)->handle($redemption);
            }

            throw $throwable;
        }
    }

    private function reserveCoupon(PlanEntity $plan): ?DiscountRedemption
    {
        if (blank($this->offer)) {
            return null;
        }

        /** @var User $user */
        $user = auth()->user();
        $offer = $this->selectedOffer($plan);
        $redemption = $offer instanceof DiscountOffer
            ? resolve(ReserveDiscountRedemption::class)->handle($user, $offer, $plan->slug)
            : null;

        if (! $redemption instanceof DiscountRedemption) {
            $this->offer = '';
            Notification::make()->danger()->title('Este cupom não está mais disponível. Confira o novo valor antes de pagar.')->send();

            throw ValidationException::withMessages(['offer' => 'Este cupom não está mais disponível.']);
        }

        return $redemption;
    }

    private function checkoutDiscount(PlanEntity $plan, DiscountRedemption $redemption): ?CheckoutDiscount
    {
        $offer = $this->selectedOffer($plan);

        return $offer instanceof DiscountOffer ? new CheckoutDiscount(
            percentOff: $offer->checkoutDiscount->percentOff,
            amountOffCents: $offer->checkoutDiscount->amountOffCents,
            durationCycles: $offer->checkoutDiscount->durationCycles,
            reference: $redemption->getKey(),
        ) : null;
    }

    private function checkoutData(PlanEntity $plan, ?CheckoutDiscount $discount): CheckoutData
    {
        /** @var User $user */
        $user = auth()->user();

        return new CheckoutData(
            planSlug: $plan->slug,
            priceId: $this->priceFor($plan)->priceId,
            isMetered: false,
            quantity: 1,
            trialDays: null,
            allowPromotionCodes: false,
            collectTaxIds: false,
            successUrl: UserDashboard::getUrl(),
            cancelUrl: UserSubscriptionPage::getUrl(),
            metadata: array_filter([
                'model' => (string) Relation::getMorphAlias(User::class),
                SupportsEmbeddedCheckout::RECEIPT_EMAIL => strcasecmp($this->email, (string) $user->email) === 0 ? null : $this->email,
            ]),
            discount: $discount,
        );
    }
}
