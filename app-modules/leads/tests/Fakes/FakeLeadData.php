<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Tests\Fakes;

use TresPontosTech\Leads\DTOs\LeadData;

final class FakeLeadData
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function make(array $overrides = []): LeadData
    {
        return new LeadData(...[
            'submissionId' => '6f1c0f0e-9a5e-4a63-9d6b-0f2d8c1f9a11',
            'name' => 'Maria Souza',
            'email' => 'maria@empresa.com',
            'ddi' => '55',
            'phone' => '11912345678',
            'answers' => ['profile' => 'company', 'team_size' => '16-30', 'contact_window' => 'morning'],
            'attribution' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc'],
            'originPage' => '/para-empresas',
            'originLabel' => 'Fale com nosso time',
            ...$overrides,
        ]);
    }
}
