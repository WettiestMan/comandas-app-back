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
        Schema::create('kitchen_tickets', function (Blueprint $table) {

            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('preparation_area_id')->constrained('preparation_areas')->restrictOnDelete();
            $table->string('table_number', 20);
            $table->string('account_label', 100)->nullable();
            $table->string('status', 30)->default('PENDING')->index();
            $table->smallInteger('priority')->default(0);
            $table->smallInteger('items_count')->default(0);
            $table->smallInteger('items_ready_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('estimated_completion_at')->nullable();
            $table->timestamps();
            $table->index(['preparation_area_id', 'status']);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kitchen_tickets');
    }
};
