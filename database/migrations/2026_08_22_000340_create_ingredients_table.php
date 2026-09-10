<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table) {

            $table->id();
            $table->foreignId('ingredient_category_id')->constrained('ingredient_categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->decimal('stock_current', 14, 4)->default(0);
            $table->decimal('stock_minimum', 14, 4)->default(0);
            $table->decimal('stock_maximum', 14, 4)->nullable();
            $table->decimal('average_cost', 12, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_stock_update')->nullable();
            $table->timestamps();
            $table->softDeletes();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingredients');
    }
};
