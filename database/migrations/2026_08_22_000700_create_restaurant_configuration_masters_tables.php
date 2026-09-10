<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Restaurantes
        Schema::create('restaurants', function (Blueprint $table) {
            $table->id();
            $table->string('commercial_name', 255);
            $table->string('legal_name', 255)->nullable();
            $table->string('tax_id', 30)->nullable(); // RUC
            $table->string('address', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('logo_url', 500)->nullable();
            $table->string('currency', 10)->default('PEN');
            $table->string('currency_symbol', 10)->default('S/');
            $table->string('timezone', 100)->default('America/Lima');
            $table->string('country', 100)->default('PE');
            $table->string('language', 10)->default('es');
            $table->decimal('service_charge_percentage', 5, 2)->default(0);
            $table->boolean('service_charge_enabled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 2. Sedes (Branches)
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('code', 50)->nullable()->unique();
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 3. Almacenes (Warehouses)
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 50)->nullable()->unique();
            $table->string('name', 150);
            $table->string('type', 50)->default('GENERAL');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 4. Stock por Almacen (Warehouse Stock)
        Schema::create('warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
            $table->decimal('stock_current', 14, 4)->default(0);
            $table->decimal('stock_minimum', 14, 4)->default(0);
            $table->decimal('stock_maximum', 14, 4)->nullable();
            $table->timestamps();
            $table->unique(['warehouse_id', 'ingredient_id']);
        });

        // 5. Metodos de Pago Dinamicos
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('icon', 50)->nullable();
            $table->boolean('requires_reference')->default(false);
            $table->boolean('allows_change')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // 6. Impuestos Dinamicos (Taxes)
        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->decimal('rate', 6, 4); // 0.1800 para 18%
            $table->boolean('is_included_in_price')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 7. Motivos de Cancelacion
        Schema::create('cancellation_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 8. Motivos de Merma
        Schema::create('waste_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 9. Horarios de Restaurante (Schedules)
        Schema::create('restaurant_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->smallInteger('day_of_week'); // 0: Domingo, 1: Lunes... 6: Sabado
            $table->time('open_time')->default('11:00:00');
            $table->time('close_time')->default('23:00:00');
            $table->boolean('is_closed')->default(false);
            $table->timestamps();
        });

        // 10. Turnos (Shifts)
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('name', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 11. Variantes de Producto
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name', 150);
            $table->decimal('price_adjustment', 12, 2)->default(0);
            $table->decimal('cost_adjustment', 12, 2)->default(0);
            $table->integer('preparation_time_adjustment')->default(0);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // 12. Agregar columnas visuales y espaciales a tables y branch a zones
        Schema::table('restaurant_zones', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 50)->nullable();
        });

        Schema::table('tables', function (Blueprint $table) {
            $table->string('code', 50)->nullable();
            $table->integer('position_x')->default(50);
            $table->integer('position_y')->default(50);
            $table->string('shape', 30)->default('square');
            $table->integer('width')->default(80);
            $table->integer('height')->default(80);
        });

        // 13. Agregar tolerancia y advertencias a preparation_areas
        Schema::table('preparation_areas', function (Blueprint $table) {
            $table->integer('target_time_minutes')->default(15);
            $table->integer('warning_percentage')->default(70);
            $table->integer('delayed_percentage')->default(100);
        });
    }

    public function down(): void
    {
        Schema::table('preparation_areas', function (Blueprint $table) {
            $table->dropColumn(['target_time_minutes', 'warning_percentage', 'delayed_percentage']);
        });
        Schema::table('tables', function (Blueprint $table) {
            $table->dropColumn(['code', 'position_x', 'position_y', 'shape', 'width', 'height']);
        });
        Schema::table('restaurant_zones', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
            $table->dropColumn(['branch_id', 'code']);
        });
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('restaurant_schedules');
        Schema::dropIfExists('waste_reasons');
        Schema::dropIfExists('cancellation_reasons');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('warehouse_stocks');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('restaurants');
    }
};
