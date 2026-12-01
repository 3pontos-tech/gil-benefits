<?php

declare(strict_types=1);

use App\Support\Leads\LeadQuiz;

it('keeps the steps in the approved order', function (): void {
    expect(array_column(LeadQuiz::steps(), 'key'))
        ->toBe(['profile', 'team_size', 'contact_window', 'name', 'email', 'phone']);
});

it('gives every step a unique key, a label for the CRM and a question', function (): void {
    $steps = LeadQuiz::steps();

    expect(array_unique(array_column($steps, 'key')))->toHaveCount(count($steps));

    foreach ($steps as $step) {
        expect($step['label'])->not->toBeEmpty()
            ->and($step['question'])->not->toBeEmpty();
    }
});

it('asks the team size only of company profiles', function (): void {
    expect(array_column(LeadQuiz::path(['profile' => LeadQuiz::PROFILE_COMPANY]), 'key'))
        ->toBe(['profile', 'team_size', 'contact_window', 'name', 'email', 'phone'])
        ->and(array_column(LeadQuiz::path(['profile' => LeadQuiz::PROFILE_COLLABORATOR]), 'key'))
        ->toBe(['profile', 'contact_window', 'name', 'email', 'phone']);
});

it('offers the team size ranges as choices', function (): void {
    $team = collect(LeadQuiz::steps())->firstWhere('key', 'team_size');

    expect(array_column($team['options'], 'value'))->toBe(['5-15', '16-30', '31-70', '71-150', '150+']);
});

it('ends on the phone step, which is the one the modal normalizes', function (): void {
    expect(collect(LeadQuiz::steps())->last())
        ->toMatchArray(['key' => 'phone', 'type' => 'tel']);
});
