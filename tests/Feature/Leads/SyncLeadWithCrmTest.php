<?php

declare(strict_types=1);

use App\Support\Leads\LeadCrm;
use App\Support\Leads\LeadData;
use App\Support\Leads\SyncLeadWithCrm;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

function syncTestLead(): LeadData
{
    return new LeadData(
        submissionId: (string) Str::uuid(),
        name: 'Maria Souza',
        email: 'maria@empresa.com',
        ddi: '55',
        phone: '11912345678',
        answers: ['profile' => 'company'],
        attribution: ['utm_source' => 'direct', 'utm_medium' => 'none'],
    );
}

function syncTestRequestException(int $status): RequestException
{
    return new RequestException(new Response(new PsrResponse($status, [], '{"message":"erro"}')));
}

function syncTestCrm(bool $configured, ?Throwable $failure = null): LeadCrm
{
    return new class($configured, $failure) implements LeadCrm
    {
        public int $calls = 0;

        public function __construct(private readonly bool $configured, private readonly ?Throwable $failure) {}

        public function isConfigured(): bool
        {
            return $this->configured;
        }

        public function syncContact(LeadData $lead): string
        {
            ++$this->calls;

            if ($this->failure instanceof Throwable) {
                throw $this->failure;
            }

            return 'contact-1';
        }
    };
}

it('sends the contact to the CRM', function (): void {
    $crm = syncTestCrm(true);

    (new SyncLeadWithCrm(syncTestLead()))->handle($crm);

    expect($crm->calls)->toBe(1);
});

it('only warns when the CRM is not configured', function (): void {
    Log::spy();
    $crm = syncTestCrm(false);

    (new SyncLeadWithCrm(syncTestLead()))->handle($crm);

    expect($crm->calls)->toBe(0);
    Log::shouldHaveReceived('warning')->once();
});

it('lets a transient failure go back to the queue to be retried', function (int $status): void {
    $job = (new SyncLeadWithCrm(syncTestLead()))->withFakeQueueInteractions();

    expect(fn () => $job->handle(syncTestCrm(true, syncTestRequestException($status))))
        ->toThrow(RequestException::class);

    $job->assertNotFailed();
})->with([429, 500, 502, 503]);

it('fails for good on credential or data errors instead of looping', function (int $status): void {
    $job = (new SyncLeadWithCrm(syncTestLead()))->withFakeQueueInteractions();

    $job->handle(syncTestCrm(true, syncTestRequestException($status)));

    $job->assertFailed();
})->with([400, 401, 403, 404, 422]);

it('has a bounded number of attempts with growing backoff', function (): void {
    $job = new SyncLeadWithCrm(syncTestLead());

    expect($job->tries)->toBe(5)
        ->and($job->backoff())->toBe([30, 120, 600, 1800]);
});

it('logs a final failure with masked personal data', function (): void {
    Log::spy();

    (new SyncLeadWithCrm(syncTestLead()))->failed(syncTestRequestException(401));

    Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context): bool {
        return $context['email'] === 'm***@empresa.com'
            && $context['phone'] === '*********78'
            && $context['status'] === 401
            && ! str_contains(json_encode($context), 'maria@empresa.com');
    })->once();
});
