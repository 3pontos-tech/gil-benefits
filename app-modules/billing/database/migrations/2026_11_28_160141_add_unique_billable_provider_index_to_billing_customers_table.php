<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string INDEX = 'billing_customers_billable_provider_unique';

    /**
     * Partial, so a soft-deleted customer does not block a new one for the same provider.
     */
    public function up(): void
    {
        DB::statement(sprintf(
            'create unique index %s on billing_customers (billable_type, billable_id, provider) where deleted_at is null',
            self::INDEX,
        ));
    }

    public function down(): void
    {
        DB::statement(sprintf('drop index %s', self::INDEX));
    }
};
