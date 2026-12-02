<?php

declare(strict_types=1);

use TresPontosTech\Leads\Enums\ContactWindowEnum;
use TresPontosTech\Leads\Enums\LeadProfileEnum;
use TresPontosTech\Leads\Enums\TeamSizeEnum;
use TresPontosTech\Leads\Support\LeadQuiz;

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
    expect(array_column(LeadQuiz::path(['profile' => LeadProfileEnum::Company->value]), 'key'))
        ->toBe(['profile', 'team_size', 'contact_window', 'name', 'email', 'phone'])
        ->and(array_column(LeadQuiz::path(['profile' => LeadProfileEnum::Collaborator->value]), 'key'))
        ->toBe(['profile', 'contact_window', 'name', 'email', 'phone']);
});

it('offers every choice from its enum, so the form and the CRM read the same values', function (): void {
    expect(LeadQuiz::choiceValues())->toBe([
        'profile' => array_column(LeadProfileEnum::cases(), 'value'),
        'team_size' => ['5-15', '16-30', '31-70', '71-150', '150+'],
        'contact_window' => array_column(ContactWindowEnum::cases(), 'value'),
    ]);

    $team = collect(LeadQuiz::steps())->firstWhere('key', 'team_size');

    expect(array_column($team['options'], 'label'))
        ->toBe(array_map(fn (TeamSizeEnum $size): string => $size->getLabel(), TeamSizeEnum::cases()));
});

it('ends on the phone step, which is the one the modal normalizes', function (): void {
    expect(collect(LeadQuiz::steps())->last())
        ->toMatchArray(['key' => 'phone', 'type' => 'tel']);
});
