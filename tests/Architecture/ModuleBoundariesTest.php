<?php

declare(strict_types=1);

use App\Models\Users\User;
use Filament\Panel;
use TresPontosTech\Billing\Core\Actions\ResolveQuotaAllowance;
use TresPontosTech\Tenant\Models\Traits\HasTenant;
use TresPontosTech\User\Concerns\ChecksImportCompletion;

$domain = [
    'TresPontosTech\Appointments',
    'TresPontosTech\Billing',
    'TresPontosTech\Company',
    'TresPontosTech\Consultants',
    'TresPontosTech\Credits',
    'TresPontosTech\Discounts',
    'TresPontosTech\Leads',
    'TresPontosTech\Permissions',
    'TresPontosTech\Support',
    'TresPontosTech\Tenant',
    'TresPontosTech\User',
    'TresPontosTech\Vouchers',
];

$integration = [
    'TresPontosTech\IntegrationClau',
    'TresPontosTech\IntegrationClint',
    'TresPontosTech\IntegrationGoogleCalendar',
    'TresPontosTech\IntegrationHighlevel',
    'TresPontosTech\IntegrationMonday',
    'TresPontosTech\IntegrationStripe',
];

$presentation = [
    'TresPontosTech\PanelAdmin',
    'TresPontosTech\PanelApp',
    'TresPontosTech\PanelCompany',
    'TresPontosTech\PanelConsultant',
    'TresPontosTech\Api',
];

$filamentUi = [
    'Filament\Actions',
    'Filament\Billing',
    'Filament\Facades',
    'Filament\Forms',
    'Filament\Infolists',
    'Filament\Notifications',
    'Filament\Pages',
    Panel::class,
    'Filament\Resources',
    'Filament\Schemas',
    'Filament\Tables',
    'Filament\Widgets',
];

$filamentUiBaseline = [
    // arq-04, accepted debt: tenant and panel come from the Filament facade
    ResolveQuotaAllowance::class,
    HasTenant::class,
    // arq-12
    'TresPontosTech\Support\Filament',
    ChecksImportCompletion::class,
    'TresPontosTech\User\Filament',
];

foreach ($domain as $module) {
    arch($module . ' does not import integration modules')
        ->expect($module)
        ->not->toUse($integration);

    arch($module . ' does not talk to a payment gateway SDK')
        ->expect($module)
        ->not->toUse(['Laravel\Cashier', 'Stripe']);
}

arch('the app core reaches the lead CRM through the leads contract, not the Clint module')
    ->expect('App')
    ->not->toUse('TresPontosTech\IntegrationClint');

arch('the user model does not talk to a payment gateway SDK')
    ->expect(User::class)
    ->not->toUse(['Laravel\Cashier', 'Stripe']);

arch('integration-stripe reaches domain modules through events, not their actions')
    ->expect('TresPontosTech\IntegrationStripe')
    ->not->toUse([
        'TresPontosTech\Billing\Core\Actions',
        ...array_map(fn (string $module): string => $module . '\Actions', $domain),
    ]);

foreach ([...$domain, ...$integration] as $module) {
    arch($module . ' does not import presentation modules')
        ->expect($module)
        ->not->toUse($presentation);

    arch($module . ' does not build Filament UI')
        ->expect($module)
        ->not->toUse($filamentUi)
        ->ignoring($filamentUiBaseline);
}
