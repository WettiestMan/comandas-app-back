<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('name');
        });

        Schema::table('cancellation_reasons', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });

        Schema::table('waste_reasons', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });

        Schema::table('ingredients', function (Blueprint $table) {
            $table->foreignId('warehouse_id')
                ->nullable()
                ->after('unit_id')
                ->constrained('warehouses')
                ->nullOnDelete();
        });

        Schema::create('order_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('color', 20)->default('blue');
            $table->unsignedInteger('flow_order')->default(1);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->index('flow_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_statuses');

        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });

        Schema::table('waste_reasons', function (Blueprint $table) {
            $table->dropColumn('description');
        });

        Schema::table('cancellation_reasons', function (Blueprint $table) {
            $table->dropColumn('description');
        });

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
