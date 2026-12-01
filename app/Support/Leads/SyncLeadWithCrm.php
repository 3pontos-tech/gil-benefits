<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Primeira etapa: o contato. O deal e a atividade saem em jobs próprios, então uma falha
 * neles não recria nem duplica o contato.
 */
final class SyncLeadWithCrm extends LeadCrmJob
{
    /**
     * @throws Throwable
     */
    public function handle(LeadCrm $crm): void
    {
        if (! $crm->isConfigured()) {
            Log::warning('O CRM de leads não está configurado; o lead não foi enviado.', $this->lead->logContext());

            return;
        }

        $this->guard(function () use ($crm): void {
            $contactId = $crm->syncContact($this->lead);

            dispatch(new CreateLeadDeal($this->lead, $contactId));
        });
    }
}
