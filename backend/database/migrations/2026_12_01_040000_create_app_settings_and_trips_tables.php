<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('value', 255);
            $table->string('label', 120)->nullable();
            $table->timestamp('updated_at')->useCurrent();
        });

        DB::table('app_settings')->insert([
            [
                'key' => 'uco_density_kg_per_liter',
                'value' => '0.92',
                'label' => 'UCO Density Conversion (kg per Liter)',
                'updated_at' => now(),
            ],
            [
                'key' => 'gps_mismatch_threshold_meters',
                'value' => '200',
                'label' => 'GPS Verification Threshold (meters)',
                'updated_at' => now(),
            ],
        ]);

        Schema::create('daily_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collector_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->date('trip_date')->index('idx_trips_date');
            $table->decimal('total_distance_km', 8, 2)->default(0);
            $table->decimal('fuel_trip_cost', 10, 2)->default(0);
            $table->decimal('collector_pay', 10, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['collector_id', 'trip_date'], 'uniq_collector_trip_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_trips');
        Schema::dropIfExists('app_settings');
    }
};
