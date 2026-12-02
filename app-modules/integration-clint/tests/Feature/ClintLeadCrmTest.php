<?php

declare(strict_types=1);

use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use TresPontosTech\IntegrationClint\ClintLeadCrm;
use TresPontosTech\IntegrationClint\Exceptions\ContactNotVisibleYet;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'clint.api_token' => 'token-de-teste',
        'clint.base_url' => 'https://clint.test',
        'clint.origin_id' => 'origin-1',
        'clint.stage_id' => 'stage-1',
    ]);
});

function clintTestLead(array $overrides = []): LeadData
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

/**
 * Um Clint falso que responde como a conta real respondeu nos testes: busca por e-mail e por
 * telefone, criação com 201 e id em data.id, e 400 quando o e-mail já existe.
 *
 * @param  array{byEmail?: list<array<string, mixed>>, byPhone?: list<array<string, mixed>>, create?: array{0: int, 1: array<string, mixed>}, openDeals?: list<array<string, mixed>>, dealCreate?: array{0: int, 1: array<string, mixed>}, activity?: array{0: int, 1: array<string, mixed>}}  $world
 */
function fakeClint(array $world = []): ArrayObject
{
    $calls = new ArrayObject;

    Http::fake(function (Request $request) use ($world, $calls) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        $calls->append(['method' => $request->method(), 'path' => $path, 'query' => $query, 'body' => $request->data()]);

        if ($request->method() === 'GET' && $path === '/v1/contacts') {
            $rows = isset($query['email']) ? ($world['byEmail'] ?? []) : ($world['byPhone'] ?? []);

            return Http::response(['status' => 200, 'data' => $rows]);
        }

        if ($request->method() === 'POST' && $path === '/v1/contacts') {
            [$status, $body] = $world['create'] ?? [201, ['status' => 201, 'data' => ['id' => 'novo-1']]];

            return Http::response($body, $status);
        }

        if ($request->method() === 'GET' && $path === '/v1/deals') {
            return Http::response(['status' => 200, 'data' => $world['openDeals'] ?? []]);
        }

        if ($request->method() === 'POST' && $path === '/v1/deals') {
            [$status, $body] = $world['dealCreate'] ?? [201, ['status' => 201, 'data' => ['id' => 'deal-1']]];

            return Http::response($body, $status);
        }

        if ($request->method() === 'POST' && $path === '/v2/activities') {
            [$status, $body] = $world['activity'] ?? [201, ['status' => 201, 'data' => ['id' => 'atividade-1']]];

            return Http::response($body, $status);
        }

        if (str_ends_with($path, '/tags')) {
            return Http::response(null, 204);
        }

        return Http::response(['status' => 200, 'data' => ['id' => 'x']]);
    });

    return $calls;
}

function clintCalls(ArrayObject $calls, string $method, string $pathPattern): array
{
    return array_values(array_filter(
        $calls->getArrayCopy(),
        fn (array $call): bool => $call['method'] === $method && preg_match($pathPattern, $call['path']) === 1,
    ));
}

it('is what the site resolves as the lead CRM', function (): void {
    expect(resolve(LeadCrm::class))->toBeInstanceOf(ClintLeadCrm::class);
});

it('creates the contact on the first fill with the answers, the campaign and the tags', function (): void {
    $calls = fakeClint();

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('novo-1');

    $creates = clintCalls($calls, 'POST', '#^/v1/contacts$#');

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

    $tags = clintCalls($calls, 'POST', '#^/v1/contacts/novo-1/tags$#');

    expect($tags)->toHaveCount(1)
        ->and($tags[0]['body'])->toBe(['site-flamma', 'empresa']);
});

it('searches by email and by phone before it creates', function (): void {
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    $searches = clintCalls($calls, 'GET', '#^/v1/contacts$#');

    expect($searches)->toHaveCount(2)
        ->and($searches[0]['query'])->toMatchArray(['email' => 'maria@empresa.com', 'limit' => '5'])
        ->and($searches[1]['query'])->toMatchArray(['ddi' => '55', 'phone' => '11912345678', 'limit' => '5']);
});

it('updates the existing contact on the second fill with the same email instead of creating', function (): void {
    $calls = fakeClint(['byEmail' => [['id' => 'c-1', 'email' => 'Maria@Empresa.com', 'fields' => []]]]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-1');

    expect(clintCalls($calls, 'POST', '#^/v1/contacts$#'))->toBeEmpty();

    $updates = clintCalls($calls, 'POST', '#^/v1/contacts/c-1$#');

    expect($updates)->toHaveCount(1)
        ->and($updates[0]['body']['fields'])->toMatchArray([
            'perfil' => 'RH ou gestor de uma empresa',
            'melhor_momento' => 'Manhã',
            'utm_source' => 'google',
        ])
        ->and(clintCalls($calls, 'POST', '#^/v1/contacts/c-1/tags$#'))->toHaveCount(1);
});

it('updates the contact found by phone when the email is a different one, without replacing its email', function (): void {
    $calls = fakeClint(['byPhone' => [['id' => 'c-2', 'email' => 'outro@empresa.com', 'fields' => []]]]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('c-2');

    expect(clintCalls($calls, 'POST', '#^/v1/contacts$#'))->toBeEmpty();

    $update = clintCalls($calls, 'POST', '#^/v1/contacts/c-2$#')[0];

    expect($update['body'])->not->toHaveKey('email');
});

it('fills in the email of a contact found by phone that had none', function (): void {
    $calls = fakeClint(['byPhone' => [['id' => 'c-3', 'email' => null, 'fields' => []]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    expect(clintCalls($calls, 'POST', '#^/v1/contacts/c-3$#')[0]['body']['email'])->toBe('maria@empresa.com');
});

it('lets the email win and logs the divergence when email and phone point to different contacts', function (): void {
    Log::spy();
    $calls = fakeClint([
        'byEmail' => [['id' => 'por-email', 'email' => 'maria@empresa.com', 'fields' => []]],
        'byPhone' => [['id' => 'por-telefone', 'email' => 'outra@empresa.com', 'fields' => []]],
    ]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('por-email');

    expect(clintCalls($calls, 'POST', '#^/v1/contacts/por-telefone#'))->toBeEmpty();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['email_contact_id'] === 'por-email'
        && $context['phone_contact_id'] === 'por-telefone')->once();
});

it('keeps the first touch campaign of a returning contact and logs the new one', function (): void {
    Log::spy();
    $calls = fakeClint(['byEmail' => [[
        'id' => 'c-4',
        'email' => 'maria@empresa.com',
        'fields' => ['utm_source' => 'facebook', 'utm_campaign' => 'primeira'],
    ]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    $fields = clintCalls($calls, 'POST', '#^/v1/contacts/c-4$#')[0]['body']['fields'];

    expect($fields)->not->toHaveKeys(['utm_source', 'utm_medium', 'gclid'])
        ->and($fields)->toHaveKey('perfil');

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context['new_attribution']['utm_source'] === 'google')->once();
});

it('writes the campaign on a returning contact that never had one', function (): void {
    $calls = fakeClint(['byEmail' => [['id' => 'c-5', 'email' => 'maria@empresa.com', 'fields' => ['perfil' => 'antigo']]]]);

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead());

    expect(clintCalls($calls, 'POST', '#^/v1/contacts/c-5$#')[0]['body']['fields'])->toMatchArray(['utm_source' => 'google']);
});

it('registers a direct entry with explicit values and sends no empty field', function (): void {
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->syncContact(clintTestLead([
        'answers' => ['profile' => 'collaborator', 'contact_window' => 'evening'],
        'attribution' => ['utm_source' => 'direct', 'utm_medium' => 'none'],
        'originLabel' => null,
    ]));

    $fields = clintCalls($calls, 'POST', '#^/v1/contacts$#')[0]['body']['fields'];

    expect($fields)->toMatchArray(['utm_source' => 'direct', 'utm_medium' => 'none', 'perfil' => 'Colaborador, quero indicar minha empresa'])
        ->and($fields)->not->toHaveKeys(['gclid', 'gbraid', 'wbraid', 'tamanho_do_time', 'botao_de_origem']);

    foreach ($fields as $value) {
        expect($value)->not->toBe('');
    }

    expect(clintCalls($calls, 'POST', '#/tags$#')[0]['body'])->toBe(['site-flamma', 'colaborador']);
});

it('finds the contact a concurrent fill just created when the create answers email already exists', function (): void {
    $calls = new ArrayObject;
    $searches = 0;

    Http::fake(function (Request $request) use (&$searches, $calls) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $calls->append([$request->method(), $path]);

        if ($request->method() === 'GET') {
            // As duas primeiras buscas não veem o contato (índice atrasado); a terceira vê.
            ++$searches;

            return Http::response(['data' => $searches >= 3 ? [['id' => 'c-6', 'email' => 'maria@empresa.com', 'fields' => []]] : []]);
        }

        if ($path === '/v1/contacts') {
            return Http::response(['status' => 400, 'message' => 'Contact email already exists'], 400);
        }

        return Http::response(null, 204);
    });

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
    $calls = fakeClint();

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
    $calls = fakeClint();

    expect(resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))->toBe('deal-1');

    $create = clintCalls($calls, 'POST', '#^/v1/deals$#')[0]['body'];

    expect($create)->toBe([
        'origin_id' => 'origin-1',
        'stage_id' => 'stage-1',
        'contact_id' => 'c-1',
        'fields' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc'],
    ])
        // No Clint o nome do deal é o do contato: mandar `name` renomearia a pessoa.
        ->and($create)->not->toHaveKeys(['name', 'phone', 'email']);
});

it('asks for the open deals of the contact in the site origin before creating one', function (): void {
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls($calls, 'GET', '#^/v1/deals$#')[0]['query'])
        ->toMatchArray(['contact_id' => 'c-1', 'origin_id' => 'origin-1', 'status' => 'OPEN']);
});

it('does not create a second open deal for a returning contact', function (): void {
    $calls = fakeClint(['openDeals' => [['id' => 'deal-aberto']]]);

    expect(resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))->toBe('deal-aberto');

    expect(clintCalls($calls, 'POST', '#^/v1/deals$#'))->toBeEmpty();
});

it('gives the deal an owner only when one is configured', function (): void {
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls($calls, 'POST', '#^/v1/deals$#')[0]['body'])->not->toHaveKey('user_id');

    config(['clint.user_id' => 'user-1']);

    $calls = fakeClint();
    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1');

    expect(clintCalls($calls, 'POST', '#^/v1/deals$#')[0]['body']['user_id'])->toBe('user-1');
});

it('sends no fields on the deal when there is no campaign', function (): void {
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->openDeal(clintTestLead(['attribution' => []]), 'c-1');

    expect(clintCalls($calls, 'POST', '#^/v1/deals$#')[0]['body'])->not->toHaveKey('fields');
});

it('throws when the deal cannot be created so the queue can retry only that step', function (int $status): void {
    fakeClint(['dealCreate' => [$status, ['status' => $status, 'message' => 'erro']]]);

    expect(fn () => resolve(ClintLeadCrm::class)->openDeal(clintTestLead(), 'c-1'))
        ->toThrow(RequestException::class);
})->with([422, 500]);

it('asks for the contact in the window the person chose, as a preference and not an appointment', function (string $window, string $label, string $dueAt): void {
    // Quarta-feira, 2 de dezembro de 2026, 10h em São Paulo.
    Date::setTestNow(Date::parse('2026-12-02 10:00:00', 'America/Sao_Paulo'));
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => $window]]), 'deal-1');

    $body = clintCalls($calls, 'POST', '#^/v2/activities$#')[0]['body'];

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
    // Sexta-feira, 4 de dezembro de 2026.
    Date::setTestNow(Date::parse('2026-12-04 15:00:00', 'America/Sao_Paulo'));
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['contact_window' => 'morning']]), 'deal-1');

    expect(clintCalls($calls, 'POST', '#^/v2/activities$#')[0]['body']['due_at'])->toBe('2026-12-07T08:00:00-03:00');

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
    $calls = fakeClint();

    resolve(ClintLeadCrm::class)->requestContact(clintTestLead(['answers' => ['profile' => 'company']]), 'deal-1');

    expect(clintCalls($calls, 'POST', '#^/v2/activities$#'))->toBeEmpty();
});
