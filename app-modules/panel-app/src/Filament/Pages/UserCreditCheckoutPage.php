<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Pages;

use App\Filament\Shared\Concerns\BuysCreditsInsideThePage;
use App\Models\Users\User;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Url;

/**
 * The person buys credits for themself, in their current company, on the same screen as the
 * company does.
 */
class UserCreditCheckoutPage extends Page
{
    use BuysCreditsInsideThePage;

    protected static ?string $slug = 'my-credits/checkout';

    protected static string $layout = 'filament-panels::components.layout.base';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'credit-checkout';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public int $quantity = 1;

    protected function getViewData(): array
    {
        return $this->creditViewData();
    }

    protected function creditBillable(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    protected function creditsUrl(): string
    {
        return UserCreditsPage::getUrl();
    }
}
