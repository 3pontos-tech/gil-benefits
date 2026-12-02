<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Enums;

use Filament\Support\Contracts\HasLabel;

enum TeamSizeEnum: string implements HasLabel
{
    case UpTo15 = '5-15';
    case UpTo30 = '16-30';
    case UpTo70 = '31-70';
    case UpTo150 = '71-150';
    case Over150 = '150+';

    public function getLabel(): string
    {
        return match ($this) {
            self::UpTo15 => 'De 5 a 15 pessoas',
            self::UpTo30 => 'De 16 a 30 pessoas',
            self::UpTo70 => 'De 31 a 70 pessoas',
            self::UpTo150 => 'De 71 a 150 pessoas',
            self::Over150 => 'Mais de 150 pessoas',
        };
    }
}
