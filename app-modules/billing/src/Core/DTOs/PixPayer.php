<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\DTOs;

/**
 * The IP address and user agent prove the buyer accepted the Pix Automático mandate
 * online; the gateway refuses the recurring Pix without them.
 */
final readonly class PixPayer
{
    public function __construct(
        public string $name,
        public string $email,
        public string $taxId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
