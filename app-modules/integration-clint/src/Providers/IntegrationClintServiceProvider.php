<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint\Providers;

use Illuminate\Support\ServiceProvider;
use TresPontosTech\IntegrationClint\ClintClient;
use TresPontosTech\IntegrationClint\ClintLeadCrm;
use TresPontosTech\IntegrationClint\Console\Commands\CheckClintFields;
use TresPontosTech\Leads\Contracts\LeadCrm;

class IntegrationClintServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/clint.php', 'clint');

        $this->app->singleton(ClintClient::class);
        $this->app->bind(LeadCrm::class, ClintLeadCrm::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CheckClintFields::class]);
        }
    }
}
