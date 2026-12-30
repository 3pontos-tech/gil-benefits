<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Actions;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use TresPontosTech\Company\Models\Company;

/**
 * The companies a person owns or is an active member of, the same ones the app panel lists,
 * except the shared company everyone is attached to: nobody recognises it as theirs.
 */
final class ListUserCompanies
{
    /**
     * @return Collection<int, Company>
     */
    public function execute(User $user): Collection
    {
        $memberships = $user->companies()->wherePivot('active', true)->select('companies.id');

        return Company::query()
            ->withoutDefault()
            ->where(fn (Builder $query): Builder => $query->where('user_id', $user->id)->orWhereIn('id', $memberships))
            ->orderBy('name')
            ->get();
    }
}
