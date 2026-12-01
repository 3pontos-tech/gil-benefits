<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Events\Customer;

use TresPontosTech\Billing\Core\DTOs\CreateBillingCustomerDto;

final readonly class BillingCustomerRegistered
{
    public function __construct(
        public CreateBillingCustomerDto $dto,
    ) {}
}
