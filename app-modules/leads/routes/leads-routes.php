<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Nightwatch\Http\Middleware\Sample;
use TresPontosTech\Leads\Http\Controllers\LeadController;

Route::middleware(['web', 'throttle:leads'])->group(function (): void {
    Route::post('/leads', [LeadController::class, 'store'])
        ->middleware(Sample::always())
        ->name('leads.store');

    Route::get('/leads/token', [LeadController::class, 'token'])->name('leads.token');
});
