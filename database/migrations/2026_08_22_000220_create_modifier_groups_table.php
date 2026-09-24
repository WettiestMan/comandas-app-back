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
        Schema::create('modifier_groups', function (Blueprint $table) {

            $table->id();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('selection_type', 20)->default('SINGLE');
            $table->boolean('is_required')->default(false);
            $table->smallInteger('min_selections')->default(0);
            $table->smallInteger('max_selections')->default(1);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modifier_groups');
    }
};
