<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Jobs;

use Illuminate\Support\Facades\Log;
use Throwable;
use TresPontosTech\Leads\Contracts\LeadCrm;
use TresPontosTech\Leads\DTOs\LeadData;
use TresPontosTech\Leads\Enums\ContactWindowEnum;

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

            if ($this->lead->contactWindow() instanceof ContactWindowEnum) {
                dispatch(new CreateLeadActivity($this->lead, $dealId));
            }
        });
    }
}
