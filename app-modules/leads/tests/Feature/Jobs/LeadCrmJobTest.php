<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use TresPontosTech\Leads\Jobs\CreateLeadActivity;
use TresPontosTech\Leads\Jobs\CreateLeadDeal;
use TresPontosTech\Leads\Jobs\LeadCrmJob;
use TresPontosTech\Leads\Jobs\SyncLeadWithCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

function leadCrmHttpFailure(int $status): RequestException
{
    return new RequestException(new Response(new PsrResponse($status, [], '{"message":"erro"}')));
}

function leadCrmStepJob(string $jobClass): LeadCrmJob
{
    $lead = FakeLeadData::make();

    return match ($jobClass) {
        SyncLeadWithCrm::class => new SyncLeadWithCrm($lead),
        CreateLeadDeal::class => new CreateLeadDeal($lead, 'contact-1'),
        default => new CreateLeadActivity($lead, 'deal-1'),
    };
}

it('sends a transient failure back to the queue to be retried', function (string $jobClass, string $step, int $status): void {
    Queue::fake([CreateLeadDeal::class, CreateLeadActivity::class]);
    $crm = new FakeLeadCrm(failures: [$step => leadCrmHttpFailure($status)]);
    $job = leadCrmStepJob($jobClass)->withFakeQueueInteractions();

    expect(fn () => $job->handle($crm))->toThrow(RequestException::class);

    $job->assertNotFailed();
})->with(function (): Generator {
    foreach ([429, 500, 502, 503] as $status) {
        yield "contact {$status}" => [SyncLeadWithCrm::class, 'contact', $status];
        yield "deal {$status}" => [CreateLeadDeal::class, 'deal', $status];
        yield "activity {$status}" => [CreateLeadActivity::class, 'activity', $status];
    }
});

it('fails for good on credential or data errors instead of looping', function (string $jobClass, string $step, int $status): void {
    Queue::fake([CreateLeadDeal::class, CreateLeadActivity::class]);
    $crm = new FakeLeadCrm(failures: [$step => leadCrmHttpFailure($status)]);
    $job = leadCrmStepJob($jobClass)->withFakeQueueInteractions();

    $job->handle($crm);

    $job->assertFailed();
})->with(function (): Generator {
    foreach ([400, 401, 403, 404, 422] as $status) {
        yield "contact {$status}" => [SyncLeadWithCrm::class, 'contact', $status];
        yield "deal {$status}" => [CreateLeadDeal::class, 'deal', $status];
        yield "activity {$status}" => [CreateLeadActivity::class, 'activity', $status];
    }
});

it('retries every step a bounded number of times with growing backoff', function (string $jobClass): void {
    $job = leadCrmStepJob($jobClass);

    expect($job->tries)->toBe(5)
        ->and($job->backoff())->toBe([30, 120, 600, 1800]);
})->with([SyncLeadWithCrm::class, CreateLeadDeal::class, CreateLeadActivity::class]);

it('encrypts the queued payload because it carries personal data', function (string $jobClass): void {
    expect(leadCrmStepJob($jobClass))->toBeInstanceOf(ShouldBeEncrypted::class);
})->with([SyncLeadWithCrm::class, CreateLeadDeal::class, CreateLeadActivity::class]);

it('logs a final failure with masked personal data and the step that failed', function (): void {
    Log::spy();

    leadCrmStepJob(CreateLeadDeal::class)->failed(leadCrmHttpFailure(401));

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['email'] === 'm***@empresa.com'
        && $context['phone'] === '*********78'
        && $context['status'] === 401
        && $context['step'] === CreateLeadDeal::class
        && ! str_contains((string) json_encode($context), 'maria@empresa.com'))->once();
});
