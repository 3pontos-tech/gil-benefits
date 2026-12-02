<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

enum ContactWindowEnum: string implements HasLabel
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Evening = 'evening';

    public const string TIMEZONE = 'America/Sao_Paulo';

    public function getLabel(): string
    {
        return match ($this) {
            self::Morning => 'Manhã',
            self::Afternoon => 'Tarde',
            self::Evening => 'Noite',
        };
    }

    public function preference(): string
    {
        return match ($this) {
            self::Morning => 'manhã (8h às 12h)',
            self::Afternoon => 'tarde (12h às 18h)',
            self::Evening => 'noite (18h às 21h)',
        };
    }

    public function startHour(): int
    {
        return match ($this) {
            self::Morning => 8,
            self::Afternoon => 12,
            self::Evening => 18,
        };
    }

    public function dueAt(CarbonInterface $now): CarbonImmutable
    {
        $day = CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)->addDay()->startOfDay();

        while ($day->isWeekend()) {
            $day = $day->addDay();
        }

        return $day->setTime($this->startHour(), 0);
    }
}
