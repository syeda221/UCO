<?php

namespace Tests\Feature;

use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_history_shows_trends_expected_conversion_inactive_and_empty_state(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'TNK-H1', 'name' => 'Hist Tank', 'type' => 'tank', 'is_active' => true]);

        // Inactive vendor with expected_monthly_volume in kg (92 kg = 100 L at 0.92 density).
        $vendor = Vendor::create([
            'vendor_code' => 'VND-H1',
            'name' => 'Inactive History Vendor',
            'tier' => 'restaurant',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'expected_monthly_volume' => 92,
            'expected_volume_unit' => 'kg',
            'is_active' => false,
        ]);

        $container = Container::create([
            'qr_code' => 'QR-HIST-1',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 150,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);

        $ev1 = CollectionEvent::create([
            'client_event_uuid' => '55555555-5555-4555-8555-555555555555',
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'volume_liters' => 120.0,
            'volume_kg' => 110.4,
            'density_used' => 0.92,
            'field_ffa_percent' => 2.50,
            'field_miu_percent' => 1.00,
            'field_device_type' => 'colorimetric',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'collected_at' => now(),
            'synced_at' => now(),
        ]);

        $batch = app(BatchService::class)->createBatch([$ev1->id => ['liters' => 120.0]], $tank->id, 'segregated', $admin->id);

        $this->actingAs($admin)
            ->get(route('admin.vendors.history', $vendor))
            ->assertStatus(200)
            ->assertSee('120.00 L')
            ->assertSee('100.00 L/mo')
            ->assertSee('Above Expected')
            ->assertSee($batch->batch_code);

        // Weekly grouping works too.
        $this->actingAs($admin)
            ->get(route('admin.vendors.history', ['vendor' => $vendor, 'grouping' => 'week']))
            ->assertStatus(200)
            ->assertSee('120.00 L');

        // Empty-state vendor (FR-E10).
        $emptyVendor = Vendor::create([
            'vendor_code' => 'VND-EMPTY',
            'name' => 'Empty Vendor',
            'tier' => 'street',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'none',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.vendors.history', $emptyVendor))
            ->assertStatus(200)
            ->assertSee('No Collections Found in This Range');
    }
}
