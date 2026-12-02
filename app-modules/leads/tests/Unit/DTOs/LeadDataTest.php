<?php

declare(strict_types=1);

use TresPontosTech\Leads\Enums\ContactWindowEnum;
use TresPontosTech\Leads\Enums\LeadProfileEnum;
use TresPontosTech\Leads\Enums\TeamSizeEnum;
use TresPontosTech\Leads\Tests\Fakes\FakeLeadData;

it('does not put personal data in clear text in the log context', function (): void {
    $lead = FakeLeadData::make();

    $context = json_encode($lead->logContext());

    expect($context)->not->toContain('maria@empresa.com')
        ->and($context)->not->toContain('11912345678')
        ->and($context)->not->toContain('Maria')
        ->and($lead->logContext()['email'])->toBe('m***@empresa.com')
        ->and($lead->logContext()['phone'])->toBe('*********78');
});

it('reads the quiz answers as enums', function (): void {
    $lead = FakeLeadData::make();

    expect($lead->profile())->toBe(LeadProfileEnum::Company)
        ->and($lead->teamSize())->toBe(TeamSizeEnum::UpTo30)
        ->and($lead->contactWindow())->toBe(ContactWindowEnum::Morning);
});

it('has no enum for a question the lead did not answer', function (): void {
    $lead = FakeLeadData::make(['answers' => ['profile' => 'collaborator']]);

    expect($lead->profile())->toBe(LeadProfileEnum::Collaborator)
        ->and($lead->teamSize())->toBeNull()
        ->and($lead->contactWindow())->toBeNull();
});
