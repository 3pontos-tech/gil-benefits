<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Enums;

use Filament\Support\Contracts\HasLabel;

enum LeadProfileEnum: string implements HasLabel
{
    case Company = 'company';
    case Collaborator = 'collaborator';

    public function getLabel(): string
    {
        return match ($this) {
            self::Company => 'RH ou gestor de uma empresa',
            self::Collaborator => 'Colaborador, quero indicar minha empresa',
        };
    }
}
