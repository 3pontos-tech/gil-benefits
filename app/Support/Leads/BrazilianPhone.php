<?php

declare(strict_types=1);

namespace App\Support\Leads;

/**
 * Telefone brasileiro como o Clint espera: ddi e phone em campos separados, phone com
 * DDD mais número, só dígitos. As mesmas regras estão espelhadas no modal
 * (resources/views/components/lead-capture-modal.blade.php).
 */
final class BrazilianPhone
{
    public const string DDI = '55';

    /**
     * @return array{ddi: string, phone: string}|null null quando o número não é válido
     */
    public static function normalize(string $input): ?array
    {
        $digits = (string) preg_replace('/\D/', '', $input);

        // 55 na frente de 12 ou 13 dígitos é o DDI; com 10 ou 11 é o DDD de mesmo número (RS).
        if (in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, self::DDI)) {
            $digits = substr($digits, 2);
        }

        if (! in_array(strlen($digits), [10, 11], true)) {
            return null;
        }

        // DDD: dois dígitos, nenhum zero.
        if (preg_match('/^[1-9][1-9]/', $digits) !== 1) {
            return null;
        }

        // Celular tem 11 dígitos e começa com 9 depois do DDD.
        if (strlen($digits) === 11 && $digits[2] !== '9') {
            return null;
        }

        return ['ddi' => self::DDI, 'phone' => $digits];
    }
}
