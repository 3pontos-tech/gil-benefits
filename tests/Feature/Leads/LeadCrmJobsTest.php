<?php

declare(strict_types=1);

use App\Support\Leads\CreateLeadActivity;
use App\Support\Leads\CreateLeadDeal;
use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use App\Support\Leads\SyncLeadWithCrm;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake();
});

function jobsLead(array $answers = ['profile' => 'company', 'contact_window' => 'morning']): LeadData
{
    return new LeadData(
        submissionId: (string) Str::uuid(),
        name: 'Maria Souza',
        email: 'maria@empresa.com',
        ddi: '55',
        phone: '11912345678',
        answers: $answers,
        attribution: ['utm_source' => 'direct', 'utm_medium' => 'none'],
    );
}

function jobsHttpFailure(int $status): RequestException
{
    return new RequestException(new Response(new PsrResponse($status, [], '{"message":"erro"}')));
}

/**
 * Um CRM falso que guarda as chamadas e falha onde o teste mandar.
 *
 * @param  array{configured?: bool, funnel?: bool, fail?: array<string, Throwable>}  $setup
 */
function jobsCrm(array $setup = []): LeadCrm
{
    return new class($setup) implements LeadCrm
    {
        /** @var array<string, int> */
        public array $calls = ['contact' => 0, 'deal' => 0, 'activity' => 0];

        /** @param array{configured?: bool, funnel?: bool, fail?: array<string, Throwable>} $setup */
        public function __construct(private readonly array $setup) {}

        public function isConfigured(): bool
        {
            return $this->setup['configured'] ?? true;
        }

        public function hasFunnel(): bool
        {
            return $this->setup['funnel'] ?? true;
        }

        public function syncContact(LeadData $lead): string
        {
            return $this->run('contact', 'contact-1');
        }

        public function openDeal(LeadData $lead, string $contactId): string
        {
            return $this->run('deal', 'deal-1');
        }

        public function requestContact(LeadData $lead, string $dealId): void
        {
            $this->run('activity', '');
        }

        private function run(string $step, string $result): string
        {
            ++$this->calls[$step];

            if (isset($this->setup['fail'][$step])) {
                throw $this->setup['fail'][$step];
            }

            return $result;
        }
    };
}

it('creates the contact and hands the deal to its own job', function (): void {
    $crm = jobsCrm();
    $lead = jobsLead();

    (new SyncLeadWithCrm($lead))->handle($crm);

    expect($crm->calls)->toBe(['contact' => 1, 'deal' => 0, 'activity' => 0]);

    Queue::assertPushed(CreateLeadDeal::class, fn (CreateLeadDeal $job): bool => $job->contactId === 'contact-1' && $job->lead === $lead);
    Queue::assertNotPushed(CreateLeadActivity::class);
});

it('only warns when the CRM is not configured and sends nothing', function (): void {
    Log::spy();
    $crm = jobsCrm(['configured' => false]);

    (new SyncLeadWithCrm(jobsLead()))->handle($crm);

    expect($crm->calls['contact'])->toBe(0);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once();
});

it('creates the deal and then asks for the contact in the chosen window', function (): void {
    $crm = jobsCrm();

    (new CreateLeadDeal(jobsLead(), 'contact-1'))->handle($crm);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 1, 'activity' => 0]);

    Queue::assertPushed(CreateLeadActivity::class, fn (CreateLeadActivity $job): bool => $job->dealId === 'deal-1');
});

it('does not ask for a contact window nobody chose', function (): void {
    (new CreateLeadDeal(jobsLead(['profile' => 'company']), 'contact-1'))->handle(jobsCrm());

    Queue::assertNothingPushed();
});

it('skips the deal and the activity, with a warning, when the funnel is not configured', function (): void {
    Log::spy();
    $crm = jobsCrm(['funnel' => false]);

    (new CreateLeadDeal(jobsLead(), 'contact-1'))->handle($crm);

    expect($crm->calls['deal'])->toBe(0);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once();
});

it('runs the activity for the deal', function (): void {
    $crm = jobsCrm();

    (new CreateLeadActivity(jobsLead(), 'deal-1'))->handle($crm);

    expect($crm->calls['activity'])->toBe(1);
});

it('lets a transient failure go back to the queue to be retried', function (string $jobClass, string $step, int $status): void {
    $crm = jobsCrm(['fail' => [$step => jobsHttpFailure($status)]]);
    $job = jobsStepJob($jobClass)->withFakeQueueInteractions();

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
    $crm = jobsCrm(['fail' => [$step => jobsHttpFailure($status)]]);
    $job = jobsStepJob($jobClass)->withFakeQueueInteractions();

    $job->handle($crm);

    $job->assertFailed();
})->with(function (): Generator {
    foreach ([400, 401, 403, 404, 422] as $status) {
        yield "contact {$status}" => [SyncLeadWithCrm::class, 'contact', $status];
        yield "deal {$status}" => [CreateLeadDeal::class, 'deal', $status];
        yield "activity {$status}" => [CreateLeadActivity::class, 'activity', $status];
    }
});

it('keeps the contact and the deal when the activity fails', function (): void {
    $crm = jobsCrm(['fail' => ['activity' => jobsHttpFailure(500)]]);
    $lead = jobsLead();

    (new SyncLeadWithCrm($lead))->handle($crm);
    (new CreateLeadDeal($lead, 'contact-1'))->handle($crm);

    $activity = (new CreateLeadActivity($lead, 'deal-1'))->withFakeQueueInteractions();

    expect(fn () => $activity->handle($crm))->toThrow(RequestException::class);

    // Cada etapa é um job: a falha da última não refaz as anteriores.
    expect($crm->calls)->toBe(['contact' => 1, 'deal' => 1, 'activity' => 1]);
});

it('does not create the activity when the deal fails, and retries only the deal', function (): void {
    $crm = jobsCrm(['fail' => ['deal' => jobsHttpFailure(503)]]);
    $job = (new CreateLeadDeal(jobsLead(), 'contact-1'))->withFakeQueueInteractions();

    expect(fn () => $job->handle($crm))->toThrow(RequestException::class);

    expect($crm->calls)->toBe(['contact' => 0, 'deal' => 1, 'activity' => 0]);
    Queue::assertNothingPushed();
});

it('has a bounded number of attempts with growing backoff on every step', function (string $jobClass): void {
    $job = jobsStepJob($jobClass);

    expect($job->tries)->toBe(5)
        ->and($job->backoff())->toBe([30, 120, 600, 1800]);
})->with([SyncLeadWithCrm::class, CreateLeadDeal::class, CreateLeadActivity::class]);

it('logs a final failure with masked personal data and the step that failed', function (): void {
    Log::spy();

    (new CreateLeadDeal(jobsLead(), 'contact-1'))->failed(jobsHttpFailure(401));

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['email'] === 'm***@empresa.com'
        && $context['phone'] === '*********78'
        && $context['status'] === 401
        && $context['step'] === CreateLeadDeal::class
        && ! str_contains(json_encode($context), 'maria@empresa.com'))->once();
});

function jobsStepJob(string $jobClass): SyncLeadWithCrm|CreateLeadDeal|CreateLeadActivity
{
    $lead = jobsLead();

    return match ($jobClass) {
        SyncLeadWithCrm::class => new SyncLeadWithCrm($lead),
        CreateLeadDeal::class => new CreateLeadDeal($lead, 'contact-1'),
        default => new CreateLeadActivity($lead, 'deal-1'),
    };
}
