<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_events', function (Blueprint $table) {
            $table->decimal('volume_kg', 10, 2)->nullable()->after('volume_liters');
            $table->boolean('volume_above_expected_flag')->default(false)->after('container_mismatch_flag')->index();
            $table->decimal('collector_pay', 10, 2)->nullable()->after('payment_reference');
            $table->decimal('fuel_trip_cost', 10, 2)->nullable()->after('collector_pay');
            $table->decimal('trip_distance_km', 8, 2)->nullable()->after('fuel_trip_cost');
            $table->string('receipt_channel', 20)->nullable()->after('trip_distance_km');
        });
    }

    public function down(): void
    {
        Schema::table('collection_events', function (Blueprint $table) {
            $table->dropIndex(['volume_above_expected_flag']);
            $table->dropColumn([
                'volume_kg',
                'volume_above_expected_flag',
                'collector_pay',
                'fuel_trip_cost',
                'trip_distance_km',
                'receipt_channel',
            ]);
        });
    }
};
