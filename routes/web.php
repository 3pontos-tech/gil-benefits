<?php

declare(strict_types=1);

use App\Http\Controllers\LeadController;
use App\Http\Controllers\RedirectToHeroVideo;
use App\Http\Middleware\CaptureLeadAttribution;
use App\Models\Users\User;
use Illuminate\Support\Facades\Route;
use Laravel\Nightwatch\Http\Middleware\Sample;
use TresPontosTech\Appointments\Mail\AppointmentCancelledMail;
use TresPontosTech\Appointments\Mail\AppointmentCompletedMail;
use TresPontosTech\Appointments\Mail\AppointmentRequestedAdminMail;
use TresPontosTech\Appointments\Mail\AppointmentScheduledMail;
use TresPontosTech\Appointments\Models\Appointment;
use TresPontosTech\Consultants\Mail\DocumentSharedMail;
use TresPontosTech\Consultants\Models\Document;
use TresPontosTech\User\Mail\WelcomeUserMail;

/*
|--------------------------------------------------------------------------
| Site institucional
|--------------------------------------------------------------------------
|
| As landing pages saíram do painel guest do Filament para serem Blade puro:
| assim não herdam o template do painel (nem os paddings dele) e podem ser
| customizadas livremente. O painel guest segue servindo o /help-center.
|
*/
Route::middleware(CaptureLeadAttribution::class)->group(function (): void {
    Route::view('/', 'pages.home')->name('site.home');
    Route::view('/para-empresas', 'pages.companies')->name('site.companies');
    Route::view('/colaborador', 'pages.collaborator')->name('site.collaborator');
    Route::view('/privacidade', 'pages.privacy')->name('site.privacy');
});

// Pública, e cria registro em CRM: o throttle limita o abuso por IP e o campo-armadilha
// do modal barra robô. Responde 202 sem esperar o CRM. Sample::always() garante que a rota
// e os jobs que ela despacha (que herdam a decisão) nunca fiquem fora do Nightwatch, mesmo
// com amostragem: é por ele que se vê um lead que não chegou ao CRM.
Route::post('/leads', [LeadController::class, 'store'])
    ->middleware([Sample::always(), 'throttle:10,1'])
    ->name('leads.store');

Route::get('/midia/hero/{rendition}', RedirectToHeroVideo::class)
    ->whereIn('rendition', array_keys(config()->array('services.hero_video.renditions')))
    ->middleware('throttle:60,1')
    ->name('site.hero-video');

/*
|--------------------------------------------------------------------------
| Email Preview Routes (local development only)
|--------------------------------------------------------------------------
*/
if (app()->isLocal()) {
    Route::prefix('mail-preview')->name('mail-preview.')->group(function (): void {
        Route::get('/appointment-scheduled/{appointment}', function (Appointment $appointment): AppointmentScheduledMail {
            $appointment->loadMissing(['user', 'consultant']);

            return new AppointmentScheduledMail($appointment);
        })->name('appointment-scheduled');

        Route::get('/appointment-requested-admin/{appointment}', function (Appointment $appointment): AppointmentRequestedAdminMail {
            $appointment->loadMissing(['user']);

            return new AppointmentRequestedAdminMail($appointment);
        })->name('appointment-requested-admin');

        Route::get('/appointment-completed/{appointment}', function (Appointment $appointment): AppointmentCompletedMail {
            $appointment->loadMissing(['user', 'consultant']);

            return new AppointmentCompletedMail($appointment);
        })->name('appointment-completed');

        Route::get('/appointment-cancelled/{appointment}', function (Appointment $appointment): AppointmentCancelledMail {
            $appointment->loadMissing(['user', 'consultant']);

            return new AppointmentCancelledMail($appointment);
        })->name('appointment-cancelled');

        Route::get('/welcome/{user}', function (User $user): WelcomeUserMail {
            return new WelcomeUserMail($user);
        })->name('welcome');

        Route::get('/document-shared/{document}/{employee}', function (Document $document, User $employee): DocumentSharedMail {
            $document->loadMissing('documentable');

            return new DocumentSharedMail($document, $employee);
        })->name('document-shared');
    });
}
