<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_plans', function (Blueprint $table): void {
            $table->text('description')->change();
        });
    }

    /**
     * Fails on a description longer than 255 characters instead of cutting it.
     */
    public function down(): void
    {
        Schema::table('billing_plans', function (Blueprint $table): void {
            $table->string('description')->change();
        });
    }
};
