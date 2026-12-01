<?php

declare(strict_types=1);

use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use TresPontosTech\Appointments\Enums\AppointmentStatus;
use TresPontosTech\Appointments\Models\Appointment;
use TresPontosTech\Billing\Core\Enums\BillableTypeEnum;
use TresPontosTech\Billing\Core\Enums\CompanyPlanStatusEnum;
use TresPontosTech\Billing\Core\Models\CompanyPlan;
use TresPontosTech\Billing\Core\Models\Plan;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\Credits\Models\UserCredit;
use TresPontosTech\PanelApp\DTOs\PlanSummary;
use TresPontosTech\PanelApp\Enums\PlanStatus;
use TresPontosTech\PanelApp\Filament\Widgets\PlanCreditsWidget;
use TresPontosTech\Permissions\Roles;

use function Pest\Laravel\travelTo;
use function Pest\Livewire\livewire;

it('renders plan name, monthly allowance and available credits', function (): void {
    $employee = actingAsSubscribedEmployee(monthlyLimit: 4);

    UserCredit::factory()->available()->count(3)->create([
        'owner_id' => $employee->id,
        'holder_id' => $employee->id,
        'company_id' => filament()->getTenant()->getKey(),
    ]);

    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.title'))
        ->assertSee(__('panel-app::widgets.plan_credits.credits_card_title'))
        ->assertSee(__('panel-app::widgets.plan_credits.book_appointment'))
        ->assertSee(__('panel-app::widgets.plan_credits.monthly_appointments'))
        ->assertSee('3'); // créditos disponíveis
});

it('shows the holder name and the consultant of the latest appointment', function (): void {
    $employee = actingAsSubscribedEmployee();

    $appointment = Appointment::factory()
        ->withStatus(AppointmentStatus::Completed)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.holder'))
        ->assertSee(mb_strtoupper($employee->name))
        ->assertSee($appointment->consultant->name);
});

it('ignores cancelled appointments when naming the current consultant', function (): void {
    $employee = actingAsSubscribedEmployee();

    $kept = Appointment::factory()
        ->withStatus(AppointmentStatus::Completed)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId(), 'appointment_at' => now()->subWeek()]);

    // Mais recente, porem cancelada: nao representa vinculo com consultor.
    Appointment::factory()
        ->withStatus(AppointmentStatus::Cancelled)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId(), 'appointment_at' => now()->subDay()]);

    expect(livewire(PlanCreditsWidget::class)->assertOk()->viewData('consultantName'))
        ->toBe($kept->consultant->name);
});

it('falls back to a placeholder when no consultant has been assigned yet', function (): void {
    actingAsSubscribedEmployee();

    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.no_consultant'));
});

it('counts only credits of the current tenant', function (): void {
    $employee = actingAsEmployee();
    $tenant = filament()->getTenant();

    UserCredit::factory()->available()->count(2)->create([
        'owner_id' => $employee->id,
        'holder_id' => $employee->id,
        'company_id' => $tenant->getKey(),
    ]);

    // Crédito do mesmo usuário em outra empresa: fora do total do cartão,
    // como já acontece na página "Meus Créditos".
    UserCredit::factory()->available()->create([
        'owner_id' => $employee->id,
        'holder_id' => $employee->id,
        'company_id' => Company::factory()->create()->getKey(),
    ]);

    expect(livewire(PlanCreditsWidget::class)->assertOk()->viewData('creditsTotal'))->toBe(2);
});

it('leaves out a credit past its validity, as booking does', function (): void {
    $employee = actingAsEmployee();
    $tenant = filament()->getTenant();

    UserCredit::factory()->available()->create([
        'owner_id' => $employee->id,
        'holder_id' => $employee->id,
        'company_id' => $tenant->getKey(),
        'expires_at' => now()->subHour(),
    ]);

    expect(livewire(PlanCreditsWidget::class)->assertOk()->viewData('creditsTotal'))->toBe(0);
});

it('counts credits from both origins in the card total', function (): void {
    $employee = actingAsEmployee(); // CompanyPlan ativo
    $tenant = filament()->getTenant();

    // 2 comprados pelo próprio colaborador (owner = ele)
    UserCredit::factory()->available()->count(2)->create([
        'owner_id' => $employee->id,
        'holder_id' => $employee->id,
        'company_id' => $tenant->getKey(),
    ]);

    // 5 comprados pela empresa e alocados a ele (owner = dono da empresa)
    UserCredit::factory()->available()->count(5)->create([
        'owner_id' => $tenant->user_id,
        'holder_id' => $employee->id,
        'company_id' => $tenant->getKey(),
    ]);

    // O cartão mostra só o total disponível para o cliente, sem separar origem.
    livewire(PlanCreditsWidget::class)
        ->assertOk()
        ->assertSee(__('panel-app::widgets.plan_credits.credits_available'))
        ->assertSeeText('7')
        ->assertDontSeeText('2 seus')
        ->assertDontSeeText('5 da empresa');
});

it('reaches the plan name through the access-plan modal', function (): void {
    $employee = actingAsEmployee();

    $companyPlan = CompanyPlan::query()
        ->whereIn('company_id', $employee->companies()->select('companies.id'))
        ->with('plan')
        ->first();

    $component = livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.access_plan'))
        ->assertActionVisible('viewPlan');

    expect($component->instance()->viewPlanAction()->getModalHeading())
        ->toBe($companyPlan->plan->name);
});

it('exposes the view-plan action and renders description and features in the modal partial', function (): void {
    actingAsEmployee(); // CompanyPlan: 1 consulta/mês

    $component = livewire(PlanCreditsWidget::class)
        ->assertActionVisible('viewPlan');

    $action = $component->instance()->viewPlanAction();

    expect($action->getModalWidth())->toBe(Width::Medium)
        ->and($action->getModalCancelAction())->toBeNull();

    $plan = new PlanSummary(
        name: 'Plano X',
        status: PlanStatus::Active,
        description: 'Descrição do plano de teste',
        monthlyLimit: 1,
        features: [trans_choice('panel-app::widgets.plan_details.monthly_appointments', 1, ['count' => 1])],
    );

    $html = view('filament.app.widgets.partials.plan-details', ['plan' => $plan])->render();

    expect($html)
        ->toContain('Descrição do plano de teste')
        ->toContain(trans_choice('panel-app::widgets.plan_details.monthly_appointments', 1, ['count' => 1]));
});

it('shows the plan subtitle and lists each benefit line in the plan modal', function (): void {
    $employee = actingAsSubscribedEmployee(monthlyLimit: 2);
    $employee->subscriptions()->sole()->price->plan->update([
        'description' => "Cuidado financeiro no seu ritmo\nAtendimento individual com planejador financeiro\nAcesso ao Canal de Produtos",
    ]);

    livewire(PlanCreditsWidget::class)
        ->mountAction('viewPlan')
        ->assertSeeInOrder([
            '<p>Cuidado financeiro no seu ritmo<',
            'Acesso ao WhatsApp',
            'Atendimento individual com planejador financeiro',
            'Acesso ao Canal de Produtos',
        ], false);
});

it('lists every applicable block reason at once', function (): void {
    $employee = actingAsEmployee(); // CompanyPlan: 1 consulta/mês, sem créditos

    Appointment::factory()
        ->withStatus(AppointmentStatus::Active)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

    livewire(PlanCreditsWidget::class)
        ->assertOk()
        ->assertSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
        ->assertSeeText(__('appointments::resources.appointments.booking_block.no_appointments_available'));
});

it('shows only the ongoing reason when the user still has quota', function (): void {
    $employee = actingAsSubscribedEmployee(monthlyLimit: 4);

    Appointment::factory()
        ->withStatus(AppointmentStatus::Active)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

    livewire(PlanCreditsWidget::class)
        ->assertOk()
        ->assertSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
        ->assertDontSeeText(__('appointments::resources.appointments.booking_block.no_appointments_available'));
});

it('checks ongoing-appointment eligibility with a single query', function (): void {
    $employee = actingAsEmployee();

    Appointment::factory()
        ->withStatus(AppointmentStatus::Active)
        ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

    $ongoingChecks = 0;
    DB::listen(function ($query) use (&$ongoingChecks): void {
        $sql = strtolower($query->sql);
        if (str_contains($sql, 'appointments') && str_contains($sql, 'not in')) {
            ++$ongoingChecks;
        }
    });

    livewire(PlanCreditsWidget::class)->assertOk();

    // canCreateAppointment e blockReasons compartilham o mesmo resultado, sem duplicar a query.
    expect($ongoingChecks)->toBe(1);
});

describe('appointment guard', function (): void {
    it('blocks booking with company plan and allows after cancellation', function (): void {
        $employee = actingAsEmployee();
        $appointment = Appointment::factory()
            ->withStatus(AppointmentStatus::Active)
            ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
            ->mountAction('scheduleAppointment')
            ->assertNotified(__('panel-app::resources.appointments.booking.cannot_book_now'))
            ->assertActionNotMounted();

        $appointment->update(['status' => AppointmentStatus::Cancelled]);

        travelTo(now()->addMinutes(2));
        $employee->refresh();

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertDontSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
            ->mountAction('scheduleAppointment')
            ->assertActionMounted('scheduleAppointment');
    });

    it('disables the booking button and unbinds the action when the user cannot book', function (): void {
        $employee = actingAsSubscribedEmployee();
        $appointment = Appointment::factory()
            ->withStatus(AppointmentStatus::Active)
            ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertSeeHtml('fi-btn fi-disabled')
            ->assertDontSee("mountAction('scheduleAppointment')", false);

        $appointment->update(['status' => AppointmentStatus::Cancelled]);
        travelTo(now()->addMinutes(2));
        $employee->refresh();

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertSee("mountAction('scheduleAppointment')", false)
            ->assertDontSeeHtml('fi-btn fi-disabled');
    });

    it('blocks booking with subscription and allows after cancellation', function (): void {
        $employee = actingAsSubscribedEmployee();
        $appointment = Appointment::factory()
            ->withStatus(AppointmentStatus::Active)
            ->create(['user_id' => $employee->getKey(), 'company_id' => $employee->employerCompanyId()]);

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
            ->mountAction('scheduleAppointment')
            ->assertNotified(__('panel-app::resources.appointments.booking.cannot_book_now'))
            ->assertActionNotMounted();

        $appointment->update(['status' => AppointmentStatus::Cancelled]);

        travelTo(now()->addMinutes(2));
        $employee->refresh();

        livewire(PlanCreditsWidget::class)
            ->assertOk()
            ->assertDontSeeText(__('appointments::resources.appointments.booking_block.ongoing_appointment'))
            ->mountAction('scheduleAppointment')
            ->assertActionMounted('scheduleAppointment');
    });
});

it('describes the plan of the selected tenant when the user has two contractual plans', function (): void {
    $employee = actingAsEmployee(); // tenant ativo: CompanyPlan de 1 consulta/mês

    $tenantPlanName = CompanyPlan::query()
        ->whereIn('company_id', $employee->companies()->select('companies.id'))
        ->with('plan')
        ->firstOrFail()
        ->plan
        ->name;

    $otherCompany = Company::factory()->create();
    $otherCompany->employees()->attach($employee->getKey(), ['role' => Roles::CompanyManager->value]);

    $otherPlan = Plan::factory()->createOne([
        'name' => 'Plano da outra empresa',
        'type' => BillableTypeEnum::User->value,
        'active' => true,
    ]);

    CompanyPlan::query()->create([
        'company_id' => $otherCompany->getKey(),
        'plan_id' => $otherPlan->getKey(),
        'status' => CompanyPlanStatusEnum::Active->value,
        'monthly_appointments_per_employee' => 7,
        'starts_at' => now()->subMonths(3),
        'seats' => 10,
    ]);

    // O plano descrito tem que ser o mesmo de onde o saldo sai, senão o card
    // mostra o teto de um contrato ao lado do saldo de outro.
    $component = livewire(PlanCreditsWidget::class)->assertSuccessful();

    expect($component->instance()->viewPlanAction()->getModalHeading())
        ->toBe($tenantPlanName)
        ->not->toBe('Plano da outra empresa');
});

it('shows the renewal date of the current cycle', function (): void {
    travelTo('2026-09-15 10:00');
    $employee = actingAsEmployee();

    CompanyPlan::query()
        ->whereIn('company_id', $employee->companies()->select('companies.id'))
        ->update(['starts_at' => '2026-03-10']);

    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.renews_at', ['date' => '10/10']));
});

it('clamps the renewal date shown for a short month', function (): void {
    travelTo('2026-02-10 10:00');
    $employee = actingAsEmployee();

    CompanyPlan::query()
        ->whereIn('company_id', $employee->companies()->select('companies.id'))
        ->update(['starts_at' => '2026-01-31']);

    // Ciclo 31/jan–28/fev: a tela tem que usar o mesmo clamp do cálculo.
    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertSee(__('panel-app::widgets.plan_credits.renews_at', ['date' => '28/02']));
});

it('omits the renewal date when there is no active plan', function (): void {
    $employee = actingAsEmployee();

    CompanyPlan::query()
        ->whereIn('company_id', $employee->companies()->select('companies.id'))
        ->update(['status' => CompanyPlanStatusEnum::Inactive->value]);

    livewire(PlanCreditsWidget::class)
        ->assertSuccessful()
        ->assertDontSee(__('panel-app::widgets.plan_credits.renews_at', ['date' => '']));
});
