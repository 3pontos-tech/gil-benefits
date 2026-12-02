<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use TresPontosTech\IntegrationClint\Exceptions\ContactNotVisibleYet;
use TresPontosTech\IntegrationClint\Exceptions\MissingClintId;
use TresPontosTech\Leads\Contracts\LeadCrm;
use TresPontosTech\Leads\DTOs\LeadData;
use TresPontosTech\Leads\Enums\ContactWindowEnum;
use TresPontosTech\Leads\Enums\LeadProfileEnum;
use TresPontosTech\Leads\Support\LeadAttribution;

final readonly class ClintLeadCrm implements LeadCrm
{
    private const int BAD_REQUEST = 400;

    private const int ACTIVITIES_NOT_AVAILABLE = 403;

    public function __construct(private ClintClient $client) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function hasFunnel(): bool
    {
        return $this->client->hasFunnel();
    }

    /**
     * @throws RequestException
     * @throws ContactNotVisibleYet
     * @throws MissingClintId
     */
    public function syncContact(LeadData $lead): string
    {
        $contact = $this->findExisting($lead) ?? $this->create($lead);
        $contactId = (string) $contact['id'];

        if (! ($contact['created'] ?? false)) {
            $this->update($contact, $lead);
        }

        $this->tag($contactId, $lead);

        return $contactId;
    }

    /**
     * @throws RequestException
     * @throws MissingClintId
     */
    public function openDeal(LeadData $lead, string $contactId): string
    {
        $open = $this->client->request()
            ->get('/v1/deals', [
                'limit' => 1,
                'contact_id' => $contactId,
                'origin_id' => $this->client->originId(),
                'status' => 'OPEN',
            ])
            ->throw()
            ->json('data.0.id');

        if (filled($open)) {
            return (string) $open;
        }

        $payload = array_filter([
            'origin_id' => $this->client->originId(),
            'stage_id' => $this->client->stageId(),
            'contact_id' => $contactId,
            'user_id' => $this->client->userId(),
            'fields' => $this->attributionFields($lead),
        ], fn (mixed $value): bool => $value !== [] && $value !== null);

        return $this->createdId($this->client->request()->post('/v1/deals', $payload)->throw());
    }

    /**
     * @throws RequestException
     */
    public function requestContact(LeadData $lead, string $dealId): void
    {
        $window = $lead->contactWindow();

        if (! $window instanceof ContactWindowEnum) {
            return;
        }

        $response = $this->client->request()->post('/v2/activities', [
            'deal_id' => $dealId,
            'type' => $this->client->activityType()->value,
            'title' => 'Pedido de contato (preferência: ' . $window->preference() . ')',
            'content' => 'A pessoa pediu contato pelo site e prefere ' . $window->preference() . '. Isso é uma preferência: não é um horário combinado.',
            'due_at' => $window->dueAt(now())->toIso8601String(),
        ]);

        if ($response->status() === self::ACTIVITIES_NOT_AVAILABLE) {
            Log::warning('A conta do Clint não tem o recurso de atividades (HTTP 403); o pedido de contato foi pulado.', [
                ...$lead->logContext(),
                'deal_id' => $dealId,
            ]);

            return;
        }

        $response->throw();
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws RequestException
     */
    private function findExisting(LeadData $lead): ?array
    {
        $byEmail = $this->searchByEmail($lead);
        $byPhone = $this->search(['ddi' => $lead->ddi, 'phone' => $lead->phone]);

        if ($byEmail !== null && $byPhone !== null && $byEmail['id'] !== $byPhone['id']) {
            Log::warning('No Clint, o e-mail e o telefone do lead pertencem a contatos diferentes; o e-mail prevaleceu.', [
                ...$lead->logContext(),
                'email_contact_id' => $byEmail['id'],
                'phone_contact_id' => $byPhone['id'],
            ]);
        }

        return $byEmail ?? $byPhone;
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws RequestException
     */
    private function searchByEmail(LeadData $lead): ?array
    {
        return $this->search(
            ['email' => $lead->email],
            fn (array $contact): bool => strcasecmp((string) ($contact['email'] ?? ''), $lead->email) === 0,
        );
    }

    /**
     * @param  array<string, string>  $filters
     * @param  (callable(array<string, mixed>): bool)|null  $accept
     * @return array<string, mixed>|null
     *
     * @throws RequestException
     */
    private function search(array $filters, ?callable $accept = null): ?array
    {
        $contacts = $this->client->request()
            ->get('/v1/contacts', ['limit' => 5, ...$filters])
            ->throw()
            ->json('data', []);

        foreach ($contacts as $contact) {
            if (is_array($contact) && ($accept === null || $accept($contact))) {
                return $contact;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ContactNotVisibleYet
     * @throws MissingClintId
     */
    private function create(LeadData $lead): array
    {
        $response = $this->client->request()->post('/v1/contacts', array_filter([
            'name' => $lead->name,
            'ddi' => $lead->ddi,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'fields' => [...$this->answerFields($lead), ...$this->attributionFields($lead)],
        ], fn (mixed $value): bool => $value !== []));

        if ($response->status() === self::BAD_REQUEST) {
            $existing = $this->searchByEmail($lead);
            if ($existing !== null) {
                return $existing;
            }

            throw_if(str_contains(mb_strtolower((string) $response->json('message')), 'email already exists'), ContactNotVisibleYet::class, 'O Clint já tem este e-mail, mas a busca ainda não o devolve.');
        }

        return ['id' => $this->createdId($response->throw()), 'created' => true];
    }

    /**
     * @throws MissingClintId
     */
    private function createdId(Response $response): string
    {
        $id = $response->json('data.id') ?? $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new MissingClintId('O Clint respondeu ' . $response->status() . ' sem o id do registro criado.');
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $contact
     *
     * @throws RequestException
     */
    private function update(array $contact, LeadData $lead): void
    {
        $existingFields = is_array($contact['fields'] ?? null) ? $contact['fields'] : [];
        $keepsCampaign = LeadAttribution::isCampaign($existingFields);

        if ($keepsCampaign && LeadAttribution::isCampaign($lead->attribution)) {
            Log::info('O contato já tinha campanha de origem no Clint; o primeiro toque foi mantido.', [
                ...$lead->logContext(),
                'contact_id' => $contact['id'],
                'new_attribution' => $lead->attribution,
            ]);
        }

        $payload = array_filter([
            'fields' => [...$this->answerFields($lead), ...($keepsCampaign ? [] : $this->attributionFields($lead))],
            'email' => blank($contact['email'] ?? null) ? $lead->email : null,
        ], fn (mixed $value): bool => $value !== [] && $value !== null);

        if ($payload !== []) {
            $this->client->request()->post('/v1/contacts/' . $contact['id'], $payload)->throw();
        }
    }

    /**
     * @throws RequestException
     */
    private function tag(string $contactId, LeadData $lead): void
    {
        $tags = array_values(array_filter([
            config('clint.tags.site'),
            $lead->profile() instanceof LeadProfileEnum ? config('clint.tags.profile.' . $lead->profile()->value) : null,
        ], is_string(...)));

        if ($tags !== []) {
            $this->client->request()->post('/v1/contacts/' . $contactId . '/tags', $tags)->throw();
        }
    }

    /**
     * @return array<string, string>
     */
    private function answerFields(LeadData $lead): array
    {
        $map = config()->array('clint.contact_fields');

        $values = [
            'profile' => $lead->profile()?->getLabel(),
            'team_size' => $lead->teamSize()?->getLabel(),
            'contact_window' => $lead->contactWindow()?->getLabel(),
            'origin_page' => $lead->originPage,
            'origin_label' => $lead->originLabel,
        ];

        $fields = [];

        foreach ($values as $key => $value) {
            if (filled($value) && filled($map[$key] ?? null)) {
                $fields[(string) $map[$key]] = $value;
            }
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private function attributionFields(LeadData $lead): array
    {
        return array_filter(
            array_intersect_key($lead->attribution, array_flip(LeadAttribution::PARAMETERS)),
            filled(...),
        );
    }
}
