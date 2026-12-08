<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 32)->unique();
            $table->string('mode', 20)->default('segregated')->index(); // segregated | mass_balance
            $table->foreignId('storage_location_id')->constrained('storage_locations')->restrictOnDelete();
            $table->decimal('total_liters', 12, 4);
            $table->decimal('total_kg', 12, 4);
            $table->unsignedInteger('collection_count');
            $table->unsignedInteger('vendor_count');
            $table->boolean('has_animal_origin')->default(false)->index();
            $table->decimal('weighted_ffa', 8, 4)->nullable();
            $table->decimal('weighted_miu', 8, 4)->nullable();
            $table->decimal('readings_missing_pct', 6, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // Append-only: no updated_at column.
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('batch_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('collection_event_id')->constrained('collection_events')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();

            // Immutable vendor & collection snapshots as at batch creation (FR-A15, FR-A16).
            $table->string('vendor_code_snapshot', 40);
            $table->string('vendor_name_snapshot', 150);
            $table->string('vendor_tier_snapshot', 20);
            $table->boolean('has_animal_origin_snapshot')->default(false);
            $table->string('iscc_status_snapshot', 20)->default('none');

            $table->decimal('liters_allocated', 12, 4);
            $table->decimal('kg_allocated', 12, 4);
            $table->decimal('density_used', 6, 4);
            $table->decimal('weighbridge_kg', 10, 2)->nullable();
            $table->decimal('field_ffa_percent', 5, 2)->nullable();
            $table->decimal('field_miu_percent', 5, 2)->nullable();

            $table->boolean('gps_mismatch_flag')->default(false);
            $table->boolean('volume_above_expected_flag')->default(false);
            $table->boolean('weighbridge_mismatch_flag')->default(false);
            $table->boolean('disputed_acknowledged')->default(false);

            $table->timestamp('created_at')->useCurrent();

            $table->unique(['batch_id', 'collection_event_id']);
            $table->index('collection_event_id', 'idx_bc_collection');
            $table->index('vendor_id', 'idx_bc_vendor');
        });

        Schema::create('batch_vendor_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('vendor_code_snapshot', 40);
            $table->string('vendor_name_snapshot', 150);
            $table->string('vendor_tier_snapshot', 20);
            $table->boolean('has_animal_origin_snapshot')->default(false);
            $table->decimal('liters', 12, 4);
            $table->decimal('kg', 12, 4);
            $table->decimal('share_pct', 7, 4);
            $table->decimal('weighted_ffa', 8, 4)->nullable();
            $table->decimal('weighted_miu', 8, 4)->nullable();
            $table->decimal('readings_missing_pct', 6, 2)->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['batch_id', 'vendor_id']);
            $table->index('vendor_id', 'idx_bvs_vendor');
        });

        Schema::create('batch_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->string('status', 30)->index(); // in_storage | lab_tested | depleted
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['batch_id', 'id'], 'idx_bsh_batch_seq');
        });

        Schema::create('batch_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->string('type', 30)->index(); // remove_collection | change_liters | change_storage_location | source_reviewed | other
            $table->foreignId('new_storage_location_id')->nullable()->constrained('storage_locations')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['batch_id', 'id'], 'idx_bcorr_batch_seq');
        });

        Schema::create('batch_correction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_correction_id')->constrained('batch_corrections')->restrictOnDelete();
            $table->foreignId('collection_event_id')->constrained('collection_events')->restrictOnDelete();
            $table->decimal('liters_delta', 12, 4);
            $table->decimal('kg_delta', 12, 4);
            $table->timestamp('created_at')->useCurrent();

            $table->index('collection_event_id', 'idx_bcl_collection');
        });

        Schema::create('batch_effective_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('batch_correction_id')->nullable()->constrained('batch_corrections')->restrictOnDelete();
            $table->foreignId('storage_location_id')->constrained('storage_locations')->restrictOnDelete();
            $table->decimal('total_liters', 12, 4);
            $table->decimal('total_kg', 12, 4);
            $table->unsignedInteger('collection_count');
            $table->unsignedInteger('vendor_count');
            $table->boolean('has_animal_origin')->default(false)->index();
            $table->decimal('weighted_ffa', 8, 4)->nullable();
            $table->decimal('weighted_miu', 8, 4)->nullable();
            $table->decimal('readings_missing_pct', 6, 2)->default(0);
            $table->json('effective_vendor_summaries_json');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['batch_id', 'id'], 'idx_ber_batch_seq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_effective_results');
        Schema::dropIfExists('batch_correction_lines');
        Schema::dropIfExists('batch_corrections');
        Schema::dropIfExists('batch_status_histories');
        Schema::dropIfExists('batch_vendor_summaries');
        Schema::dropIfExists('batch_collections');
        Schema::dropIfExists('batches');
    }
};
