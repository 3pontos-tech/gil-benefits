<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint;

use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use Illuminate\Http\Client\RequestException;

/**
 * Leva o lead do site ao Clint. Toda chamada sai do servidor, com o api-token.
 */
final readonly class ClintLeadCrm implements LeadCrm
{
    public function __construct(private ClintClient $client) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * @throws RequestException
     */
    public function syncContact(LeadData $lead): string
    {
        $response = $this->client->request()
            ->post('/v1/contacts', [
                'name' => $lead->name,
                'ddi' => $lead->ddi,
                'phone' => $lead->phone,
                'email' => $lead->email,
            ])
            ->throw();

        return (string) $response->json('id');
    }
}
