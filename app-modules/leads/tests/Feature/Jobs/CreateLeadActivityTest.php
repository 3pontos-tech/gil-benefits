<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use TresPontosTech\Leads\Jobs\CreateLeadActivity;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

it('asks the CRM for the contact on the deal', function (): void {
    $crm = new FakeLeadCrm;

    (new CreateLeadActivity(FakeLeadData::make(), 'deal-1'))->handle($crm);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 0, 'activity' => 1]);
});

it('keeps the contact and the deal when only the activity fails', function (): void {
    $crm = new FakeLeadCrm(failures: ['activity' => new RequestException(new Response(new PsrResponse(500)))]);
    $job = (new CreateLeadActivity(FakeLeadData::make(), 'deal-1'))->withFakeQueueInteractions();

    expect(fn () => $job->handle($crm))->toThrow(RequestException::class);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 0, 'activity' => 1]);

    $job->assertNotFailed();
});
