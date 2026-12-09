<?php

namespace Tests\Feature;

use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\LabResult;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class LabResultTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_and_collection_lab_results_status_transition_and_supersede(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'TNK-L1', 'name' => 'Lab Tank', 'type' => 'tank', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-L1',
            'name' => 'Lab Vendor',
            'tier' => 'hotel',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'is_active' => true,
        ]);
        $container = Container::create([
            'qr_code' => 'QR-LAB-1',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 100,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);
        $event = CollectionEvent::create([
            'client_event_uuid' => '33333333-3333-4333-8333-333333333333',
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'volume_liters' => 100.0,
            'volume_kg' => 92.0,
            'density_used' => 0.92,
            'field_ffa_percent' => 3.00,
            'field_miu_percent' => 1.50,
            'field_device_type' => 'colorimetric',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'collected_at' => now(),
            'synced_at' => now(),
        ]);

        $batch = app(BatchService::class)->createBatch([$event->id => ['liters' => 100.0]], $tank->id, 'segregated', $admin->id);
        $this->assertSame('in_storage', $batch->fresh()->latestStatusHistory->status);

        // GSA without certificate is rejected.
        $this->actingAs($admin)->post(route('admin.lab-results.store'), [
            'batch_id' => $batch->id,
            'ffa_percent' => 3.40,
            'test_source' => 'gsa',
            'test_date' => now()->toDateString(),
        ])->assertSessionHasErrors('certificate');

        // GSA with certificate succeeds & transitions batch to lab_tested.
        $pdf = UploadedFile::fake()->create('gsa-report.pdf', 100, 'application/pdf');
        $this->actingAs($admin)->post(route('admin.lab-results.store'), [
            'batch_id' => $batch->id,
            'ffa_percent' => 3.40,
            'miu_percent' => 1.20,
            'test_source' => 'gsa',
            'test_date' => now()->toDateString(),
            'certificate' => $pdf,
            'lab_fee_ghs' => 250.00,
        ])->assertRedirect(route('admin.batches.show', $batch));

        $this->assertSame('lab_tested', $batch->fresh()->latestStatusHistory->status);
        $lab1 = LabResult::firstOrFail();
        Storage::disk('local')->assertExists($lab1->certificate_path);

        // Field vs Lab diff visible (+0.40% vs field).
        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('+0.40% vs field');

        // Collection-level In-house Karl Fischer without certificate succeeds.
        $this->actingAs($admin)->post(route('admin.lab-results.store'), [
            'collection_event_id' => $event->id,
            'karl_fischer_percent' => 0.85,
            'test_source' => 'in_house',
            'test_date' => now()->toDateString(),
        ])->assertRedirect(route('admin.events.show', $event));

        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('From Collection #' . $event->id);

        // Supersede batch lab result.
        $this->actingAs($admin)->post(route('admin.lab-results.store'), [
            'batch_id' => $batch->id,
            'supersedes_lab_result_id' => $lab1->id,
            'supersede_reason' => 'Typo in GSA report decimal',
            'ffa_percent' => 3.10,
            'test_source' => 'in_house',
            'test_date' => now()->toDateString(),
        ])->assertRedirect(route('admin.batches.show', $batch));

        $this->assertTrue($lab1->fresh()->isSuperseded());

        // Append-only Eloquent + DB trigger check.
        $this->expectException(LogicException::class);
        $lab1->update(['ffa_percent' => 9.99]);
    }

    public function test_database_triggers_block_raw_updates_on_lab_results(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'TNK-L2', 'name' => 'Lab Tank 2', 'type' => 'tank', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-L2',
            'name' => 'Lab Vendor 2',
            'tier' => 'street',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'is_active' => true,
        ]);
        $container = Container::create([
            'qr_code' => 'QR-LAB-2',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 50,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);
        $event = CollectionEvent::create([
            'client_event_uuid' => '44444444-4444-4444-8444-444444444444',
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'volume_liters' => 50,
            'volume_kg' => 46,
            'density_used' => 0.92,
            'field_device_type' => 'colorimetric',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'collected_at' => now(),
            'synced_at' => now(),
        ]);
        $batch = app(BatchService::class)->createBatch([$event->id => ['liters' => 50]], $tank->id, 'segregated', $admin->id);

        $this->actingAs($admin)->post(route('admin.lab-results.store'), [
            'batch_id' => $batch->id,
            'karl_fischer_percent' => 1.2,
            'test_source' => 'in_house',
            'test_date' => now()->toDateString(),
        ]);

        $lab = LabResult::firstOrFail();
        $this->expectException(\Throwable::class);
        DB::table('lab_results')->where('id', $lab->id)->update(['ffa_percent' => 1.0]);
    }
}
