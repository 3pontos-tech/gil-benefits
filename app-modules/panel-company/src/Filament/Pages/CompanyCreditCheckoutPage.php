<?php

declare(strict_types=1);

namespace TresPontosTech\PanelCompany\Filament\Pages;

use App\Filament\Shared\Concerns\BuysCreditsInsideThePage;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Url;
use TresPontosTech\Company\Models\Company;

class CompanyCreditCheckoutPage extends Page
{
    use BuysCreditsInsideThePage;

    protected static ?string $slug = 'credits/checkout';

    protected static string $layout = 'filament-panels::components.layout.base';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'credit-checkout';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public int $quantity = 1;

    public static function canAccess(): bool
    {
        return CompanyCreditPage::canAccess();
    }

    protected function getViewData(): array
    {
        return $this->creditViewData();
    }

    protected function creditBillable(): Company
    {
        return $this->creditCompany();
    }

    protected function creditsUrl(): string
    {
        return CompanyCreditPage::getUrl();
    }
}
