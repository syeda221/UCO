<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_period_closes', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');
            $table->text('notes')->nullable();
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at');
            $table->timestamp('created_at');

            $table->unique(['period_start', 'period_end']);
        });

        Schema::create('stock_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->restrictOnDelete();
            $table->foreignId('storage_location_id')->constrained('storage_locations')->restrictOnDelete();
            $table->string('type', 32); // in, loss, shipped_out, adjustment, reversal
            $table->decimal('liters', 12, 4);
            $table->decimal('kg', 12, 4);
            $table->date('entry_date');
            $table->timestamp('recorded_at');
            $table->string('category', 64)->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('reverses_entry_id')->nullable()->constrained('stock_ledger_entries')->restrictOnDelete();
            $table->foreignId('period_close_id')->nullable()->constrained('stock_period_closes')->restrictOnDelete();
            $table->string('source', 32)->default('manual'); // batch, manual_loss, reversal, period_close, shipment
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['batch_id', 'entry_date']);
            $table->index(['storage_location_id', 'entry_date']);
            $table->index(['type', 'entry_date']);
        });

        Schema::create('stock_period_close_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_close_id')->constrained('stock_period_closes')->restrictOnDelete();
            $table->foreignId('storage_location_id')->constrained('storage_locations')->restrictOnDelete();
            $table->decimal('book_liters', 12, 4);
            $table->decimal('physical_liters', 12, 4);
            $table->decimal('variance_liters', 12, 4);
            $table->foreignId('adjustment_entry_id')->nullable()->constrained('stock_ledger_entries')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        $driver = DB::getDriverName();
        $tables = ['stock_period_closes', 'stock_ledger_entries', 'stock_period_close_lines'];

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
        foreach (['stock_period_close_lines', 'stock_ledger_entries', 'stock_period_closes'] as $tableName) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tableName}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$tableName}_no_delete");
        }

        Schema::dropIfExists('stock_period_close_lines');
        Schema::dropIfExists('stock_ledger_entries');
        Schema::dropIfExists('stock_period_closes');
    }
};
