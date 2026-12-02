<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Jobs;

use Throwable;
use TresPontosTech\Leads\Contracts\LeadCrm;
use TresPontosTech\Leads\DTOs\LeadData;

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
