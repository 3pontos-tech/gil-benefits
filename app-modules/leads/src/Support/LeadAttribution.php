<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Support;

use Illuminate\Http\Request;

final class LeadAttribution
{
    public const string SESSION_KEY = 'lead_attribution';

    /**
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

    public const int MAX_LENGTH = 512;

    /**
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
     * @return array<string, string>
     */
    public static function current(Request $request): array
    {
        $stored = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (! is_array($stored) || $stored === []) {
            return self::direct();
        }

        return array_intersect_key(
            array_filter($stored, is_string(...)),
            array_flip(self::PARAMETERS),
        );
    }

    /**
     * @return array{utm_source: string, utm_medium: string}
     */
    public static function direct(): array
    {
        return ['utm_source' => self::DIRECT_SOURCE, 'utm_medium' => self::DIRECT_MEDIUM];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function isCampaign(array $values): bool
    {
        $campaign = array_filter(
            array_intersect_key($values, array_flip(self::PARAMETERS)),
            fn (mixed $value): bool => is_string($value) && $value !== '',
        );

        return array_diff_assoc($campaign, self::direct()) !== [];
    }
}
