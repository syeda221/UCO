<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('container_id')
                ->constrained('containers')
                ->cascadeOnDelete();
            $table->foreignId('from_vendor_id')
                ->nullable()
                ->constrained('vendors')
                ->nullOnDelete();
            $table->foreignId('to_vendor_id')
                ->nullable()
                ->constrained('vendors')
                ->nullOnDelete();
            $table->foreignId('assigned_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('action', 30)->index('idx_cnt_assign_action');
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index('idx_cnt_assign_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_assignments');
    }
};
