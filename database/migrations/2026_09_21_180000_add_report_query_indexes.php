<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->index('closed_at');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->index('created_at');
        });
        Schema::table('accounts', function (Blueprint $table): void {
            $table->index('closed_at');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->index('sent_at');
            $table->index('started_at');
            $table->index('ready_at');
            $table->index('served_at');
        });
        Schema::table('wastes', function (Blueprint $table): void {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex(['closed_at']);
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropIndex(['closed_at']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex(['sent_at']);
            $table->dropIndex(['started_at']);
            $table->dropIndex(['ready_at']);
            $table->dropIndex(['served_at']);
        });
        Schema::table('wastes', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });
    }
};
