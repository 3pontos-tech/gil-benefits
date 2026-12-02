<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use TresPontosTech\Leads\Jobs\CreateLeadActivity;
use TresPontosTech\Leads\Jobs\CreateLeadDeal;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

it('opens the deal and then asks for the contact in the chosen window', function (): void {
    Queue::fake([CreateLeadActivity::class]);
    $crm = new FakeLeadCrm;

    (new CreateLeadDeal(FakeLeadData::make(), 'contact-1'))->handle($crm);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 1, 'activity' => 0]);
    Queue::assertPushed(CreateLeadActivity::class, fn (CreateLeadActivity $job): bool => $job->dealId === 'deal-1');
});

it('does not ask for a contact window nobody chose', function (): void {
    Queue::fake([CreateLeadActivity::class]);

    (new CreateLeadDeal(FakeLeadData::make(['answers' => ['profile' => 'company']]), 'contact-1'))->handle(new FakeLeadCrm);

    Queue::assertNotPushed(CreateLeadActivity::class);
});

it('skips the deal and the activity, with a warning, when the funnel is not configured', function (): void {
    Queue::fake([CreateLeadActivity::class]);
    Log::spy();
    $crm = new FakeLeadCrm(funnel: false);

    (new CreateLeadDeal(FakeLeadData::make(), 'contact-1'))->handle($crm);

    expect($crm->calls['deal'])->toBe(0);
    Queue::assertNotPushed(CreateLeadActivity::class);
    Log::shouldHaveReceived('warning')->once();
});

it('does not create the activity when the deal fails, and retries only the deal', function (): void {
    Queue::fake([CreateLeadActivity::class]);
    $crm = new FakeLeadCrm(failures: ['deal' => new RequestException(new Response(new PsrResponse(503)))]);
    $job = (new CreateLeadDeal(FakeLeadData::make(), 'contact-1'))->withFakeQueueInteractions();

    expect(fn () => $job->handle($crm))->toThrow(RequestException::class);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 1, 'activity' => 0]);
    Queue::assertNotPushed(CreateLeadActivity::class);
});
