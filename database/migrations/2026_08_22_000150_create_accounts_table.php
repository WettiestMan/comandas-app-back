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
        Schema::create('accounts', function (Blueprint $table) {

            $table->id();
            $table->foreignId('table_session_id')->constrained('table_sessions')->restrictOnDelete();
            $table->string('label', 100)->nullable();
            $table->string('customer_name', 255)->nullable();
            $table->string('status', 20)->default('OPEN')->index();
            $table->foreignId('transferred_from_id')->nullable()->constrained('accounts');
            $table->foreignId('transferred_to_table_session_id')->nullable()->constrained('table_sessions');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
