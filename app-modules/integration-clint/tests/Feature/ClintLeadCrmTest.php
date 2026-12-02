<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use TresPontosTech\IntegrationClint\ClintLeadCrm;
use TresPontosTech\IntegrationClint\Exceptions\ContactNotVisibleYet;
use TresPontosTech\IntegrationClint\Exceptions\MissingClintId;
use TresPontosTech\Leads\Contracts\LeadCrm;
use TresPontosTech\Leads\DTOs\LeadData;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'clint.api_token' => 'token-de-teste',
        'clint.base_url' => 'https://clint.test',
        'clint.origin_id' => 'origin-1',
        'clint.stage_id' => 'stage-1',
        'clint.activity.type' => 'TASK',
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function clintTestLead(array $overrides = []): LeadData
{
    return FakeLeadData::make($overrides);
}

/**
 * @param  array{byEmail?: list<array<string, mixed>>, byPhone?: list<array<string, mixed>>, create?: array{0: int, 1: array<string, mixed>}, openDeals?: list<array<string, mixed>>, dealCreate?: array{0: int, 1: array<string, mixed>}, activity?: array{0: int, 1: array<string, mixed>}}  $world
 */
function fakeClint(array $world = []): void
{
    [$createStatus, $createBody] = $world['create'] ?? [201, ['status' => 201, 'data' => ['id' => 'novo-1']]];
    [$dealStatus, $dealBody] = $world['dealCreate'] ?? [201, ['status' => 201, 'data' => ['id' => 'deal-1']]];
    [$activityStatus, $activityBody] = $world['activity'] ?? [201, ['status' => 201, 'data' => ['id' => 'atividade-1']]];

    Http::fake([
        'clint.test/v1/contacts/*/tags' => Http::response(null, 204),
        'clint.test/v1/contacts?*email=*' => Http::response(['status' => 200, 'data' => $world['byEmail'] ?? []]),
        'clint.test/v1/contacts?*phone=*' => Http::response(['status' => 200, 'data' => $world['byPhone'] ?? []]),
        'clint.test/v1/contacts/*' => Http::response(['status' => 200, 'data' => ['id' => 'atualizado']]),
        'clint.test/v1/contacts' => Http::response($createBody, $createStatus),
        'clint.test/v1/deals?*' => Http::response(['status' => 200, 'data' => $world['openDeals'] ?? []]),
        'clint.test/v1/deals' => Http::response($dealBody, $dealStatus),
        'clint.test/v2/activities' => Http::response($activityBody, $activityStatus),
    ]);
}

/**
 * @return list<array{query: array<string, mixed>, body: array<mixed>}>
 */
function clintCalls(string $method, string $pathPattern): array
{
    return Http::recorded(fn (Request $request): bool => $request->method() === $method
        && preg_match($pathPattern, (string) parse_url($request->url(), PHP_URL_PATH)) === 1)
        ->map(function (array $pair): array {
            parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

            return ['query' => $query, 'body' => $pair[0]->data()];
        })
        ->values()
        ->all();
}

it('is what the site resolves as the lead CRM', function (): void {
    expect(resolve(LeadCrm::class))->toBeInstanceOf(ClintLeadCrm::class);
});

it('creates the contact on the first fill with the answers, the campaign and the tags', function (): void {
    fakeClint();

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('novo-1');

    $creates = clintCalls('POST', '#^/v1/contacts$#');

    expect($creates)->toHaveCount(1)
        ->and($creates[0]['body'])->toBe([
            'name' => 'Maria Souza',
            'ddi' => '55',
            'phone' => '11912345678',
            'email' => 'maria@empresa.com',
            'fields' => [
                'perfil' => 'RH ou gestor de uma empresa',
                'tamanho_do_time' => 'De 16 a 30 pessoas',
                'melhor_momento' => 'Manhã',
                'pagina_de_origem' => '/para-empresas',
                'botao_de_origem' => 'Fale com nosso time',
                'utm_source' => 'google',
                'utm_medium' => 'cpc',
                'gclid' => 'Cj0KCQiA-abc',
            ],
        ]);

    $tags = clintCalls('POST', '#^/v1/contacts/novo-1/tags$#');

    expect($tags)->toHaveCount(1)
        ->and($tags[0]['body'])->toBe(['site-flamma', 'empresa']);
});

it('searches by email and by phone before it creates', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    $searches = clintCalls('GET', '#^/v1/contacts$#');

    expect($searches)->toHaveCount(2)
        ->and($searches[0]['query'])->toMatchArray(['email' => 'maria@empresa.com', 'limit' => '5'])
        ->and($searches[1]['query'])->toMatchArray(['ddi' => '55', 'phone' => '11912345678', 'limit' => '5']);
});

it('updates the existing contact on the second fill with the same email instead of creating', function (): void {
    fakeClint(['byEmail' => [['id' => 'c-1', 'email' => 'Maria@Empresa.com', 'fields' => []]]]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-1');

    expect(clintCalls('POST', '#^/v1/contacts$#'))->toBeEmpty();

    $updates = clintCalls('POST', '#^/v1/contacts/c-1$#');

    expect($updates)->toHaveCount(1)
        ->and($updates[0]['body']['fields'])->toMatchArray([
            'perfil' => 'RH ou gestor de uma empresa',
            'melhor_momento' => 'Manhã',
            'utm_source' => 'google',
        ])
        ->and(clintCalls('POST', '#^/v1/contacts/c-1/tags$#'))->toHaveCount(1);
});

it('updates the contact found by phone when the email is a different one, without replacing its email', function (): void {
    fakeClint(['byPhone' => [['id' => 'c-2', 'email' => 'outro@empresa.com', 'fields' => []]]]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-2');

    expect(clintCalls('POST', '#^/v1/contacts$#'))->toBeEmpty();

    $update = clintCalls('POST', '#^/v1/contacts/c-2$#')[0];

    expect($update['body'])->not->toHaveKey('email');
});

it('fills in the email of a contact found by phone that had none', function (): void {
    fakeClint(['byPhone' => [['id' => 'c-3', 'email' => null, 'fields' => []]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    expect(clintCalls('POST', '#^/v1/contacts/c-3$#')[0]['body']['email'])->toBe('maria@empresa.com');
});

it('lets the email win and logs the divergence when email and phone point to different contacts', function (): void {
    Log::spy();
    fakeClint([
        'byEmail' => [['id' => 'por-email', 'email' => 'maria@empresa.com', 'fields' => []]],
        'byPhone' => [['id' => 'por-telefone', 'email' => 'outra@empresa.com', 'fields' => []]],
    ]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('por-email');

    expect(clintCalls('POST', '#^/v1/contacts/por-telefone#'))->toBeEmpty();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['email_contact_id'] === 'por-email'
        && $context['phone_contact_id'] === 'por-telefone')->once();
});

it('keeps the first touch campaign of a returning contact and logs the new one', function (): void {
    Log::spy();
    fakeClint(['byEmail' => [[
        'id' => 'c-4',
        'email' => 'maria@empresa.com',
        'fields' => ['utm_source' => 'facebook', 'utm_campaign' => 'primeira'],
    ]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    $fields = clintCalls('POST', '#^/v1/contacts/c-4$#')[0]['body']['fields'];

    expect($fields)->not->toHaveKeys(['utm_source', 'utm_medium', 'gclid'])
        ->and($fields)->toHaveKey('perfil');

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context['new_attribution']['utm_source'] === 'google')->once();
});

it('writes the campaign on a returning contact that never had one', function (): void {
    fakeClint(['byEmail' => [['id' => 'c-5', 'email' => 'maria@empresa.com', 'fields' => ['perfil' => 'antigo']]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    expect(clintCalls('POST', '#^/v1/contacts/c-5$#')[0]['body']['fields'])->toMatchArray(['utm_source' => 'google']);
});

it('registers a direct entry with explicit values and sends no empty field', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead([
        'answers' => ['profile' => 'collaborator', 'contact_window' => 'evening'],
        'attribution' => ['utm_source' => 'direct', 'utm_medium' => 'none'],
        'originLabel' => null,
    ]));

    $fields = clintCalls('POST', '#^/v1/contacts$#')[0]['body']['fields'];

    expect($fields)->toMatchArray(['utm_source' => 'direct', 'utm_medium' => 'none', 'perfil' => 'Colaborador, quero indicar minha empresa'])
        ->and($fields)->not->toHaveKeys(['gclid', 'gbraid', 'wbraid', 'tamanho_do_time', 'botao_de_origem']);

    foreach ($fields as $value) {
        expect($value)->not->toBe('');
    }

    expect(clintCalls('POST', '#/tags$#')[0]['body'])->toBe(['site-flamma', 'colaborador']);
});

it('finds the contact a concurrent fill just created when the create answers email already exists', function (): void {
    Http::fake([
        'clint.test/v1/contacts/*/tags' => Http::response(null, 204),
        'clint.test/v1/contacts?*email=*' => Http::sequence()
            ->push(['status' => 200, 'data' => []])
            ->push(['status' => 200, 'data' => [['id' => 'c-6', 'email' => 'maria@empresa.com', 'fields' => []]]]),
        'clint.test/v1/contacts?*phone=*' => Http::response(['status' => 200, 'data' => []]),
        'clint.test/v1/contacts/*' => Http::response(['status' => 200, 'data' => ['id' => 'c-6']]),
        'clint.test/v1/contacts' => Http::response(['status' => 400, 'message' => 'Contact email already exists'], 400),
    ]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-6');
});

it('asks the queue to try again when the email exists but the search does not show it yet', function (): void {
    fakeClint(['create' => [400, ['status' => 400, 'message' => 'Contact email already exists']]]);

    expect(fn () => resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))
        ->toThrow(ContactNotVisibleYet::class);
});

it('throws for any other error so the queue can decide', function (int $status): void {
    fakeClint(['create' => [$status, ['status' => $status, 'message' => 'erro']]]);

    expect(fn () => resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))
        ->toThrow(RequestException::class);
})->with([400, 401, 403, 422, 500, 503]);

it('sends the api-token on every call and reports when it is not configured', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    Http::assertSent(fn (Request $request): bool => $request->header('api-token') === ['token-de-teste']);

    config(['clint.api_token' => null]);

    expect(resolve(ClintLeadCrm::class)->isConfigured())->toBeFalse();
});

it('has a funnel only with origin and stage', function (): void {
    expect(resolve(ClintLeadCrm::class)->hasFunnel())->toBeTrue();

    foreach (['origin_id', 'stage_id'] as $key) {
        config(['clint.' . $key => null]);

        expect(resolve(ClintLeadCrm::class)->hasFunnel())->toBeFalse();

        config(['clint.' . $key => 'x']);
    }
});

it('creates the deal in the site origin and entry stage with the campaign, without renaming the contact', function (): void {
    fakeClint();

    expect(resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))->toBe('deal-1');

    $create = clintCalls('POST', '#^/v1/deals$#')[0]['body'];

    expect($create)->toBe([
        'origin_id' => 'origin-1',
        'stage_id' => 'stage-1',
        'contact_id' => 'c-1',
        'fields' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc'],
    ])
        ->and($create)->not->toHaveKeys(['name', 'phone', 'email']);
});

it('asks for the open deals of the contact in the site origin before creating one', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls('GET', '#^/v1/deals$#')[0]['query'])
        ->toMatchArray(['contact_id' => 'c-1', 'origin_id' => 'origin-1', 'status' => 'OPEN']);
});

it('does not create a second open deal for a returning contact', function (): void {
    fakeClint(['openDeals' => [['id' => 'deal-aberto']]]);

    expect(resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))->toBe('deal-aberto');

    expect(clintCalls('POST', '#^/v1/deals$#'))->toBeEmpty();
});

it('gives the deal an owner only when one is configured', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls('POST', '#^/v1/deals$#')[0]['body'])->not->toHaveKey('user_id');

    config(['clint.user_id' => 'user-1']);

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls('POST', '#^/v1/deals$#')[1]['body']['user_id'])->toBe('user-1');
});

it('sends no fields on the deal when there is no campaign', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(['attribution' => []]), 'c-1');

    expect(clintCalls('POST', '#^/v1/deals$#')[0]['body'])->not->toHaveKey('fields');
});

it('throws when the deal cannot be created so the queue can retry only that step', function (int $status): void {
    fakeClint(['dealCreate' => [$status, ['status' => $status, 'message' => 'erro']]]);

    expect(fn () => resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))
        ->toThrow(RequestException::class);
})->with([422, 500]);

it('asks for the contact in the window the person chose, as a preference and not an appointment', function (string $window, string $label, string $dueAt): void {
    Date::setTestNow(Date::parse('2026-12-02 10:00:00', 'America/Sao_Paulo'));
    fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => $window]]), 'deal-1');

    $body = clintCalls('POST', '#^/v2/activities$#')[0]['body'];

    expect($body['deal_id'])->toBe('deal-1')
        ->and($body['type'])->toBe('TASK')
        ->and($body['due_at'])->toBe($dueAt)
        ->and($body['title'])->toBe('Pedido de contato (preferência: ' . $label . ')')
        ->and($body['content'])->toContain($label)->toContain('não é um horário combinado')
        ->and($body['title'])->not->toContain('eunião');

    Date::setTestNow();
})->with([
    'morning' => ['morning', 'manhã (8h às 12h)', '2026-12-03T08:00:00-03:00'],
    'afternoon' => ['afternoon', 'tarde (12h às 18h)', '2026-12-03T12:00:00-03:00'],
    'evening' => ['evening', 'noite (18h às 21h)', '2026-12-03T18:00:00-03:00'],
]);

it('moves the deadline to monday when the next day is the weekend', function (): void {
    Date::setTestNow(Date::parse('2026-12-04 15:00:00', 'America/Sao_Paulo'));
    fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => 'morning']]), 'deal-1');

    expect(clintCalls('POST', '#^/v2/activities$#')[0]['body']['due_at'])->toBe('2026-12-07T08:00:00-03:00');

    Date::setTestNow();
});

it('skips the activity and only logs when the account does not have the activities feature', function (): void {
    Log::spy();
    fakeClint(['activity' => [403, ['status' => 403, 'message' => 'This feature is not available for your account.']]]);

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => 'morning']]), 'deal-1');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['deal_id'] === 'deal-1')->once();
});

it('throws for an activity failure other than the missing feature', function (int $status): void {
    fakeClint(['activity' => [$status, ['status' => $status, 'message' => 'erro']]]);

    expect(fn () => resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => 'morning']]), 'deal-1'))
        ->toThrow(RequestException::class);
})->with([400, 401, 500]);

it('does not call the API when the person did not choose a window', function (): void {
    fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['profile' => 'company']]), 'deal-1');

    expect(clintCalls('POST', '#^/v2/activities$#'))->toBeEmpty();
});

it('replaces a direct entry on a returning contact with the campaign that brought it back', function (): void {
    Log::spy();
    fakeClint(['byEmail' => [[
        'id' => 'c-7',
        'email' => 'maria@empresa.com',
        'fields' => ['utm_source' => 'direct', 'utm_medium' => 'none'],
    ]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    expect(clintCalls('POST', '#^/v1/contacts/c-7$#')[0]['body']['fields'])
        ->toMatchArray(['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc']);

    Log::shouldNotHaveReceived('info');
});

it('keeps the campaign without logging when the returning contact comes back directly', function (): void {
    Log::spy();
    fakeClint(['byEmail' => [[
        'id' => 'c-8',
        'email' => 'maria@empresa.com',
        'fields' => ['utm_source' => 'facebook', 'utm_campaign' => 'primeira'],
    ]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead(['attribution' => ['utm_source' => 'direct', 'utm_medium' => 'none']]));

    expect(clintCalls('POST', '#^/v1/contacts/c-8$#')[0]['body']['fields'])->not->toHaveKeys(['utm_source', 'utm_medium']);

    Log::shouldNotHaveReceived('info');
});

it('creates the activity with the type set in the config', function (?string $configured, string $expected): void {
    config(['clint.activity.type' => $configured]);
    fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(), 'deal-1');

    expect(clintCalls('POST', '#^/v2/activities$#')[0]['body']['type'])->toBe($expected);
})->with([
    'whatsapp' => ['WHATSAPP', 'WHATSAPP'],
    'blank falls back to a task' => ['', 'TASK'],
]);

it('takes over the contact found by email whenever the create answers 400, whatever the message says', function (): void {
    Http::fake([
        'clint.test/v1/contacts/*/tags' => Http::response(null, 204),
        'clint.test/v1/contacts?*email=*' => Http::sequence()
            ->push(['status' => 200, 'data' => []])
            ->push(['status' => 200, 'data' => [['id' => 'c-9', 'email' => 'maria@empresa.com', 'fields' => []]]]),
        'clint.test/v1/contacts?*phone=*' => Http::response(['status' => 200, 'data' => []]),
        'clint.test/v1/contacts/*' => Http::response(['status' => 200, 'data' => ['id' => 'c-9']]),
        'clint.test/v1/contacts' => Http::response(['status' => 400, 'message' => 'Contato duplicado'], 400),
    ]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-9');
});

it('accepts the id of a created record at the root too, as the docs describe it', function (): void {
    fakeClint([
        'create' => [201, ['id' => 'raiz-1']],
        'dealCreate' => [201, ['id' => 'deal-raiz']],
    ]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('raiz-1')
        ->and(resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'raiz-1'))->toBe('deal-raiz');
});

it('stops instead of going on with an empty id when the create answer has none', function (string $world): void {
    fakeClint([$world => [201, ['status' => 201, 'data' => []]]]);

    $crm = resolve(ClintLeadCrm::class);

    expect(fn () => $world === 'create' ? $crm->syncContact(clintTestLead()) : $crm->openDeal(clintTestLead(), 'c-1'))
        ->toThrow(MissingClintId::class);
})->with(['create', 'dealCreate']);
