<?php

declare(strict_types=1);

use App\Support\Leads\ContactWindow;
use Carbon\CarbonImmutable;

it('knows the three windows the quiz offers', function (): void {
    expect(ContactWindow::isKnown('morning'))->toBeTrue()
        ->and(ContactWindow::isKnown('afternoon'))->toBeTrue()
        ->and(ContactWindow::isKnown('evening'))->toBeTrue()
        ->and(ContactWindow::isKnown('madrugada'))->toBeFalse()
        ->and(ContactWindow::isKnown(''))->toBeFalse();
});

it('describes the window with its hours', function (): void {
    expect(ContactWindow::label('morning'))->toBe('manhã (8h às 12h)')
        ->and(ContactWindow::label('afternoon'))->toBe('tarde (12h às 18h)')
        ->and(ContactWindow::label('evening'))->toBe('noite (18h às 21h)');
});

it('derives the start of the window on the next business day in the Sao Paulo timezone', function (string $window, string $now, string $expected): void {
    $due = ContactWindow::dueAt($window, CarbonImmutable::parse($now));

    expect($due->toIso8601String())->toBe($expected);
})->with([
    'morning on a wednesday' => ['morning', '2026-12-02 10:00:00 America/Sao_Paulo', '2026-12-03T08:00:00-03:00'],
    'afternoon on a wednesday' => ['afternoon', '2026-12-02 10:00:00 America/Sao_Paulo', '2026-12-03T12:00:00-03:00'],
    'evening on a wednesday' => ['evening', '2026-12-02 10:00:00 America/Sao_Paulo', '2026-12-03T18:00:00-03:00'],
    'friday goes to monday' => ['morning', '2026-12-04 15:00:00 America/Sao_Paulo', '2026-12-07T08:00:00-03:00'],
    'saturday goes to monday' => ['morning', '2026-12-05 11:00:00 America/Sao_Paulo', '2026-12-07T08:00:00-03:00'],
    'sunday goes to monday' => ['evening', '2026-12-06 20:00:00 America/Sao_Paulo', '2026-12-07T18:00:00-03:00'],
    'late friday in Sao Paulo is already saturday in UTC' => ['morning', '2026-12-05 01:30:00 UTC', '2026-12-07T08:00:00-03:00'],
    'early monday in UTC is still sunday night in Sao Paulo' => ['afternoon', '2026-12-07 01:00:00 UTC', '2026-12-07T12:00:00-03:00'],
]);
