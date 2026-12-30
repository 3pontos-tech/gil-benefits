<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config()->set('ponte.connection_secret', ponteSecret());
});

function ponteSecret(string $key = 'ponte-connection-test-secret-01!'): string
{
    return 'whsec_' . base64_encode($key);
}

function ponteSignature(string $body, string $id, string $timestamp, string $key = 'ponte-connection-test-secret-01!'): string
{
    return 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
}

/**
 * Posts a raw body, so the signature covers exactly the bytes sent.
 *
 * @param  array<string, string|null>  $headers  null leaves the header out
 */
function postToPonteResolve(string $body, array $headers = []): TestResponse
{
    $id = 'msg_test';
    $timestamp = (string) now()->getTimestamp();

    return test()->call('POST', '/api/ponte/resolve', [], [], [], array_filter([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => $id,
        'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
        'HTTP_WEBHOOK_SIGNATURE' => ponteSignature($body, $id, $timestamp),
        ...$headers,
    ], fn (?string $header): bool => $header !== null), $body);
}

// Both signatures below came out of Ponte's own signing code, not out of ponteSignature(),
// so a mistake shared by the middleware and the helper still fails here.
it('accepts a body signed by Ponte', function (): void {
    $this->travelTo(Date::createFromTimestamp(1798650000));

    postToPonteResolve('{"identifiers":{"email":"ana@example.com","cpf_prefix":"529"}}', [
        'HTTP_WEBHOOK_ID' => 'msg_fixed_vector',
        'HTTP_WEBHOOK_SIGNATURE' => 'v1,cdUW79a+SqNOki/5/9nPxAu0CBMeV3SWdQklp6y5LhU=',
    ])->assertOk()->assertExactJson(['links' => []]);
});

it('accepts an empty body signed with two secrets, during a rotation', function (string $key): void {
    $this->travelTo(Date::createFromTimestamp(1798650000));
    config()->set('ponte.connection_secret', ponteSecret($key));

    $this->get('/api/ponte/manifest', [
        'webhook-id' => 'msg_fixed_vector',
        'webhook-timestamp' => '1798650000',
        'webhook-signature' => 'v1,nP4J8tWwsd5dWjs67MrPvlNZGNULm8MtsMbRyAQagq8= v1,XGsK5DXzvFt4AASW5BMZAzBTReZir16E2PdIXi0QOkY=',
    ])->assertOk();
})->with([
    'the secret about to retire' => 'ponte-connection-test-secret-00!',
    'the new secret' => 'ponte-connection-test-secret-01!',
]);

it('ignores a signature of another version next to a valid one', function (): void {
    $timestamp = (string) now()->getTimestamp();

    postToPonteResolve('{}', [
        'HTTP_WEBHOOK_SIGNATURE' => 'v1a,YXNzaW1ldHJpY2E= ' . ponteSignature('{}', 'msg_test', $timestamp),
    ])->assertOk();
});

it('refuses a body altered after it was signed', function (): void {
    $timestamp = (string) now()->getTimestamp();

    postToPonteResolve('{"identifiers":{"email":"another@example.com"}}', [
        'HTTP_WEBHOOK_SIGNATURE' => ponteSignature('{"identifiers":{"email":"ana@example.com"}}', 'msg_test', $timestamp),
    ])->assertUnauthorized();
});

it('refuses a signature made with another secret', function (): void {
    $timestamp = (string) now()->getTimestamp();

    postToPonteResolve('{}', [
        'HTTP_WEBHOOK_SIGNATURE' => ponteSignature('{}', 'msg_test', $timestamp, 'someone-else'),
    ])->assertUnauthorized();
});

it('refuses a call with a header missing or malformed', function (array $headers): void {
    postToPonteResolve('{}', $headers)->assertUnauthorized();
})->with([
    'no id' => [['HTTP_WEBHOOK_ID' => null]],
    'an id other than the signed one' => [['HTTP_WEBHOOK_ID' => 'msg_other']],
    'no timestamp' => [['HTTP_WEBHOOK_TIMESTAMP' => null]],
    'a timestamp that is not a number' => [['HTTP_WEBHOOK_TIMESTAMP' => 'now']],
    'no signature' => [['HTTP_WEBHOOK_SIGNATURE' => null]],
    'a signature without its version' => [['HTTP_WEBHOOK_SIGNATURE' => base64_encode('x')]],
]);

it('takes a timestamp up to five minutes away, in either direction', function (int $seconds, int $status): void {
    $this->freezeSecond();
    $timestamp = (string) (now()->getTimestamp() + $seconds);

    postToPonteResolve('{}', [
        'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
        'HTTP_WEBHOOK_SIGNATURE' => ponteSignature('{}', 'msg_test', $timestamp),
    ])->assertStatus($status);
})->with([
    'five minutes old' => [-300, 200],
    'older than that' => [-301, 401],
    'five minutes ahead' => [300, 200],
    'further ahead' => [301, 401],
]);

it('refuses everything while the secret is missing or malformed', function (?string $secret): void {
    config()->set('ponte.connection_secret', $secret);
    $timestamp = (string) now()->getTimestamp();

    // Signed with an empty key, which is what a careless check would end up hashing with.
    postToPonteResolve('{}', [
        'HTTP_WEBHOOK_SIGNATURE' => ponteSignature('{}', 'msg_test', $timestamp, ''),
    ])->assertUnauthorized();
})->with([
    'missing' => [null],
    'empty' => [''],
    'only the prefix' => ['whsec_'],
    'not base64' => ['whsec_***'],
]);

it('guards every endpoint Ponte calls', function (string $method, string $path): void {
    $this->json($method, $path)->assertUnauthorized();
})->with([
    ['GET', '/api/ponte/manifest'],
    ['POST', '/api/ponte/resolve'],
    ['POST', '/api/ponte/capabilities/empresas'],
]);
