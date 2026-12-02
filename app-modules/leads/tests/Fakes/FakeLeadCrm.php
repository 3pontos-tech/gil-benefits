<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Tests\Fakes;

use Throwable;
use TresPontosTech\Leads\Contracts\LeadCrm;
use TresPontosTech\Leads\DTOs\LeadData;

final class FakeLeadCrm implements LeadCrm
{
    /**
     * @var array{contact: int, deal: int, activity: int}
     */
    public array $calls = ['contact' => 0, 'deal' => 0, 'activity' => 0];

    /**
     * @param  array<string, Throwable>  $failures
     */
    public function __construct(
        private readonly bool $configured = true,
        private readonly bool $funnel = true,
        private readonly array $failures = [],
    ) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function hasFunnel(): bool
    {
        return $this->funnel;
    }

    public function syncContact(LeadData $lead): string
    {
        return $this->run('contact', 'contact-1');
    }

    public function openDeal(LeadData $lead, string $contactId): string
    {
        return $this->run('deal', 'deal-1');
    }

    public function requestContact(LeadData $lead, string $dealId): void
    {
        $this->run('activity', '');
    }

    /**
     * @param  'contact'|'deal'|'activity'  $step
     */
    private function run(string $step, string $result): string
    {
        ++$this->calls[$step];

        if (isset($this->failures[$step])) {
            throw $this->failures[$step];
        }

        return $result;
    }
}
