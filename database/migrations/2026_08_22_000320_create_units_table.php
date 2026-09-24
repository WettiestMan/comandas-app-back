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
        Schema::create('units', function (Blueprint $table) {

            $table->id();
            $table->string('name', 50);
            $table->string('abbreviation', 10);
            $table->string('type', 20);
            $table->foreignId('base_unit_id')->nullable()->constrained('units');
            $table->decimal('conversion_factor', 14, 6)->default(1);
            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
