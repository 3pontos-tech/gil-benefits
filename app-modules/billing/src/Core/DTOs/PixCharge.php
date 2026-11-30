<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\DTOs;

use Illuminate\Support\Carbon;

final readonly class PixCharge
{
    public function __construct(
        public string $copyPasteCode,
        public string $qrCodeSvgUrl,
        public Carbon $expiresAt,
    ) {}
}
