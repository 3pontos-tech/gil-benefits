<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Providers;

use Illuminate\Support\ServiceProvider;

class IntegrationPonteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/ponte.php', 'ponte');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../../routes/integration-ponte-routes.php');
    }
}
