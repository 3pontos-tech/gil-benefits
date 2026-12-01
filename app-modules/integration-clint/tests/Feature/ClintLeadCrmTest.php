<?php

declare(strict_types=1);

use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use TresPontosTech\IntegrationClint\ClintLeadCrm;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'clint.api_token' => 'token-de-teste',
        'clint.base_url' => 'https://clint.test',
        'clint.origin_id' => 'origin-1',
        'clint.stage_id' => 'stage-1',
    ]);
});

function clintTestLead(): LeadData
{
    return new LeadData(
        submissionId: '6f1c0f0e-9a5e-4a63-9d6b-0f2d8c1f9a11',
        name: 'Maria Souza',
        email: 'maria@empresa.com',
        ddi: '55',
        phone: '11912345678',
        answers: [],
        attribution: [],
    );
}

it('is what the site resolves as the lead CRM', function (): void {
    expect(resolve(LeadCrm::class))->toBeInstanceOf(ClintLeadCrm::class);
});

it('creates the contact with name, ddi, phone and email and returns its id', function (): void {
    Http::fake(['clint.test/v1/contacts' => Http::response(['id' => 'contact-123'], 201)]);

    expect(resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))->toBe('contact-123');

    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && $request->url() === 'https://clint.test/v1/contacts'
        && $request->header('api-token') === ['token-de-teste']
        && $request->data() === [
            'name' => 'Maria Souza',
            'ddi' => '55',
            'phone' => '11912345678',
            'email' => 'maria@empresa.com',
        ]);
});

it('throws when the API answers with an error so the queue can decide', function (int $status): void {
    Http::fake(['clint.test/*' => Http::response(['message' => 'erro'], $status)]);

    expect(fn () => resolve(ClintLeadCrm::class)->syncContact(clintTestLead()))
        ->toThrow(RequestException::class);
})->with([401, 403, 422, 500, 503]);

it('reports when it is not configured', function (): void {
    config(['clint.api_token' => null]);

    expect(resolve(ClintLeadCrm::class)->isConfigured())->toBeFalse();
});
