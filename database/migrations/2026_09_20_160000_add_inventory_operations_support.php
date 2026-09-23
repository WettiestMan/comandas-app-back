<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('reason', 40)->default('OUT')->after('type');
            $table->string('idempotency_key', 120)->nullable()->unique()->after('notes');
            $table->foreignId('reversed_movement_id')->nullable()->after('idempotency_key')->constrained('inventory_movements')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->after('ingredient_id')->constrained('warehouses')->nullOnDelete();
        });

        Schema::table('wastes', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
            $table->string('origin', 20)->default('STOCK')->after('code');
            $table->boolean('affects_stock')->default(true)->after('origin');
            $table->foreignId('waste_reason_id')->nullable()->after('reason')->constrained('waste_reasons')->nullOnDelete();
            $table->foreignId('source_movement_id')->nullable()->after('waste_reason_id')->constrained('inventory_movements')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->after('source_movement_id')->constrained('order_items')->nullOnDelete();
            $table->decimal('unit_cost', 12, 4)->default(0)->after('quantity');
            $table->decimal('total_cost', 12, 4)->default(0)->after('unit_cost');
            $table->decimal('stock_before', 14, 4)->nullable()->after('total_cost');
            $table->decimal('stock_after', 14, 4)->nullable()->after('stock_before');
            $table->string('idempotency_key', 120)->nullable()->unique()->after('notes');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('inventory_consumed_qty')->default(0)->after('inventory_deducted');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('inventory_consumed_qty');
        });

        Schema::table('wastes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_item_id');
            $table->dropConstrainedForeignId('source_movement_id');
            $table->dropConstrainedForeignId('waste_reason_id');
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn([
                'code',
                'origin',
                'affects_stock',
                'unit_cost',
                'total_cost',
                'stock_before',
                'stock_after',
                'idempotency_key',
            ]);
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_movement_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['reason', 'idempotency_key']);
        });
    }
};
