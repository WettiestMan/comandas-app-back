<?php

use App\Services\SaleService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SaleService::class)->backfillMissingFromPaidAccounts();
    }

    public function down(): void
    {
        app(SaleService::class)->revertBackfill();
    }
};
