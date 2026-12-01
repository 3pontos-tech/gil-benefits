<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint\Providers;

use Illuminate\Support\ServiceProvider;
use TresPontosTech\IntegrationClint\ClintClient;

class IntegrationClintServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/clint.php', 'clint');

        $this->app->singleton(ClintClient::class);
    }

    public function boot(): void {}
}
