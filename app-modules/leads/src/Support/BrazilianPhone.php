<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Support;

final class BrazilianPhone
{
    public const string DDI = '55';

    /**
     * @return array{ddi: string, phone: string}|null
     */
    public static function normalize(string $input): ?array
    {
        $digits = (string) preg_replace('/\D/', '', $input);

        if (in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, self::DDI)) {
            $digits = substr($digits, 2);
        }

        if (! in_array(strlen($digits), [10, 11], true)) {
            return null;
        }

        if (preg_match('/^[1-9][1-9]/', $digits) !== 1) {
            return null;
        }

        if (strlen($digits) === 11 && $digits[2] !== '9') {
            return null;
        }

        return ['ddi' => self::DDI, 'phone' => $digits];
    }
}
