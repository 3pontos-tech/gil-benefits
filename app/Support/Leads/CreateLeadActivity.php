<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Throwable;

/**
 * Terceira etapa: o pedido de contato no deal, com o prazo derivado da janela que a pessoa
 * escolheu. É a primeira candidata a corte: se falhar, contato e deal seguem como estão.
 */
final class CreateLeadActivity extends LeadCrmJob
{
    public function __construct(LeadData $lead, public readonly string $dealId)
    {
        parent::__construct($lead);
    }

    /**
     * @throws Throwable
     */
    public function handle(LeadCrm $crm): void
    {
        $this->guard(fn () => $crm->requestContact($this->lead, $this->dealId));
    }
}
