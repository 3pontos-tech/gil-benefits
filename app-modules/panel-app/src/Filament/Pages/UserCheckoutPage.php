<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Pages;

use App\Models\Users\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\Contracts\SupportsEmbeddedCheckout;
use TresPontosTech\Billing\Core\DTOs\CheckoutData;
use TresPontosTech\Billing\Core\DTOs\CheckoutDiscount;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\DTOs\PixPayer;
use TresPontosTech\Billing\Core\Entities\PlanEntity;
use TresPontosTech\Billing\Core\Entities\PriceEntity;
use TresPontosTech\Billing\Core\Enums\PriceAudienceEnum;
use TresPontosTech\Billing\Core\Repositories\PlanRepository;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Discounts\Actions\ListAvailableDiscounts;
use TresPontosTech\Discounts\Actions\ReserveDiscountRedemption;
use TresPontosTech\Discounts\DTOs\DiscountOffer;
use TresPontosTech\Discounts\Enums\DiscountRedemptionStatusEnum;
use TresPontosTech\Discounts\Models\DiscountRedemption;

/**
 * Checkout inside the panel: card fields from Stripe.js, Pix drawn by us. The page never
 * grants access; it waits for the webhook to activate the subscription.
 */
class UserCheckoutPage extends Page
{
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
    public ?string $paymentReference = null;

    public string $holderName = '';

    public string $taxId = '';

    /** @var array{code: string, qrCodeUrl: string, secondsLeft: int}|null */
    #[Locked]
    public ?array $pix = null;

    #[Locked]
    public bool $awaitingConfirmation = false;

    #[Locked]
    public bool $purchaseCompleted = false;

    /** @var array{number: ?string, amountPaidCents: int, paidAt: string, paymentMethod: string, paidWithPix: bool, nextChargeAt: ?string, nextChargeCents: ?int}|null */
    #[Locked]
    public ?array $receipt = null;

    public function mount(): void
    {
        /** @var User $user */
        $user = auth()->user();

        if ($user->subscriptions->grantsAnyAccess()) {
            $this->redirect(UserDashboard::getUrl());

            return;
        }

        $this->plan = $this->checkoutPlan()->slug;
        $this->holderName = (string) $user->name;
        $this->taxId = (string) $user->detail?->tax_id;
    }

    protected function getViewData(): array
    {
        $plan = $this->checkoutPlan();

        /** @var User $user */
        $user = auth()->user();

        return [
            'planName' => $plan->name,
            'priceInCents' => $this->priceFor($plan)->priceInCents,
            'coupon' => $this->selectedOffer($plan),
            'publishableKey' => $this->driver($plan)->publishableKey(),
            'buyerName' => (string) $user->name,
            'buyerEmail' => (string) $user->email,
            'buyerTaxIdEnding' => substr((string) preg_replace('/\D/', '', (string) $user->detail?->tax_id), -2),
            'buyerPhone' => $user->detail?->phone_number,
            'nextChargeOn' => now()->addMonthNoOverflow(),
            'plansUrl' => UserSubscriptionPage::getUrl(),
            'dashboardUrl' => UserDashboard::getUrl(),
            'anamneseCompleted' => $user->anamnese?->isComplete() === true,
        ];
    }

    /**
     * Called by the card form right before Stripe.js confirms the card.
     */
    public function preparePayment(): string
    {
        return $this->startPayment()->clientSecret;
    }

    public function cardConfirmed(): void
    {
        $this->awaitingConfirmation = true;
    }

    public function generatePix(): void
    {
        $this->validate([
            'holderName' => ['required', 'string', 'max:255'],
            'taxId' => ['required', 'cpf'],
        ], attributes: ['holderName' => 'nome', 'taxId' => 'CPF']);

        /** @var User $user */
        $user = auth()->user();
        $payment = $this->startPayment();

        $charge = $this->driver($this->checkoutPlan())->generatePix($user, $payment->reference, new PixPayer(
            name: $this->holderName,
            email: (string) $user->email,
            taxId: (string) preg_replace('/\D/', '', $this->taxId),
            ipAddress: (string) request()->ip(),
            userAgent: (string) request()->userAgent(),
        ));

        $this->pix = [
            'code' => $charge->copyPasteCode,
            'qrCodeUrl' => $charge->qrCodeSvgUrl,
            'secondsLeft' => max(0, (int) now()->diffInSeconds($charge->expiresAt)),
        ];
        $this->awaitingConfirmation = true;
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
        /** @var User $user */
        $user = auth()->user();

        if (! $user->subscriptions()->get()->grantsAnyAccess()) {
            return;
        }

        if ($this->paymentReference === null) {
            $this->redirect(UserDashboard::getUrl());

            return;
        }

        $this->purchaseCompleted = true;
        $this->receipt = $this->readReceipt($user, $this->paymentReference);
    }

    /**
     * The welcome screen is drawn by this same component, without a new request, so the
     * anamnese middleware does not take the buyer away before they see it; "Entrar na
     * plataforma" then goes through it as any other visit. Without the receipt (Stripe
     * unreachable) the welcome still shows, only without the payment details.
     *
     * @return array{number: ?string, amountPaidCents: int, paidAt: string, paymentMethod: string, paidWithPix: bool, nextChargeAt: ?string, nextChargeCents: ?int}|null
     */
    private function readReceipt(User $user, string $paymentReference): ?array
    {
        try {
            $receipt = $this->driver($this->checkoutPlan())->paymentReceipt($user, $paymentReference);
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
            'nextChargeAt' => $receipt->nextChargeAt?->format('d/m'),
            'nextChargeCents' => $receipt->nextChargeCents,
        ];
    }

    /**
     * The coupon is reserved only when the first subscription of this page is opened; later
     * calls get that same payment back. The server lists the offers again and never trusts
     * an amount from the browser, only the key.
     */
    private function startPayment(): EmbeddedPayment
    {
        /** @var User $user */
        $user = auth()->user();
        $plan = $this->checkoutPlan();

        $redemption = $this->paymentReference === null ? $this->reserveCoupon($plan) : null;
        $discount = $redemption instanceof DiscountRedemption ? $this->checkoutDiscount($plan, $redemption) : null;

        try {
            $payment = $this->driver($plan)->startSubscriptionPayment($user, $this->checkoutData($plan, $discount), $this->paymentReference);
        } catch (Throwable $throwable) {
            $redemption?->update(['status' => DiscountRedemptionStatusEnum::Released, 'reserved_until' => null]);

            throw $throwable;
        }

        $this->paymentReference = $payment->reference;

        return $payment;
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

    private function selectedOffer(PlanEntity $plan): ?DiscountOffer
    {
        if (blank($this->offer)) {
            return null;
        }

        /** @var User $user */
        $user = auth()->user();

        return resolve(ListAvailableDiscounts::class)
            ->handle($user, $plan, $this->audience(), $this->driver($plan))
            ->first(fn (DiscountOffer $candidate): bool => $candidate->key === $this->offer);
    }

    private function checkoutData(PlanEntity $plan, ?CheckoutDiscount $discount): CheckoutData
    {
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
            metadata: ['model' => (string) Relation::getMorphAlias(User::class)],
            discount: $discount,
        );
    }

    /**
     * A driver that cannot pay inside our page has no checkout here: the plan list keeps
     * sending the buyer to the hosted one.
     */
    private function driver(PlanEntity $plan): BillingContract&SupportsEmbeddedCheckout
    {
        $driver = resolve(BillingManager::class)->getDriver($plan->provider);

        abort_unless($driver instanceof SupportsEmbeddedCheckout, 404);

        return $driver;
    }

    private function checkoutPlan(): PlanEntity
    {
        $audience = $this->audience();

        $plans = resolve(PlanRepository::class)
            ->getCheckoutPlansFor('user')
            ->filter(fn (PlanEntity $plan): bool => $plan->prices->contains(
                fn (PriceEntity $price): bool => $price->audience === $audience
            ));

        $plan = $plans->firstWhere('slug', $this->plan) ?? $plans->first();

        abort_unless($plan instanceof PlanEntity, 404);

        return $plan;
    }

    /**
     * Same rule as the plan list: never the price of the other audience, even as a fallback.
     */
    private function priceFor(PlanEntity $plan): PriceEntity
    {
        $audience = $this->audience();

        return $plan->prices->firstOrFail(fn (PriceEntity $price): bool => $price->audience === $audience);
    }

    private function audience(): PriceAudienceEnum
    {
        /** @var Company|null $tenant */
        $tenant = filament()->getTenant();

        return $tenant?->subsidizesEmployees() ?? true
            ? PriceAudienceEnum::Subsidized
            : PriceAudienceEnum::Standalone;
    }
}
