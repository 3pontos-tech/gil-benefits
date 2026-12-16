<?php

namespace TresPontosTech\PanelConsultant\Filament\Widgets;

use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use TresPontosTech\Appointments\Models\Appointment;
use TresPontosTech\PanelConsultant\Filament\Resources\Appointments\Tables\AppointmentsTable;

class ConsultantAppointmentHistoryWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function getHeading(): ?string
    {
        return __('panel-app::widgets.appointment_history.heading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('panel-app::widgets.appointment_history.heading'))
            ->query(
                Appointment::query()
                    ->whereIn('consultant_id', auth()->user()->consultant()->select('id'))
                    ->latest('appointment_at')
                    ->limit(5)
            )
            ->columns(AppointmentsTable::columns())
            ->paginated(false);
    }
}
