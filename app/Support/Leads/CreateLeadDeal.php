<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Segunda etapa: o deal, na origem do site e no estágio de entrada. Sem origem e estágio
 * configurados a etapa é pulada com aviso, e o contato já criado não é afetado.
 */
final class CreateLeadDeal extends LeadCrmJob
{
    public function __construct(LeadData $lead, public readonly string $contactId)
    {
        parent::__construct($lead);
    }

    /**
     * @throws Throwable
     */
    public function handle(LeadCrm $crm): void
    {
        if (! $crm->hasFunnel()) {
            Log::warning('O funil do CRM (origem e estágio) não está configurado; o deal e a atividade foram pulados.', $this->lead->logContext());

            return;
        }

        $this->guard(function () use ($crm): void {
            $dealId = $crm->openDeal($this->lead, $this->contactId);

            if (ContactWindow::isKnown($this->lead->answers['contact_window'] ?? '')) {
                dispatch(new CreateLeadActivity($this->lead, $dealId));
            }
        });
    }
}
