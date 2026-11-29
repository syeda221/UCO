<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('collector_id_number', 60)->nullable()->after('phone');
            $table->string('assigned_area', 120)->nullable()->after('collector_id_number')->index();
            $table->string('vehicle_details', 140)->nullable()->after('assigned_area');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['assigned_area']);
            $table->dropColumn([
                'collector_id_number',
                'assigned_area',
                'vehicle_details',
            ]);
        });
    }
};
