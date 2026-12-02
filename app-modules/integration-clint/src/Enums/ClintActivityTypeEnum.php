<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint\Enums;

enum ClintActivityTypeEnum: string
{
    case Task = 'TASK';
    case Schedule = 'SCHEDULE';
    case Whatsapp = 'WHATSAPP';
}
