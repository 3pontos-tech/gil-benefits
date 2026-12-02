<?php

declare(strict_types=1);

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use TresPontosTech\Leads\Support\LeadAttribution;

function requestWithAttribution(?array $stored): Request
{
    $request = Request::create('/');
    $request->setLaravelSession($session = resolve(Session::class));

    if ($stored !== null) {
        $session->put(LeadAttribution::SESSION_KEY, $stored);
    }

    return $request;
}

it('sends the stored campaign with the lead', function (): void {
    $stored = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'gclid' => 'Cj0KCQiA-abc_123'];

    expect(LeadAttribution::current(requestWithAttribution($stored)))->toBe($stored);
});

it('registers a direct entry with explicit values instead of an empty field', function (): void {
    expect(LeadAttribution::current(requestWithAttribution(null)))
        ->toBe(['utm_source' => 'direct', 'utm_medium' => 'none']);
});

it('tells a campaign apart from a direct entry or an empty set of fields', function (array $values, bool $expected): void {
    expect(LeadAttribution::isCampaign($values))->toBe($expected);
})->with([
    'paid click' => [['utm_source' => 'google', 'gclid' => 'Cj0KCQiA-abc'], true],
    'click id only' => [['gclid' => 'Cj0KCQiA-abc'], true],
    'direct entry' => [['utm_source' => 'direct', 'utm_medium' => 'none'], false],
    'direct source with a campaign name' => [['utm_source' => 'direct', 'utm_medium' => 'none', 'utm_campaign' => 'black_friday'], true],
    'nothing' => [[], false],
    'only empty values' => [['utm_source' => '', 'gclid' => null], false],
    'fields outside the allowlist' => [['email' => 'alguem@exemplo.com'], false],
]);
