<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Http\Controllers;

use App\Models\Users\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\IntegrationPonte\Actions\ListUserCompanies;

/**
 * The person's companies, as options of a ticket field in Ponte. With none Ponte asks in
 * writing, with one it uses it without asking, and with several the person taps theirs.
 */
final class CompanyOptionsController
{
    /** What Ponte accepts in a label. One label over it makes Ponte ignore the whole list. */
    private const int LABEL_MAX_LENGTH = 120;

    public function __invoke(Request $request, ListUserCompanies $companies): JsonResponse
    {
        $externalId = $request->json('external_id');

        // Ponte's connection check sends an id that is not a uuid, and Postgres raises an
        // error instead of finding nothing when it compares one with a uuid column.
        $user = Str::isUuid($externalId) ? User::query()->find($externalId) : null;

        if (! $user instanceof User) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'result' => [
                'options' => $companies->execute($user)->map(fn (Company $company): array => [
                    'value' => $company->id,
                    'label' => Str::substr($company->name, 0, self::LABEL_MAX_LENGTH),
                ]),
            ],
        ]);
    }
}
