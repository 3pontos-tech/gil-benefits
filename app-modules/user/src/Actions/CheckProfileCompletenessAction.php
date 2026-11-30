<?php

declare(strict_types=1);

namespace TresPontosTech\User\Actions;

use App\Models\Users\User;

class CheckProfileCompletenessAction
{
    public function handle(User $user): bool
    {
        return filled($user->detail?->phone_number)
            && filled($user->name)
            && filled($user->email);
    }
}
