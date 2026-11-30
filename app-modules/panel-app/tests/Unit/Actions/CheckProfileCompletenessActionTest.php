<?php

declare(strict_types=1);

use App\Models\Users\Detail;
use App\Models\Users\User;
use TresPontosTech\PanelApp\Actions\CheckProfileCompletenessAction;

function profileOf(?string $name, ?string $email, ?string $phone): User
{
    $user = new User(['name' => $name, 'email' => $email]);
    $user->setRelation('detail', new Detail(['phone_number' => $phone]));

    return $user;
}

it('treats a profile as complete only with phone, name and email filled', function (User $user, bool $complete): void {
    expect((new CheckProfileCompletenessAction)->handle($user))->toBe($complete);
})->with([
    'everything filled' => [fn (): User => profileOf('Ana', 'ana@flamma.com', '+5511987654321'), true],
    'blank phone' => [fn (): User => profileOf('Ana', 'ana@flamma.com', null), false],
    'blank name' => [fn (): User => profileOf('', 'ana@flamma.com', '+5511987654321'), false],
    'blank email' => [fn (): User => profileOf('Ana', '', '+5511987654321'), false],
    'no details' => [fn (): User => tap(new User(['name' => 'Ana', 'email' => 'ana@flamma.com']))->setRelation('detail', null), false],
]);
