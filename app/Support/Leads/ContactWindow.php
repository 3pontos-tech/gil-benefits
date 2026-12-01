<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A janela de contato que a pessoa prefere (manhã, tarde ou noite) e o prazo que dela se
 * deriva: o início da janela no próximo dia útil, no fuso de São Paulo. É preferência, não
 * horário combinado, e o texto da atividade no CRM diz isso.
 */
final class ContactWindow
{
    public const string TIMEZONE = 'America/Sao_Paulo';

    /**
     * @var array<string, array{label: string, range: string, hour: int}>
     */
    private const array WINDOWS = [
        'morning' => ['label' => 'manhã', 'range' => '8h às 12h', 'hour' => 8],
        'afternoon' => ['label' => 'tarde', 'range' => '12h às 18h', 'hour' => 12],
        'evening' => ['label' => 'noite', 'range' => '18h às 21h', 'hour' => 18],
    ];

    public static function isKnown(string $window): bool
    {
        return isset(self::WINDOWS[$window]);
    }

    /**
     * Como a janela aparece no título e no texto da atividade, por exemplo "manhã (8h às 12h)".
     */
    public static function label(string $window): string
    {
        $definition = self::WINDOWS[$window];

        return $definition['label'] . ' (' . $definition['range'] . ')';
    }

    /**
     * O início da janela no próximo dia útil. Sexta, sábado e domingo caem na segunda.
     * Feriado não é considerado: é um pedido de retorno, não um compromisso.
     */
    public static function dueAt(string $window, CarbonInterface $now): CarbonImmutable
    {
        $day = CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)->addDay()->startOfDay();

        while ($day->isWeekend()) {
            $day = $day->addDay();
        }

        return $day->setTime(self::WINDOWS[$window]['hour'], 0);
    }
}
