<?php

declare(strict_types=1);

use App\Models\Users\User;
use TresPontosTech\Billing\Core\DTOs\CreateBillingCustomerDto;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\Billing\Core\Events\Customer\BillingCustomerRegistered;
use TresPontosTech\Billing\Core\Models\BillingCustomer;

function registerStripeCustomer(User $user, string $customerId): void
{
    event(new BillingCustomerRegistered(CreateBillingCustomerDto::make($user, BillingProviderEnum::Stripe, $customerId)));
}

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

it('stores the customer a gateway registered', function (): void {
    registerStripeCustomer($this->user, 'cus_1');

    expect(BillingCustomer::getProviderCustomerId($this->user, BillingProviderEnum::Stripe))->toBe('cus_1');
});

it('keeps the first customer when two checkouts register one at the same time', function (): void {
    registerStripeCustomer($this->user, 'cus_1');
    registerStripeCustomer($this->user, 'cus_2');

    expect(BillingCustomer::query()->sole()->provider_customer_id)->toBe('cus_1');
});

it('stores a new customer after the previous one was deleted', function (): void {
    registerStripeCustomer($this->user, 'cus_1');
    BillingCustomer::query()->sole()->delete();

    registerStripeCustomer($this->user, 'cus_2');

    expect(BillingCustomer::getProviderCustomerId($this->user, BillingProviderEnum::Stripe))->toBe('cus_2');
});
