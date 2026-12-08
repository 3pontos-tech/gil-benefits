<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Pages;

use App\Models\Users\User;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use TresPontosTech\Discounts\DTOs\DiscountOffer;
use TresPontosTech\PanelApp\Filament\Concerns\ConfirmsBuyerDetails;
use TresPontosTech\PanelApp\Filament\Concerns\ResolvesCheckoutPlan;

/**
 * The journey before the payment (prologue, the four questions and the commitment), prefilled
 * with what the account already has. The e-mail and an existing CPF are the identity of the
 * account, so they are shown and not changed here; the name and the WhatsApp are saved when
 * the buyer goes to the payment.
 */
class UserSubscribePage extends Page
{
    use ConfirmsBuyerDetails;
    use ResolvesCheckoutPlan;

    public const int STEP_PROLOGUE = 0;

    public const int STEP_NAME = 1;

    public const int STEP_EMAIL = 2;

    public const int STEP_TAX_ID = 3;

    public const int STEP_PHONE = 4;

    public const int STEP_COMMITMENT = 5;

    protected static ?string $slug = 'subscribe';

    protected static string $layout = 'filament-panels::components.layout.base';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'user-subscribe';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $plan = '';

    #[Url]
    public string $offer = '';

    #[Url]
    public int $step = self::STEP_PROLOGUE;

    public string $name = '';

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
        $this->step = max(self::STEP_PROLOGUE, min(self::STEP_COMMITMENT, $this->step));
        $this->name = (string) $user->name;
        $this->phone = $this->localPhone((string) $user->detail?->phone_number);
    }

    protected function getViewData(): array
    {
        $plan = $this->checkoutPlan();
        $priceInCents = $this->priceFor($plan)->priceInCents;
        $coupon = $this->selectedOffer($plan);

        $cycles = $coupon?->checkoutDiscount->durationCycles;
        $isLifelong = $coupon instanceof DiscountOffer && $cycles === null;
        $monthlyCents = $isLifelong ? $coupon->discountedAmountCents : $priceInCents;

        /** @var User $user */
        $user = auth()->user();
        $taxId = (string) preg_replace('/\D/', '', (string) $user->detail?->tax_id);

        return [
            'planName' => $plan->name,
            'priceInCents' => $priceInCents,
            'monthlyCents' => $monthlyCents,
            'isLifelong' => $isLifelong,
            'todayCents' => $coupon instanceof DiscountOffer ? $coupon->discountedAmountCents : $priceInCents,
            'perDayCents' => (int) (ceil($monthlyCents / 30 / 10) * 10),
            'nextCharges' => $this->nextCharges($priceInCents, $coupon),
            'coupon' => $coupon,
            'firstName' => Str::of($this->name)->trim()->before(' ')->title()->toString(),
            'email' => (string) $user->email,
            'taxId' => $this->maskedTaxId($taxId),
            'taxIdEnding' => substr($taxId, -2),
            'nextChargeOn' => now()->addMonthNoOverflow(),
            'plansUrl' => UserSubscriptionPage::getUrl(),
        ];
    }

    /**
     * The monthly charges after the first one: the discount stays forever, lasts a few more
     * months, or there is none.
     */
    private function nextCharges(int $priceInCents, ?DiscountOffer $coupon): string
    {
        $money = fn (int $cents): string => (string) Number::currency($cents / 100, 'BRL', 'pt_BR');
        $cycles = $coupon?->checkoutDiscount->durationCycles;

        return match (true) {
            ! $coupon instanceof DiscountOffer, $cycles === 1 => $money($priceInCents) . ' todo mês',
            $cycles === null => $money($coupon->discountedAmountCents) . ' todo mês, com o desconto para sempre',
            default => $money($coupon->discountedAmountCents) . ' até o ' . $cycles . 'º mês e ' . $money($priceInCents) . ' depois',
        };
    }

    public function next(): void
    {
        match ($this->step) {
            self::STEP_NAME => $this->validateOnly('name', $this->nameRules()),
            self::STEP_PHONE => $this->validateOnly('phone', $this->phoneRules()),
            default => null,
        };

        if ($this->step === self::STEP_COMMITMENT) {
            $this->goToPayment();

            return;
        }

        ++$this->step;
    }

    public function back(): void
    {
        if ($this->step === self::STEP_PROLOGUE) {
            $this->redirect(UserSubscriptionPage::getUrl());

            return;
        }

        --$this->step;
    }

    /**
     * Validates every answer again: the step comes from the URL, so a buyer may land on the
     * commitment without going through the questions.
     */
    private function goToPayment(): void
    {
        try {
            $this->validate($this->nameRules() + $this->phoneRules());
        } catch (ValidationException $validationException) {
            $this->step = array_key_exists('name', $validationException->errors()) ? self::STEP_NAME : self::STEP_PHONE;

            throw $validationException;
        }

        /** @var User $user */
        $user = auth()->user();
        $this->saveBuyerDetails($user);

        $this->redirect(UserCheckoutPage::getUrl(array_filter(['plan' => $this->plan, 'offer' => $this->offer])));
    }
}
