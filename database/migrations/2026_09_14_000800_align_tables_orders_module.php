<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tables')->where('status', 'LIBRE')->update(['status' => 'AVAILABLE']);

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->change();
            $table->foreignId('table_id')->nullable()->constrained('tables')->restrictOnDelete();
            $table->unsignedInteger('number')->nullable();
        });

        Schema::table('table_sessions', function (Blueprint $table) {
            $table->foreignId('waiter_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->string('name', 150)->nullable();
            $table->smallInteger('diner_count')->default(1);
            $table->boolean('is_general')->default(false);
        });

        Schema::table('allergens', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->unique();
            $table->string('contains_label', 150)->nullable();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('short_name', 50)->nullable();
        });

        Schema::table('modifier_groups', function (Blueprint $table) {
            $table->string('dish_modifier_name', 150)->nullable();
        });

        Schema::create('diners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('table_session_id')->constrained('table_sessions')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('name', 150);
            $table->timestamps();
            $table->index('table_session_id');
        });

        Schema::create('account_diner', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('diner_id')->constrained('diners')->cascadeOnDelete();
            $table->unique(['account_id', 'diner_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->json('removed_ingredients')->nullable();
            $table->boolean('allergen_warning')->default(false);
            $table->boolean('allergen_acknowledged')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->foreignId('cancellation_reason_id')->nullable()->constrained('cancellation_reasons')->nullOnDelete();
            $table->text('cancellation_note')->nullable();
        });

        Schema::create('account_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->index(['account_id', 'order_item_id']);
            $table->index('order_item_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('sale_id')->nullable()->change();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->restrictOnDelete();
            $table->decimal('received_amount', 12, 2)->nullable();
            $table->decimal('change_amount', 12, 2)->default(0);
            $table->index('account_id');
            $table->index('payment_method_id');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX table_sessions_one_open_per_table ON table_sessions (table_id) WHERE status = 'OPEN'");
            DB::statement("CREATE UNIQUE INDEX orders_one_draft_per_session ON orders (table_session_id) WHERE status = 'DRAFT'");
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS table_sessions_one_open_per_table');
            DB::statement('DROP INDEX IF EXISTS orders_one_draft_per_session');
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_id');
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropColumn(['received_amount', 'change_amount']);
        });

        Schema::dropIfExists('account_item_allocations');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancellation_reason_id');
            $table->dropColumn([
                'removed_ingredients',
                'allergen_warning',
                'allergen_acknowledged',
                'sent_at',
                'started_at',
                'ready_at',
                'cancellation_note',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('table_id');
            $table->dropColumn('number');
            $table->foreignId('account_id')->nullable(false)->change();
        });

        Schema::dropIfExists('account_diner');
        Schema::dropIfExists('diners');

        Schema::table('modifier_groups', function (Blueprint $table) {
            $table->dropColumn('dish_modifier_name');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('short_name');
        });

        Schema::table('allergens', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'contains_label']);
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['name', 'diner_count', 'is_general']);
        });

        Schema::table('table_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('waiter_id');
        });
    }
};
