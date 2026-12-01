<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Filament\Concerns;

use App\Models\Users\User;
use Closure;
use Illuminate\Support\Str;

/**
 * The answers about the buyer that the journey and the checkout share: the name must carry a
 * surname, the WhatsApp is a mobile with area code, stored as E.164 (+55…), as the app API
 * does. The e-mail and an existing CPF identify the account and are not saved here.
 *
 * @property string $name
 * @property string $phone
 */
trait ConfirmsBuyerDetails
{
    /**
     * @return array<string, list<string|Closure>>
     */
    protected function nameRules(): array
    {
        return ['name' => ['required', 'string', 'max:255', static function (string $attribute, mixed $value, Closure $fail): void {
            if (! str_contains(Str::squish((string) $value), ' ')) {
                $fail('Falta o sobrenome.');
            }
        }]];
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    protected function phoneRules(): array
    {
        return ['phone' => ['required', static function (string $attribute, mixed $value, Closure $fail): void {
            if (preg_match('/^[1-9]{2}9\d{8}$/', (string) preg_replace('/\D/', '', (string) $value)) !== 1) {
                $fail('Confira o número: DDD e celular, com o 9 na frente.');
            }
        }]];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.required' => 'Conta pra gente o seu nome.',
            'phone.required' => 'Precisamos do seu WhatsApp.',
        ];
    }

    protected function saveBuyerDetails(User $user): void
    {
        $user->update(['name' => Str::squish($this->name)]);
        $user->detail?->update(['phone_number' => '+55' . preg_replace('/\D/', '', $this->phone)]);
    }

    protected function localPhone(string $stored): string
    {
        $digits = (string) preg_replace('/\D/', '', $stored);

        if (str_starts_with($digits, '55') && strlen($digits) > 11) {
            $digits = substr($digits, 2);
        }

        return match (strlen($digits)) {
            11 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 5), substr($digits, 7)),
            10 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 4), substr($digits, 6)),
            default => $digits,
        };
    }

    protected function maskedTaxId(string $taxId): string
    {
        $digits = (string) preg_replace('/\D/', '', $taxId);

        return strlen($digits) === 11 ? vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($digits)) : $digits;
    }
}
