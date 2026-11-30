<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->foreignId('assigned_collector_id')
                ->nullable()
                ->after('area_zone')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::table('collection_events', function (Blueprint $table) {
            $table->boolean('container_overload_flag')
                ->default(false)
                ->after('container_mismatch_flag')
                ->index('idx_ce_overload_flag');
            $table->boolean('inactive_container_flag')
                ->default(false)
                ->after('container_overload_flag')
                ->index('idx_ce_inactive_cnt_flag');
            $table->timestamp('receipt_sent_at')
                ->nullable()
                ->after('receipt_channel');
        });
    }

    public function down(): void
    {
        Schema::table('collection_events', function (Blueprint $table) {
            $table->dropIndex('idx_ce_overload_flag');
            $table->dropIndex('idx_ce_inactive_cnt_flag');
            $table->dropColumn([
                'container_overload_flag',
                'inactive_container_flag',
                'receipt_sent_at',
            ]);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_collector_id');
        });
    }
};
