<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->string('custody_state', 20)
                ->default('at_vendor')
                ->after('status')
                ->index('idx_cnt_custody_state');
        });

        DB::table('containers')->where('status', 'damaged')->update(['custody_state' => 'damaged']);
        DB::table('containers')->where('status', 'retired')->update(['custody_state' => 'retired']);
        DB::table('containers')
            ->where('status', 'active')
            ->whereNull('assigned_vendor_id')
            ->update(['custody_state' => 'at_depot']);

        Schema::table('collection_events', function (Blueprint $table) {
            $table->foreignId('daily_trip_id')
                ->nullable()
                ->after('collector_id')
                ->constrained('daily_trips')
                ->nullOnDelete();
            $table->string('handling_mode', 20)
                ->default('swap')
                ->after('scan_method');
            $table->decimal('density_used', 6, 4)
                ->default(0.9200)
                ->after('volume_kg');
            $table->decimal('weighbridge_kg', 10, 2)
                ->nullable()
                ->after('density_used');
            $table->boolean('weighbridge_mismatch_flag')
                ->default(false)
                ->after('weighbridge_kg')
                ->index('idx_ce_wb_flag');
            $table->boolean('gps_low_accuracy_flag')
                ->default(false)
                ->after('gps_mismatch_flag')
                ->index('idx_ce_gps_acc_flag');
            $table->boolean('inactive_vendor_flag')
                ->default(false)
                ->after('inactive_container_flag')
                ->index('idx_ce_inact_vnd_flag');
        });

        Schema::create('collection_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_event_id')
                ->unique()
                ->constrained('collection_events')
                ->cascadeOnDelete();
            $table->char('token', 64)->unique();
            $table->string('status', 20)->default('pending')->index('idx_cnf_status');
            $table->string('channel', 20)->nullable();
            $table->string('recipient_phone', 40)->nullable();
            $table->timestamp('expires_at')->index('idx_cnf_expires');
            $table->timestamp('responded_at')->nullable();
            $table->string('dispute_reason', 500)->nullable();
            $table->string('responded_ip', 45)->nullable();
            $table->timestamps();
        });

        // SQLite rebuilds collection_events when adding foreign keys, which drops its triggers.
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER IF NOT EXISTS trg_collection_events_no_update
                BEFORE UPDATE ON \"collection_events\"
                BEGIN
                    SELECT RAISE(ABORT, 'Append-only violation: updates are prohibited.');
                END;
            ");
            DB::unprepared("
                CREATE TRIGGER IF NOT EXISTS trg_collection_events_no_delete
                BEFORE DELETE ON \"collection_events\"
                BEGIN
                    SELECT RAISE(ABORT, 'Append-only violation: deletes are prohibited.');
                END;
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_confirmations');

        Schema::table('collection_events', function (Blueprint $table) {
            $table->dropIndex('idx_ce_wb_flag');
            $table->dropIndex('idx_ce_gps_acc_flag');
            $table->dropIndex('idx_ce_inact_vnd_flag');
            $table->dropConstrainedForeignId('daily_trip_id');
            $table->dropColumn([
                'handling_mode',
                'density_used',
                'weighbridge_kg',
                'weighbridge_mismatch_flag',
                'gps_low_accuracy_flag',
                'inactive_vendor_flag',
            ]);
        });

        Schema::table('containers', function (Blueprint $table) {
            $table->dropIndex('idx_cnt_custody_state');
            $table->dropColumn('custody_state');
        });
    }
};
