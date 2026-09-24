<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('serie', 20)->unique();
            $table->unsignedInteger('current_number')->default(0);
            $table->timestamps();
        });

        $max = 0;
        if (Schema::hasTable('sales')) {
            foreach (DB::table('sales')->pluck('sale_number') as $number) {
                if (is_string($number) && preg_match('/^V001-(\d+)$/', $number, $matches) === 1) {
                    $max = max($max, (int) $matches[1]);
                }
            }
        }

        DB::table('sale_sequences')->insert([
            'serie' => 'V001',
            'current_number' => $max,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('sales', function (Blueprint $table) {
            $table->unique('account_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['account_id']);
        });
        Schema::dropIfExists('sale_sequences');
    }
};
