<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use TresPontosTech\IntegrationClint\ClintClient;
use TresPontosTech\IntegrationClint\Enums\ClintActivityTypeEnum;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'clint.api_token' => 'token-de-teste',
        'clint.base_url' => 'https://clint.test',
        'clint.origin_id' => 'origin-1',
        'clint.stage_id' => 'stage-1',
        'clint.user_id' => null,
    ]);
});

it('is configured with the token alone, so the contact is created even without a funnel', function (): void {
    expect(resolve(ClintClient::class)->isConfigured())->toBeTrue();

    config(['clint.api_token' => null]);

    expect(resolve(ClintClient::class)->isConfigured())->toBeFalse();
});

it('has a funnel only with origin and stage', function (): void {
    expect(resolve(ClintClient::class)->hasFunnel())->toBeTrue();

    foreach (['origin_id', 'stage_id'] as $key) {
        config(['clint.' . $key => null]);

        expect(resolve(ClintClient::class)->hasFunnel())->toBeFalse();

        config(['clint.' . $key => 'x']);
    }
});

it('sends the api-token header to the configured base url', function (): void {
    Http::fake(['clint.test/*' => Http::response(['status' => 200])]);

    resolve(ClintClient::class)->request()->get('/v1/origins');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://clint.test/v1/origins'
        && $request->header('api-token') === ['token-de-teste']);
});

it('treats the owner as optional', function (): void {
    expect(resolve(ClintClient::class)->userId())->toBeNull();

    config(['clint.user_id' => 'user-1']);

    expect(resolve(ClintClient::class)->userId())->toBe('user-1');
});

it('never exposes the token in the rendered public site', function (): void {
    config(['clint.api_token' => 'segredo-que-nao-pode-vazar']);

    $this->get('/')->assertOk()->assertDontSee('segredo-que-nao-pode-vazar');
});

it('takes the activity type from the config and falls back to a task when it is blank', function (?string $configured, ClintActivityTypeEnum $expected): void {
    config(['clint.activity.type' => $configured]);

    expect(resolve(ClintClient::class)->activityType())->toBe($expected);
})->with([
    'task' => ['TASK', ClintActivityTypeEnum::Task],
    'whatsapp' => ['WHATSAPP', ClintActivityTypeEnum::Whatsapp],
    'blank' => ['', ClintActivityTypeEnum::Task],
    'missing' => [null, ClintActivityTypeEnum::Task],
]);
