<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationStripe\Providers;

use Illuminate\Support\ServiceProvider;
use Stripe\StripeClient;
use TresPontosTech\Billing\Core\BillingManager;
use TresPontosTech\Billing\Core\Contracts\BillingContract;
use TresPontosTech\Billing\Core\Enums\BillingProviderEnum;
use TresPontosTech\IntegrationStripe\Commands\CreateStripePlanCommand;
use TresPontosTech\IntegrationStripe\Commands\CreateStripeWebhookCommand;
use TresPontosTech\IntegrationStripe\StripeAdapter;
use TresPontosTech\IntegrationStripe\StripeApi;

class IntegrationStripeServiceProvider extends ServiceProvider
{
    /**
     * With retries on, the SDK sends every create call with an idempotency key and retries a
     * timeout with that same key: a request Stripe already accepted is answered again instead
     * of opening a second subscription, payment or coupon.
     */
    private const int NETWORK_RETRIES = 2;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/stripe.php', 'stripe');

        $this->app->bind(StripeApi::class, fn (): StripeApi => new StripeApi(
            new StripeClient(['api_key' => $this->secretKey(), 'max_network_retries' => self::NETWORK_RETRIES]),
        ));
    }

    public function boot(): void
    {
        $this->commands([CreateStripePlanCommand::class, CreateStripeWebhookCommand::class]);

        $this->loadRoutesFrom(__DIR__ . '/../../routes/integration-stripe-routes.php');

        $this->registerBillingDriver();
    }

    /**
     * Deferred to booted() because BillingManager must already be bound as a singleton by
     * BillingServiceProvider: Manager::extend() stores the creator on the instance.
     */
    private function registerBillingDriver(): void
    {
        $this->app->booted(function (): void {
            $container = $this->app;

            $this->app->make(BillingManager::class)->extend(
                BillingProviderEnum::Stripe->value,
                fn (): BillingContract => new StripeAdapter($container->make(StripeApi::class)),
            );
        });
    }

    /**
     * The SDK refuses an empty key as soon as the client is built, and the driver is built on
     * every company panel request. A missing key becomes null, which the SDK only refuses
     * when a call is actually made to Stripe.
     */
    private function secretKey(): ?string
    {
        $secret = config('stripe.secret');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }
}
