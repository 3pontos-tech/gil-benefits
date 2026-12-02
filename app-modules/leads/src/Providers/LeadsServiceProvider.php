<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class LeadsServiceProvider extends ServiceProvider
{
    public const string RATE_LIMITER = 'leads';

    public function boot(): void
    {
        RateLimiter::for(self::RATE_LIMITER, fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
    }
}
