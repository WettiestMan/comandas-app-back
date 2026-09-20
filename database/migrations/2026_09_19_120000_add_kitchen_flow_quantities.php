<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('table_sessions', function (Blueprint $table) {
            $table->string('service_mode', 20)->default('COORDINATED')->after('notes');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('prepared_qty')->default(0)->after('quantity');
            $table->unsignedSmallInteger('released_qty')->default(0)->after('prepared_qty');
            $table->unsignedSmallInteger('served_qty')->default(0)->after('released_qty');
            $table->string('service_mode', 20)->nullable()->after('served_qty');
            $table->string('service_course', 20)->nullable()->after('service_mode');
            $table->unsignedInteger('kitchen_version')->default(0)->after('service_course');
            $table->foreignId('started_by')->nullable()->after('cancelled_by')->constrained('users')->nullOnDelete();
            $table->foreignId('prepared_by')->nullable()->after('started_by')->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->after('prepared_by')->constrained('users')->nullOnDelete();
            $table->foreignId('served_by')->nullable()->after('released_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('kitchen_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('reason_id')->nullable()->constrained('cancellation_reasons')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['order_item_id', 'type']);
        });

        Schema::create('kitchen_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60);
            $table->foreignId('table_id')->nullable()->constrained('tables')->nullOnDelete();
            $table->foreignId('table_session_id')->nullable()->constrained('table_sessions')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('id');
        });

        $ready = ['READY', 'WAITING_COORDINATION', 'READY_TO_SERVE', 'SERVED'];
        $released = ['READY_TO_SERVE', 'SERVED'];
        DB::table('order_items')->orderBy('id')->each(function ($item) use ($ready, $released) {
            $qty = (int) $item->quantity;
            $prepared = in_array($item->status, $ready, true) ? $qty : 0;
            $releasedQty = in_array($item->status, $released, true) ? $qty : 0;
            $served = $item->status === 'SERVED' ? $qty : 0;
            DB::table('order_items')->where('id', $item->id)->update([
                'prepared_qty' => $prepared,
                'released_qty' => $releasedQty,
                'served_qty' => $served,
                'service_mode' => 'COORDINATED',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_events');
        Schema::dropIfExists('kitchen_operations');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('started_by');
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropConstrainedForeignId('released_by');
            $table->dropConstrainedForeignId('served_by');
            $table->dropColumn([
                'prepared_qty',
                'released_qty',
                'served_qty',
                'service_mode',
                'service_course',
                'kitchen_version',
            ]);
        });
        Schema::table('table_sessions', function (Blueprint $table) {
            $table->dropColumn('service_mode');
        });
    }
};
