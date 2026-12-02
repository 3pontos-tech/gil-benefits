<?php

declare(strict_types=1);

use TresPontosTech\Leads\Support\BrazilianPhone;

it('splits a valid number into ddi and phone with only digits', function (string $input, string $phone): void {
    expect(BrazilianPhone::normalize($input))->toBe(['ddi' => '55', 'phone' => $phone]);
})->with([
    'mobile with mask' => ['(11) 91234-5678', '11912345678'],
    'mobile digits only' => ['11912345678', '11912345678'],
    'landline' => ['(11) 3123-4567', '1131234567'],
    'with ddi' => ['+55 11 91234-5678', '11912345678'],
    'ddd 55 is not mistaken for the ddi' => ['(55) 91234-5678', '55912345678'],
]);

it('refuses a number without ddd or with too few digits', function (string $input): void {
    expect(BrazilianPhone::normalize($input))->toBeNull();
})->with([
    'without ddd' => ['91234-5678'],
    'too few digits' => ['(11) 9123-45'],
    'too many digits' => ['11912345678999'],
    'empty' => [''],
    'letters only' => ['abc'],
]);

it('refuses an invalid ddd', function (string $input): void {
    expect(BrazilianPhone::normalize($input))->toBeNull();
})->with([
    'zero ddd' => ['(01) 91234-5678'],
    'zero second digit' => ['(10) 91234-5678'],
]);

it('requires mobile numbers with 11 digits to start with 9 after the ddd', function (): void {
    expect(BrazilianPhone::normalize('(11) 81234-5678'))->toBeNull();
});
