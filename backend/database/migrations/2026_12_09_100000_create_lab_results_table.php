<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_event_id')->nullable()->constrained('collection_events')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->restrictOnDelete();
            $table->decimal('ffa_percent', 6, 2)->nullable();
            $table->decimal('miu_percent', 6, 2)->nullable();
            $table->decimal('karl_fischer_percent', 6, 2)->nullable();
            $table->string('test_source', 32); // gsa, private_lab, in_house
            $table->string('lab_name', 120)->nullable();
            $table->string('report_ref', 120)->nullable();
            $table->date('test_date');
            $table->string('certificate_path', 255)->nullable();
            $table->string('certificate_original_name', 255)->nullable();
            $table->string('certificate_sha256', 64)->nullable();
            $table->timestamp('certificate_uploaded_at')->nullable();
            $table->decimal('lab_fee_ghs', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('supersedes_lab_result_id')->nullable()->constrained('lab_results')->restrictOnDelete();
            $table->text('supersede_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['batch_id', 'test_date']);
            $table->index(['collection_event_id', 'test_date']);
            $table->index('certificate_sha256');
        });

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER lab_results_no_update
                BEFORE UPDATE ON lab_results
                BEGIN
                    SELECT RAISE(ABORT, 'lab_results is append-only; updates are forbidden.');
                END;
            ");
            DB::unprepared("
                CREATE TRIGGER lab_results_no_delete
                BEFORE DELETE ON lab_results
                BEGIN
                    SELECT RAISE(ABORT, 'lab_results is append-only; deletes are forbidden.');
                END;
            ");
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("
                CREATE TRIGGER lab_results_no_update
                BEFORE UPDATE ON lab_results
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'lab_results is append-only; updates are forbidden.';
                END;
            ");
            DB::unprepared("
                CREATE TRIGGER lab_results_no_delete
                BEFORE DELETE ON lab_results
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'lab_results is append-only; deletes are forbidden.';
                END;
            ");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS lab_results_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS lab_results_no_delete');

        Schema::dropIfExists('lab_results');
    }
};
