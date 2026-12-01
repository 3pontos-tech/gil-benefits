<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Listeners;

use TresPontosTech\Billing\Core\Actions\CreateBillingCustomer;
use TresPontosTech\Billing\Core\Events\Customer\BillingCustomerRegistered;

final readonly class StoreBillingCustomer
{
    public function __construct(private CreateBillingCustomer $action) {}

    public function handle(BillingCustomerRegistered $event): void
    {
        $this->action->handle($event->dto);
    }
}
