<?php

declare(strict_types=1);

use App\Models\Users\User;
use Illuminate\Support\Facades\Mail;
use TresPontosTech\PanelCompany\Filament\Resources\SupportTickets\Pages\CreateSupportTicket;
use TresPontosTech\PanelCompany\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use TresPontosTech\PanelCompany\Filament\Resources\SupportTickets\SupportTicketResource;
use TresPontosTech\Support\Enums\SupportTicketCategoryEnum;
use TresPontosTech\Support\Enums\SupportTicketStatusEnum;
use TresPontosTech\Support\Enums\TicketChannelEnum;
use TresPontosTech\Support\Enums\TicketStatusChangeSourceEnum;
use TresPontosTech\Support\Mail\SupportTicketConfirmationMail;
use TresPontosTech\Support\Mail\SupportTicketMail;
use TresPontosTech\Support\Models\SupportTicket;
use TresPontosTech\Support\Models\SupportTicketStatusChange;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Mail::fake();
});

it('opens a ticket through the company panel and notifies area + requester', function (): void {
    $user = actingAsCompanyOwner();

    livewire(CreateSupportTicket::class)
        ->fillForm([
            'category' => SupportTicketCategoryEnum::FinancialIssue->value,
            'subject' => 'Cobrança indevida',
            'description' => 'Fui cobrado em duplicidade.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(SupportTicket::class, [
        'subject' => 'Cobrança indevida',
        'user_id' => $user->getKey(),
        'category' => SupportTicketCategoryEnum::FinancialIssue->value,
        'status' => SupportTicketStatusEnum::Pending->value,
        'channel' => TicketChannelEnum::PanelCompany->value,
    ]);

    Mail::assertSent(
        SupportTicketMail::class,
        fn (SupportTicketMail $mail): bool => $mail->hasTo(config('support.emails.financial')),
    );
    Mail::assertQueued(
        SupportTicketConfirmationMail::class,
        fn (SupportTicketConfirmationMail $mail): bool => $mail->hasTo($user->email),
    );
});

it('requires category, subject and description', function (): void {
    actingAsCompanyOwner();

    livewire(CreateSupportTicket::class)
        ->fillForm([
            'category' => null,
            'subject' => null,
            'description' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'category' => 'required',
            'subject' => 'required',
            'description' => 'required',
        ]);
});

it('refuses a subject longer than the limit', function (): void {
    actingAsCompanyOwner();

    livewire(CreateSupportTicket::class)
        ->fillForm([
            'category' => SupportTicketCategoryEnum::Bug->value,
            'subject' => str_repeat('a', SupportTicket::SUBJECT_MAX_LENGTH + 1),
            'description' => 'y',
        ])
        ->call('create')
        ->assertHasFormErrors(['subject' => 'max']);
});

it('does not allow editing or deleting tickets', function (): void {
    actingAsCompanyOwner();

    expect(SupportTicketResource::canEdit(new SupportTicket))->toBeFalse()
        ->and(SupportTicketResource::canDelete(new SupportTicket))->toBeFalse()
        ->and(SupportTicketResource::canDeleteAny())->toBeFalse();
});

it('only lists tickets owned by the current user', function (): void {
    $user = actingAsCompanyOwner();
    $company = filament()->getTenant();

    $mine = SupportTicket::query()->create([
        'channel' => TicketChannelEnum::PanelApp,
        'protocol' => 'SUP-2026-0001',
        'user_id' => $user->getKey(),
        'company_id' => $company?->getKey(),
        'category' => SupportTicketCategoryEnum::Bug,
        'subject' => 'meu',
        'description' => 'd',
        'status' => SupportTicketStatusEnum::Pending,
        'environment' => 'testing',
    ]);

    $other = User::factory()->employee()->create();
    SupportTicket::query()->create([
        'channel' => TicketChannelEnum::PanelApp,
        'protocol' => 'SUP-2026-0002',
        'user_id' => $other->getKey(),
        'company_id' => $company?->getKey(),
        'category' => SupportTicketCategoryEnum::Bug,
        'subject' => 'de outro',
        'description' => 'd',
        'status' => SupportTicketStatusEnum::Pending,
        'environment' => 'testing',
    ]);

    $visible = SupportTicketResource::getEloquentQuery()->pluck('id');

    expect($visible)->toHaveCount(1)
        ->and($visible->first())->toBe($mine->getKey());
});

it('lists the user own tickets regardless of company tenancy', function (): void {
    $user = actingAsCompanyOwner();

    // A ticket opened as a guest and attached to the user by email carries no company_id.
    // The listing is scoped only by user_id, so it must surface outside the current tenant.
    $guestTicket = SupportTicket::query()->create([
        'channel' => TicketChannelEnum::PanelApp,
        'protocol' => 'SUP-2026-0003',
        'user_id' => $user->getKey(),
        'company_id' => null,
        'category' => SupportTicketCategoryEnum::Bug,
        'subject' => 'aberto como visitante',
        'description' => 'd',
        'status' => SupportTicketStatusEnum::Pending,
        'environment' => 'testing',
    ]);

    $visible = SupportTicketResource::getEloquentQuery()->pluck('id');

    expect($visible)->toContain($guestTicket->getKey());
});

it('records the requester as the author when they close a ticket', function (): void {
    $user = actingAsCompanyOwner();

    $ticket = SupportTicket::factory()->create([
        'user_id' => $user->getKey(),
        'company_id' => filament()->getTenant()?->getKey(),
        'status' => SupportTicketStatusEnum::InProgress,
    ]);

    livewire(ListSupportTickets::class)
        ->callTableAction('close', $ticket)
        ->assertNotified();

    assertDatabaseHas(SupportTicketStatusChange::class, [
        'support_ticket_id' => $ticket->getKey(),
        'from_status' => SupportTicketStatusEnum::InProgress->value,
        'to_status' => SupportTicketStatusEnum::Closed->value,
        'source' => TicketStatusChangeSourceEnum::Requester->value,
        'actor_user_id' => $user->getKey(),
        'reason' => null,
    ]);
});
