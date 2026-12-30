<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Actions;

use App\Models\Users\User;
use TresPontosTech\User\Support\EmailAddress;

/**
 * Finds the account behind what a person typed on WhatsApp. It needs both the e-mail and the
 * first digits of the CPF: an e-mail alone is easy to know about somebody else.
 */
final class FindUserByIdentifiers
{
    private const int CPF_LENGTH = 11;

    public function execute(mixed $email, mixed $cpfPrefix): ?User
    {
        if (! is_string($email) || ! is_string($cpfPrefix) || preg_match('/^\d{3}$/', $cpfPrefix) !== 1) {
            return null;
        }

        $user = User::query()
            ->with('detail')
            ->where('email', EmailAddress::normalize($email))
            ->first();

        // The CPF lives in user_details.tax_id, saved with the mask in some rows and without
        // it in others.
        $cpf = preg_replace('/\D/', '', (string) $user?->detail?->tax_id) ?? '';

        return strlen($cpf) === self::CPF_LENGTH && str_starts_with($cpf, $cpfPrefix) ? $user : null;
    }
}
