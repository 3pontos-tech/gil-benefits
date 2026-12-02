<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'clint.api_token' => 'token-de-teste',
        'clint.base_url' => 'https://clint.test',
        'clint.origin_id' => 'origin-1',
        'clint.stage_id' => 'stage-1',
    ]);
});

function clintContactFields(array $keys): array
{
    return ['status' => 200, 'data' => ['fields' => ['CONTACT' => array_fill_keys($keys, ['type' => 'TEXT', 'group' => 'default', 'label' => 'x']), 'DEAL' => []]]];
}

$campaign = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'gbraid', 'wbraid'];
$answers = ['perfil', 'tamanho_do_time', 'melhor_momento', 'pagina_de_origem', 'botao_de_origem'];

it('passes when every mapped field exists in the account', function () use ($campaign, $answers): void {
    Http::fake(['clint.test/v1/account/fields' => Http::response(clintContactFields([...$campaign, ...$answers]))]);

    $this->artisan('clint:check-fields')->assertSuccessful();
});

it('fails and lists the fields the account does not have', function () use ($campaign): void {
    Http::fake(['clint.test/v1/account/fields' => Http::response(clintContactFields($campaign))]);

    $this->artisan('clint:check-fields')
        ->expectsOutputToContain('perfil')
        ->expectsOutputToContain('tamanho_do_time')
        ->assertFailed();
});

it('fails when the campaign fields are missing too', function () use ($answers): void {
    Http::fake(['clint.test/v1/account/fields' => Http::response(clintContactFields($answers))]);

    $this->artisan('clint:check-fields')->expectsOutputToContain('gclid')->assertFailed();
});

it('fails with a clear message when the api rejects the credential', function (): void {
    Http::fake(['clint.test/v1/account/fields' => Http::response(['message' => 'No token provided'], 401)]);

    $this->artisan('clint:check-fields')->expectsOutputToContain('HTTP 401')->assertFailed();
});

it('fails when the integration is not configured', function (): void {
    config(['clint.api_token' => null]);

    $this->artisan('clint:check-fields')->assertFailed();
});
