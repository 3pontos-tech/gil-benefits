<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use TresPontosTech\IntegrationPonte\Http\Controllers\CompanyOptionsController;
use TresPontosTech\IntegrationPonte\Http\Controllers\ManifestController;
use TresPontosTech\IntegrationPonte\Http\Controllers\ResolveController;
use TresPontosTech\IntegrationPonte\Http\Middleware\VerifyPonteSignature;

// The connection's base URL in Ponte is {APP_URL}/api/ponte.
Route::prefix('api/ponte')
    ->name('ponte.')
    ->middleware(VerifyPonteSignature::class)
    ->group(function (): void {
        Route::get('manifest', ManifestController::class)->name('manifest');
        Route::post('resolve', ResolveController::class)->name('resolve');
        Route::post('capabilities/empresas', CompanyOptionsController::class)->name('capabilities.empresas');
    });
