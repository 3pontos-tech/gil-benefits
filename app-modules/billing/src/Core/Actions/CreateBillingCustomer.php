<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Actions;

use TresPontosTech\Billing\Core\DTOs\CreateBillingCustomerDto;
use TresPontosTech\Billing\Core\Models\BillingCustomer;

final class CreateBillingCustomer
{
    /**
     * Two checkouts at once both create a customer at the gateway; the unique index keeps
     * the first one stored and the second keeps using it.
     */
    public function handle(CreateBillingCustomerDto $dto): BillingCustomer
    {
        return BillingCustomer::query()->createOrFirst([
            'billable_type' => $dto->billableType,
            'billable_id' => $dto->billableId,
            'provider' => $dto->provider,
        ], [
            'provider_customer_id' => $dto->providerCustomerId,
        ]);
    }
}
