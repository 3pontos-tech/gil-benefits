<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use TresPontosTech\PanelApp\Livewire\ProfileUpdatePrompt;

class PanelAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../../lang', 'panel-app');
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'panel-app');

        Livewire::component('panel-app.profile-update-prompt', ProfileUpdatePrompt::class);
    }
}
