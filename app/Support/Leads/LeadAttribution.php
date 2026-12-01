<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Illuminate\Http\Request;

/**
 * Origem de campanha que acompanha o lead. Fica na sessão, por primeiro toque: a primeira
 * requisição da sessão que traz algum dos oito parâmetros vence e a navegação seguinte,
 * com ou sem parâmetro, nunca sobrescreve. Quem chega sem campanha vira origem direta,
 * com valor explícito.
 *
 * Isto é separado do cookie de cadastro (StoreSignupAttribution): aquele vale 30 dias e só
 * guarda as UTMs para o registro do usuário; este serve ao lead do modal.
 */
final class LeadAttribution
{
    public const string SESSION_KEY = 'lead_attribution';

    /**
     * Allowlist estrita: nada além destes oito chega à sessão, para não guardar
     * identificador pessoal que alguém ponha na URL.
     *
     * @var list<string>
     */
    public const array PARAMETERS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'gclid',
        'gbraid',
        'wbraid',
    ];

    public const string DIRECT_SOURCE = 'direct';

    public const string DIRECT_MEDIUM = 'none';

    /**
     * Valores maiores que isto são lixo, não campanha: são descartados, nunca truncados
     * (um gclid cortado deixa de casar com o clique no Google Ads).
     */
    public const int MAX_LENGTH = 512;

    /**
     * Os parâmetros permitidos presentes na query string, intactos.
     *
     * @return array<string, string>
     */
    public static function fromQuery(Request $request): array
    {
        $found = [];

        foreach (self::PARAMETERS as $parameter) {
            $value = $request->query($parameter);

            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($value === '' || mb_strlen($value) > self::MAX_LENGTH) {
                continue;
            }

            $found[$parameter] = $value;
        }

        return $found;
    }

    /**
     * O que vai com o lead: a campanha da entrada ou, sem ela, a origem direta.
     *
     * @return array<string, string>
     */
    public static function current(Request $request): array
    {
        $stored = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (! is_array($stored) || $stored === []) {
            return ['utm_source' => self::DIRECT_SOURCE, 'utm_medium' => self::DIRECT_MEDIUM];
        }

        return array_intersect_key(
            array_filter($stored, is_string(...)),
            array_flip(self::PARAMETERS),
        );
    }
}
