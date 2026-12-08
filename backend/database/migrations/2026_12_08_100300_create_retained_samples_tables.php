<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retained_samples', function (Blueprint $table) {
            $table->id();
            $table->string('sample_id', 60)->unique();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();
            $table->foreignId('storage_location_id')->constrained('storage_locations')->restrictOnDelete();
            $table->date('date_taken');
            $table->foreignId('taken_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at');

            $table->index(['batch_id', 'created_at']);
        });

        Schema::create('sample_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retained_sample_id')->constrained('retained_samples')->restrictOnDelete();
            $table->string('event', 32); // created, moved, used_up, correction
            $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->restrictOnDelete();
            $table->string('corrected_sample_id', 60)->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['retained_sample_id', 'id']);
        });

        $driver = DB::getDriverName();
        $tables = ['retained_samples', 'sample_history'];

        foreach ($tables as $tableName) {
            if ($driver === 'sqlite') {
                DB::unprepared("
                    CREATE TRIGGER {$tableName}_no_update
                    BEFORE UPDATE ON {$tableName}
                    BEGIN
                        SELECT RAISE(ABORT, '{$tableName} is append-only; updates are forbidden.');
                    END;
                ");
                DB::unprepared("
                    CREATE TRIGGER {$tableName}_no_delete
                    BEFORE DELETE ON {$tableName}
                    BEGIN
                        SELECT RAISE(ABORT, '{$tableName} is append-only; deletes are forbidden.');
                    END;
                ");
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::unprepared("
                    CREATE TRIGGER {$tableName}_no_update
                    BEFORE UPDATE ON {$tableName}
                    FOR EACH ROW
                    BEGIN
                        SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = '{$tableName} is append-only; updates are forbidden.';
                    END;
                ");
                DB::unprepared("
                    CREATE TRIGGER {$tableName}_no_delete
                    BEFORE DELETE ON {$tableName}
                    FOR EACH ROW
                    BEGIN
                        SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = '{$tableName} is append-only; deletes are forbidden.';
                    END;
                ");
            }
        }
    }

    public function down(): void
    {
        foreach (['retained_samples', 'sample_history'] as $tableName) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tableName}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$tableName}_no_delete");
        }

        Schema::dropIfExists('sample_history');
        Schema::dropIfExists('retained_samples');
    }
};
