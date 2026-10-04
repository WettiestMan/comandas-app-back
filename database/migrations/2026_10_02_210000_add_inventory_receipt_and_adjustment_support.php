<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjustment_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('document_reference', 80)->nullable()->after('notes');
            $table->foreignId('supplier_id')->nullable()->after('document_reference')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('adjustment_reason_id')->nullable()->after('supplier_id')->constrained('adjustment_reasons')->nullOnDelete();
        });

        DB::table('adjustment_reasons')->insert([
            ['code' => 'COUNT_DIFF', 'name' => 'Diferencia de conteo', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'SHRINKAGE', 'name' => 'Merma no registrada', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'DAMAGE', 'name' => 'Daño o pérdida', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'OTHER', 'name' => 'Otro', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        if (DB::table('suppliers')->count() === 0) {
            DB::table('suppliers')->insert([
                [
                    'name' => 'Distribuidora San Pedro',
                    'contact_name' => null,
                    'phone' => null,
                    'email' => null,
                    'address' => null,
                    'tax_id' => null,
                    'notes' => null,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'name' => 'Abarrotes del Valle',
                    'contact_name' => null,
                    'phone' => null,
                    'email' => null,
                    'address' => null,
                    'tax_id' => null,
                    'notes' => null,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('adjustment_reason_id');
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn('document_reference');
        });

        Schema::dropIfExists('adjustment_reasons');
    }
};
