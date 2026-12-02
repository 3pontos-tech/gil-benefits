<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Contracts;

use TresPontosTech\Leads\DTOs\LeadData;

interface LeadCrm
{
    public function isConfigured(): bool;

    public function hasFunnel(): bool;

    public function syncContact(LeadData $lead): string;

    public function openDeal(LeadData $lead, string $contactId): string;

    public function requestContact(LeadData $lead, string $dealId): void;
}
