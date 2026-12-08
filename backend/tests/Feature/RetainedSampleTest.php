<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\RetainedSample;
use App\Models\SampleHistory;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class RetainedSampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_retained_sample_lifecycle_warning_and_append_only_protection(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);

        $tank = StorageLocation::create([
            'code' => 'TNK-01',
            'name' => 'Main Tank',
            'type' => 'tank',
            'is_active' => true,
        ]);
        $smpStore1 = StorageLocation::create([
            'code' => 'SMP-01',
            'name' => 'Sample Rack 1',
            'type' => 'sample_store',
            'is_active' => true,
        ]);
        $smpStore2 = StorageLocation::create([
            'code' => 'SMP-02',
            'name' => 'Sample Rack 2',
            'type' => 'sample_store',
            'is_active' => true,
        ]);

        $vendor = Vendor::create([
            'vendor_code' => 'VND-100',
            'name' => 'Sample Vendor',
            'tier' => 'hotel',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'mou_status' => 'active',
            'is_active' => true,
        ]);

        $container = Container::create([
            'qr_code' => 'QR-SMP-100',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 100,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);

        $event = CollectionEvent::create([
            'client_event_uuid' => '11111111-1111-4111-8111-111111111111',
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'volume_liters' => 100.0,
            'volume_kg' => 92.0,
            'density_used' => 0.92,
            'field_device_type' => 'colorimetric',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'collected_at' => now(),
            'synced_at' => now(),
        ]);

        $batch = app(BatchService::class)->createBatch(
            allocationsMap: [$event->id => ['liters' => 100.0]],
            storageLocationId: $tank->id,
            mode: 'segregated',
            actorUserId: $admin->id
        );

        // Warning visible before sample recorded (FR-C04).
        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('No active retained sample recorded');

        // Tank rejected as sample store.
        $this->actingAs($admin)->post(route('admin.batches.samples.store', $batch), [
            'storage_location_id' => $tank->id,
            'date_taken' => now()->toDateString(),
        ])->assertSessionHasErrors('storage_location_id');

        // Record sample with auto-generated ID.
        $this->actingAs($admin)->post(route('admin.batches.samples.store', $batch), [
            'storage_location_id' => $smpStore1->id,
            'date_taken' => now()->toDateString(),
            'note' => '250ml glass bottle',
        ])->assertRedirect(route('admin.batches.show', $batch));

        $sample = RetainedSample::firstOrFail();
        $expectedPrefix = 'SMP-' . now()->format('Y') . '-0001';
        $this->assertSame($expectedPrefix, $sample->sample_id);

        // Warning disappears once active sample exists.
        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertDontSee('No active retained sample recorded')
            ->assertSee($expectedPrefix);

        // Move sample to second Sample Store.
        $this->actingAs($admin)->post(route('admin.batches.samples.history.store', [$batch, $sample]), [
            'event' => 'moved',
            'storage_location_id' => $smpStore2->id,
            'reason' => 'Moved to climate-controlled rack',
        ])->assertRedirect(route('admin.batches.show', $batch));

        // Correction updates effective sample ID without mutating original row.
        $this->actingAs($admin)->post(route('admin.batches.samples.history.store', [$batch, $sample]), [
            'event' => 'correction',
            'corrected_sample_id' => 'LBL-9988',
            'reason' => 'Matched physical sticker label',
        ])->assertRedirect(route('admin.batches.show', $batch));

        $this->assertSame('LBL-9988', $sample->fresh()->effectiveSampleId());
        $this->assertSame($expectedPrefix, $sample->fresh()->sample_id);

        // Mark used_up -> warning re-appears (FR-C04).
        $this->actingAs($admin)->post(route('admin.batches.samples.history.store', [$batch, $sample]), [
            'event' => 'used_up',
            'reason' => 'Consumed in GSA lab testing',
        ])->assertRedirect(route('admin.batches.show', $batch));

        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('No active retained sample recorded');

        // Append-only Eloquent + DB triggers block updates & deletes.
        $this->expectException(LogicException::class);
        $sample->update(['note' => 'tampered']);
    }

    public function test_database_triggers_block_raw_updates_on_retained_sample_tables(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'T1', 'name' => 'Tank 1', 'type' => 'tank', 'is_active' => true]);
        $smp = StorageLocation::create(['code' => 'S1', 'name' => 'Rack 1', 'type' => 'sample_store', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'V1',
            'name' => 'V1',
            'tier' => 'street',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'is_active' => true,
        ]);
        $container = Container::create([
            'qr_code' => 'QR-SMP-200',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 50,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);
        $event = CollectionEvent::create([
            'client_event_uuid' => '22222222-2222-4222-8222-222222222222',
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
        $this->actingAs($admin)->post(route('admin.batches.samples.store', $batch), [
            'storage_location_id' => $smp->id,
            'date_taken' => now()->toDateString(),
        ]);

        $sample = RetainedSample::firstOrFail();
        $history = SampleHistory::firstOrFail();

        $this->expectException(\Throwable::class);
        DB::table('retained_samples')->where('id', $sample->id)->update(['note' => 'hack']);

        $this->expectException(\Throwable::class);
        DB::table('sample_history')->where('id', $history->id)->delete();
    }
}
