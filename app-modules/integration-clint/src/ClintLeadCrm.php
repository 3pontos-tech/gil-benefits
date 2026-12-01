<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint;

use App\Support\Leads\ContactWindow;
use App\Support\Leads\LeadAttribution;
use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use App\Support\Leads\LeadQuiz;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use TresPontosTech\IntegrationClint\Exceptions\ContactNotVisibleYet;

/**
 * Leva o lead do site ao Clint. Toda chamada sai do servidor, com o api-token.
 *
 * O Clint não tem upsert, então a decisão é nossa (comportamento medido na conta real):
 * busca por e-mail e por telefone; se achou, atualiza só os campos; se não, cria.
 * E-mail repetido na criação responde 400, telefone repetido é aceito, e um campo que não
 * existe na conta é descartado em silêncio.
 *
 * Atribuição: primeiro toque. Quem já tem campanha registrada no contato não a perde; o
 * toque novo vai para o log, nunca é descartado em silêncio. As respostas do quiz, ao
 * contrário, são sempre as mais recentes.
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
     * @throws ContactNotVisibleYet
     */
    public function syncContact(LeadData $lead): string
    {
        $contact = $this->findExisting($lead);

        if ($contact === null) {
            $contact = $this->create($lead);
        }

        $contactId = (string) $contact['id'];

        if (! ($contact['created'] ?? false)) {
            $this->update($contact, $lead);
        }

        $this->tag($contactId, $lead);

        return $contactId;
    }

    public function hasFunnel(): bool
    {
        return $this->client->hasFunnel();
    }

    /**
     * Não manda `name`: no Clint o nome do deal é o do contato, e mandar um nome renomearia a
     * pessoa. A origem do site já identifica o deal no funil; a campanha vai nos campos.
     *
     * @throws RequestException
     */
    public function openDeal(LeadData $lead, string $contactId): string
    {
        // A API aceita um segundo deal para o mesmo contato, então a regra de recorrência é nossa.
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

        return (string) $this->client->request()->post('/v1/deals', $payload)->throw()->json('data.id');
    }

    /**
     * O pedido de contato no deal. O título e o texto dizem que a janela é preferência e não um
     * horário combinado; o prazo é o início da janela no próximo dia útil.
     *
     * @throws RequestException
     */
    public function requestContact(LeadData $lead, string $dealId): void
    {
        $window = $lead->answers['contact_window'] ?? '';

        if (! ContactWindow::isKnown($window)) {
            return;
        }

        $label = ContactWindow::label($window);

        $response = $this->client->request()->post('/v2/activities', [
            'deal_id' => $dealId,
            'type' => config()->string('clint.activity.type'),
            'title' => 'Pedido de contato (preferência: ' . $label . ')',
            'content' => 'A pessoa pediu contato pelo site e prefere ' . $label . '. Isso é uma preferência: não é um horário combinado.',
            'due_at' => ContactWindow::dueAt($window, now())->toIso8601String(),
        ]);

        // Sem a flag ACTIVITIES_API ou o escopo activities:write a API responde 403: a etapa é
        // pulada, e o contato e o deal já criados seguem como estão.
        if ($response->status() === 403) {
            Log::warning('A conta do Clint não tem o recurso de atividades (HTTP 403); o pedido de contato foi pulado.', [
                ...$lead->logContext(),
                'deal_id' => $dealId,
            ]);

            return;
        }

        $response->throw();
    }

    /**
     * O e-mail prevalece sobre o telefone; se apontam para contatos diferentes, registra.
     *
     * @return array<string, mixed>|null
     */
    private function findExisting(LeadData $lead): ?array
    {
        $byEmail = $this->search(['email' => $lead->email], fn (array $contact): bool => strcasecmp((string) ($contact['email'] ?? ''), $lead->email) === 0);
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

        if ($response->status() === 400 && str_contains(mb_strtolower((string) $response->json('message')), 'email already exists')) {
            // Outro envio criou este e-mail agora há pouco e a busca ainda não o vê.
            $contact = $this->search(['email' => $lead->email], fn (array $found): bool => strcasecmp((string) ($found['email'] ?? ''), $lead->email) === 0);

            return $contact ?? throw new ContactNotVisibleYet('O Clint já tem este e-mail, mas a busca ainda não o devolve.');
        }

        return ['id' => $response->throw()->json('data.id'), 'created' => true];
    }

    /**
     * @param  array<string, mixed>  $contact
     *
     * @throws RequestException
     */
    private function update(array $contact, LeadData $lead): void
    {
        $existingFields = is_array($contact['fields'] ?? null) ? $contact['fields'] : [];
        $hasCampaign = collect(LeadAttribution::PARAMETERS)->contains(fn (string $key): bool => filled($existingFields[$key] ?? null));

        if ($hasCampaign && $this->attributionFields($lead) !== []) {
            Log::info('O contato já tinha campanha de origem no Clint; o primeiro toque foi mantido.', [
                ...$lead->logContext(),
                'contact_id' => $contact['id'],
                'new_attribution' => $lead->attribution,
            ]);
        }

        $payload = array_filter([
            'fields' => [...$this->answerFields($lead), ...($hasCampaign ? [] : $this->attributionFields($lead))],
            // Só preenche o e-mail se o contato (achado pelo telefone) não tinha.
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
        $profile = $lead->answers['profile'] ?? null;

        $tags = array_values(array_filter([
            config('clint.tags.site'),
            $profile === null ? null : config('clint.tags.profile.' . $profile),
        ], is_string(...)));

        if ($tags !== []) {
            $this->client->request()->post('/v1/contacts/' . $contactId . '/tags', $tags)->throw();
        }
    }

    /**
     * Respostas do quiz e de onde o lead veio, nas chaves de campo do Clint. Campo sem valor
     * não é enviado.
     *
     * @return array<string, string>
     */
    private function answerFields(LeadData $lead): array
    {
        $map = config()->array('clint.contact_fields');

        $values = [
            'profile' => $this->label('profile', $lead->answers['profile'] ?? null),
            'team_size' => $this->label('team_size', $lead->answers['team_size'] ?? null),
            'contact_window' => $this->label('contact_window', $lead->answers['contact_window'] ?? null),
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
     * Os oito parâmetros de campanha da entrada, só os que têm valor.
     *
     * @return array<string, string>
     */
    private function attributionFields(LeadData $lead): array
    {
        return array_filter(
            array_intersect_key($lead->attribution, array_flip(LeadAttribution::PARAMETERS)),
            filled(...),
        );
    }

    /**
     * No CRM a resposta lê melhor pelo rótulo ("RH ou gestor de uma empresa") do que pelo valor.
     */
    private function label(string $stepKey, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $step = collect(LeadQuiz::steps())->firstWhere('key', $stepKey);

        return collect($step['options'] ?? [])->firstWhere('value', $value)['label'] ?? $value;
    }
}
