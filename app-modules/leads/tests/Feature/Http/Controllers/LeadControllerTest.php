<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Nightwatch\Http\Middleware\Sample;
use TresPontosTech\Leads\Jobs\SyncLeadWithCrm;
use TresPontosTech\Leads\Support\LeadAttribution;

function storeLeadPayload(array $overrides = []): array
{
    return [
        'submission_id' => (string) Str::uuid(),
        'name' => 'Maria Souza',
        'email' => 'Maria@Empresa.com',
        'phone' => '(11) 91234-5678',
        'answers' => ['profile' => 'company', 'team_size' => '16-30', 'contact_window' => 'morning'],
        'origin_page' => '/para-empresas',
        'origin_label' => 'Fale com nosso time',
        ...$overrides,
    ];
}

it('accepts the lead with 202 and queues it without calling the CRM', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $this->postJson(route('leads.store'), storeLeadPayload())
        ->assertStatus(202)
        ->assertJson(['status' => 'accepted']);

    Queue::assertPushed(SyncLeadWithCrm::class, function (SyncLeadWithCrm $job): bool {
        $lead = $job->lead;

        return $lead->name === 'Maria Souza'
            && $lead->email === 'maria@empresa.com'
            && $lead->ddi === '55'
            && $lead->phone === '11912345678'
            && $lead->answers === ['profile' => 'company', 'team_size' => '16-30', 'contact_window' => 'morning'];
    });
});

it('takes the campaign from the session and never from the request body', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $stored = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc_123'];

    $this->withSession([LeadAttribution::SESSION_KEY => $stored])
        ->postJson(route('leads.store'), storeLeadPayload(['attribution' => ['utm_source' => 'forjado']]))
        ->assertStatus(202);

    Queue::assertPushed(SyncLeadWithCrm::class, fn (SyncLeadWithCrm $job): bool => $job->lead->attribution === $stored);
});

it('registers a direct entry when the session has no campaign', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $this->postJson(route('leads.store'), storeLeadPayload())->assertStatus(202);

    Queue::assertPushed(
        SyncLeadWithCrm::class,
        fn (SyncLeadWithCrm $job): bool => $job->lead->attribution === ['utm_source' => 'direct', 'utm_medium' => 'none'],
    );
});

it('ignores a resend of the same submission', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $payload = storeLeadPayload();

    $this->postJson(route('leads.store'), $payload)->assertStatus(202);
    $this->postJson(route('leads.store'), $payload)->assertStatus(202);

    Queue::assertPushed(SyncLeadWithCrm::class, 1);
});

it('queues a different submission of the same person', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $this->postJson(route('leads.store'), storeLeadPayload())->assertStatus(202);
    $this->postJson(route('leads.store'), storeLeadPayload())->assertStatus(202);

    Queue::assertPushed(SyncLeadWithCrm::class, 2);
});

it('answers a bot with the same 202 and queues nothing', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    Log::spy();

    $this->postJson(route('leads.store'), storeLeadPayload(['website' => 'http://spam.example']))
        ->assertStatus(202)
        ->assertJson(['status' => 'accepted']);

    Queue::assertNotPushed(SyncLeadWithCrm::class);
});

it('refuses an invalid payload without queueing it', function (array $overrides, string $field): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    $this->postJson(route('leads.store'), storeLeadPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Queue::assertNotPushed(SyncLeadWithCrm::class);
})->with([
    'phone without ddd' => [['phone' => '91234-5678'], 'phone'],
    'phone with too few digits' => [['phone' => '(11) 9123-45'], 'phone'],
    'invalid email' => [['email' => 'nao-e-email'], 'email'],
    'email without a domain dot' => [['email' => 'a@b'], 'email'],
    'missing name' => [['name' => ''], 'name'],
    'submission id that is not a uuid' => [['submission_id' => '123'], 'submission_id'],
    'an answer the quiz does not offer' => [['answers' => ['profile' => 'hacker']], 'answers.profile'],
]);

it('answers 429 after too many submissions from the same ip', function (): void {
    Queue::fake([SyncLeadWithCrm::class]);
    Http::preventStrayRequests();

    foreach (range(1, 10) as $attempt) {
        $this->postJson(route('leads.store'), storeLeadPayload())->assertStatus(202);
    }

    $this->postJson(route('leads.store'), storeLeadPayload())->assertStatus(429);

    Queue::assertPushed(SyncLeadWithCrm::class, 10);
});

it('is always sampled by Nightwatch so a lead that never reached the CRM can be diagnosed', function (): void {
    expect(Route::getRoutes()->getByName('leads.store')?->gatherMiddleware())->toContain(Sample::always());
});

it('hands out a fresh csrf token that no cache may keep', function (): void {
    $response = $this->getJson(route('leads.token'))->assertOk();

    expect($response->json('token'))->toBe(csrf_token())->not->toBeEmpty()
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});
