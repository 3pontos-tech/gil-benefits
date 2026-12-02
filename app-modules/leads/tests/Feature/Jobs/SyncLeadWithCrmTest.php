<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use TresPontosTech\Leads\Jobs\CreateLeadActivity;
use TresPontosTech\Leads\Jobs\CreateLeadDeal;
use TresPontosTech\Leads\Jobs\SyncLeadWithCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadCrm;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

it('creates the contact and hands the deal to its own job', function (): void {
    Queue::fake([CreateLeadDeal::class, CreateLeadActivity::class]);
    $crm = new FakeLeadCrm;
    $lead = FakeLeadData::make();

    (new SyncLeadWithCrm($lead))->handle($crm);

    expect($crm->calls)->toBe(['contact' => 1, 'deal' => 0, 'activity' => 0]);
    Queue::assertPushed(CreateLeadDeal::class, fn (CreateLeadDeal $job): bool => $job->contactId === 'contact-1' && $job->lead === $lead);
    Queue::assertNotPushed(CreateLeadActivity::class);
});

it('only warns when the CRM is not configured and sends nothing', function (): void {
    Queue::fake([CreateLeadDeal::class]);
    Log::spy();
    $crm = new FakeLeadCrm(configured: false);

    (new SyncLeadWithCrm(FakeLeadData::make()))->handle($crm);

    expect($crm->calls['contact'])->toBe(0);
    Queue::assertNotPushed(CreateLeadDeal::class);
    Log::shouldHaveReceived('warning')->once();
});
