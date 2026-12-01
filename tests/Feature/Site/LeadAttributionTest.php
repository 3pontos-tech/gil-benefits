<?php

declare(strict_types=1);

use App\Support\Leads\LeadAttribution;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

function requestWithAttribution(?array $stored): Request
{
    $request = Request::create('/');
    $request->setLaravelSession($session = resolve(Session::class));

    if ($stored !== null) {
        $session->put(LeadAttribution::SESSION_KEY, $stored);
    }

    return $request;
}

it('keeps the campaign of the entry in the session', function (string $route): void {
    $this->get(route($route, [
        'utm_source' => 'google',
        'utm_medium' => 'cpc',
        'utm_campaign' => 'black_friday',
        'utm_content' => 'anuncio_a',
        'utm_term' => 'educacao financeira',
        'gclid' => 'Cj0KCQiA-abc_123',
        'gbraid' => '0AAAAAB-gbraid',
        'wbraid' => 'CjwKC-wbraid',
    ]))
        ->assertOk()
        ->assertSessionHas(LeadAttribution::SESSION_KEY, [
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'black_friday',
            'utm_content' => 'anuncio_a',
            'utm_term' => 'educacao financeira',
            'gclid' => 'Cj0KCQiA-abc_123',
            'gbraid' => '0AAAAAB-gbraid',
            'wbraid' => 'CjwKC-wbraid',
        ]);
})->with(['site.home', 'site.companies', 'site.collaborator']);

it('stores only the eight allowlisted parameters', function (): void {
    $this->get(route('site.home', [
        'utm_source' => 'newsletter',
        'email' => 'alguem@exemplo.com',
        'cpf' => '12345678900',
        'fbclid' => 'nao-previsto',
    ]))->assertSessionHas(LeadAttribution::SESSION_KEY, ['utm_source' => 'newsletter']);
});

it('keeps the first touch: a later visit with other parameters does not overwrite it', function (): void {
    $first = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'primeiro-clique'];

    $this->withSession([LeadAttribution::SESSION_KEY => $first])
        ->get(route('site.companies', ['utm_source' => 'facebook', 'gclid' => 'segundo-clique']))
        ->assertOk()
        ->assertSessionHas(LeadAttribution::SESSION_KEY, $first);
});

it('keeps the origin while the visitor navigates without parameters', function (): void {
    $stored = ['utm_source' => 'google', 'utm_medium' => 'cpc'];

    $this->withSession([LeadAttribution::SESSION_KEY => $stored])
        ->get(route('site.collaborator'))
        ->assertOk()
        ->assertSessionHas(LeadAttribution::SESSION_KEY, $stored);
});

it('stores nothing for a direct entry', function (): void {
    $this->get(route('site.home'))->assertOk()->assertSessionMissing(LeadAttribution::SESSION_KEY);
});

it('does not store a value that is not a string or is empty', function (): void {
    $this->get(route('site.home', ['utm_source' => ['a', 'b'], 'utm_medium' => '   ', 'utm_campaign' => 'ok']))
        ->assertSessionHas(LeadAttribution::SESSION_KEY, ['utm_campaign' => 'ok']);
});

it('keeps click identifiers intact and drops absurd values instead of truncating them', function (): void {
    $gclid = Str::random(LeadAttribution::MAX_LENGTH);

    $this->get(route('site.home', ['gclid' => $gclid, 'wbraid' => Str::random(LeadAttribution::MAX_LENGTH + 1)]))
        ->assertSessionHas(LeadAttribution::SESSION_KEY, ['gclid' => $gclid]);
});

it('sends the stored campaign with the lead', function (): void {
    $stored = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc_123'];

    expect(LeadAttribution::current(requestWithAttribution($stored)))->toBe($stored);
});

it('registers a direct entry with explicit values instead of an empty field', function (): void {
    expect(LeadAttribution::current(requestWithAttribution(null)))
        ->toBe(['utm_source' => 'direct', 'utm_medium' => 'none']);
});

it('hands the campaign of the entry to the capture modal', function (): void {
    $this->withSession([LeadAttribution::SESSION_KEY => ['utm_campaign' => 'campanha_visivel']])
        ->get(route('site.home'))
        ->assertOk()
        ->assertSee('attribution:', false)
        ->assertSee('campanha_visivel', false);
});
