<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('started_qty')->default(0)->after('quantity');
        });

        DB::table('order_items')->orderBy('id')->each(function (object $item): void {
            $quantity = (int) $item->quantity;
            $prepared = (int) $item->prepared_qty;
            $started = $prepared;
            if ($item->started_at !== null || in_array($item->status, [
                'IN_PREPARATION',
                'READY',
                'WAITING_COORDINATION',
                'READY_TO_SERVE',
                'SERVED',
            ], true)) {
                $started = max($prepared, $quantity);
            }

            DB::table('order_items')->where('id', $item->id)->update([
                'started_qty' => min($quantity, $started),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('started_qty');
        });
    }
};
