<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Http\Controllers;

use App\Models\Users\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use TresPontosTech\IntegrationPonte\Actions\FindUserByIdentifiers;

/**
 * Tells Ponte which account a person on WhatsApp is. Nobody found is an answer, not an error:
 * an empty list, the same for an unknown e-mail and for a CPF that does not match, so nothing
 * says who is a customer.
 */
final class ResolveController
{
    /** What Ponte accepts in a label. */
    private const int LABEL_MAX_LENGTH = 120;

    public function __invoke(Request $request, FindUserByIdentifiers $findUser): JsonResponse
    {
        $user = $findUser->execute(
            $request->json('identifiers.email'),
            $request->json('identifiers.cpf_prefix'),
        );

        return response()->json([
            'links' => $user instanceof User ? [[
                'external_id' => $user->id,
                'label' => Str::substr($user->name, 0, self::LABEL_MAX_LENGTH),
                // Where Ponte sends the verification code: always the address on the account.
                'email' => $user->email,
            ]] : [],
        ]);
    }
}
