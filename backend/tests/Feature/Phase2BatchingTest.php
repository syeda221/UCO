<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchCollection;
use App\Models\CollectionConfirmation;
use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class Phase2BatchingTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Phase2 Admin',
            'email' => 'admin@ucotrace.gh',
            'password' => Hash::make('Admin123!'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createCollector(): User
    {
        return User::create([
            'name' => 'Field Collector',
            'email' => 'col@ucotrace.gh',
            'phone' => '+233240000111',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => true,
        ]);
    }

    private function makeCollection(
        Vendor $vendor,
        User $collector,
        Container $container,
        float $liters,
        ?float $ffa,
        ?float $miu,
        array $overrides = []
    ): CollectionEvent {
        $density = $overrides['density_used'] ?? 0.92;

        return CollectionEvent::create(array_merge([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => now()->subHours(2),
            'synced_at' => now()->subHour(),
            'gps_lat' => $vendor->gps_lat,
            'gps_lng' => $vendor->gps_lng,
            'volume_liters' => $liters,
            'volume_kg' => round($liters * $density, 2),
            'density_used' => $density,
            'field_ffa_percent' => $ffa,
            'field_miu_percent' => $miu,
            'field_device_type' => 'testo',
            'payment_amount' => 100,
            'payment_method' => 'cash',
            'created_at' => now(),
        ], $overrides));
    }

    public function test_storage_location_lifecycle_and_delete_protection(): void
    {
        $admin = $this->createAdmin();
        $collector = $this->createCollector();

        $this->actingAs($collector)
            ->get(route('admin.storage-locations.index'))
            ->assertStatus(403);

        $this->actingAs($admin)->post(route('admin.storage-locations.store'), [
            'code' => 'tank-a1',
            'name' => 'Tema Main Tank A1',
            'type' => 'tank',
            'capacity_liters' => 5000,
            'notes' => 'Primary bulk tank',
        ])->assertRedirect(route('admin.storage-locations.index'));

        $loc = StorageLocation::where('code', 'TANK-A1')->firstOrFail();
        $this->assertTrue($loc->is_active);

        $this->actingAs($admin)->put(route('admin.storage-locations.update', $loc), [
            'name' => 'Tema Main Tank A1 (North)',
            'capacity_liters' => 6000,
            'notes' => 'Updated capacity',
        ])->assertRedirect(route('admin.storage-locations.index'));

        $this->assertSame('Tema Main Tank A1 (North)', $loc->fresh()->name);

        $this->actingAs($admin)->post(route('admin.storage-locations.toggle-active', $loc))
            ->assertRedirect(route('admin.storage-locations.index'));
        $this->assertFalse($loc->fresh()->is_active);

        $this->expectException(LogicException::class);
        $loc->delete();
    }

    public function test_frd_worked_example_weighted_quality_animal_origin_and_lineage(): void
    {
        $admin = $this->createAdmin();
        $collector = $this->createCollector();

        $loc = StorageLocation::create([
            'code' => 'TANK-01',
            'name' => 'Main Tank 01',
            'type' => 'tank',
            'capacity_liters' => 1000,
            'is_active' => true,
        ]);

        $vendorA = Vendor::create([
            'vendor_code' => 'VND-A',
            'name' => 'Vendor A Kitchen',
            'tier' => 'restaurant',
            'gps_lat' => 5.55,
            'gps_lng' => -0.18,
            'has_animal_origin' => false,
            'iscc_declaration_status' => 'active',
            'is_active' => true,
        ]);

        $vendorB = Vendor::create([
            'vendor_code' => 'VND-B',
            'name' => 'Vendor B Grill',
            'tier' => 'hotel',
            'gps_lat' => 5.56,
            'gps_lng' => -0.19,
            'has_animal_origin' => true,
            'iscc_declaration_status' => 'active',
            'is_active' => true,
        ]);

        $c1 = Container::create(['qr_code' => 'QR-A1', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);
        $c2 = Container::create(['qr_code' => 'QR-A2', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);
        $c3 = Container::create(['qr_code' => 'QR-B1', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);

        // Exact worked example from FRD section 5: A(100L @ 2.0%), A(50L @ 3.0%), B(150L @ 4.0%)
        $e1 = $this->makeCollection($vendorA, $collector, $c1, 100, 2.0, 0.5);
        $e2 = $this->makeCollection($vendorA, $collector, $c2, 50, 3.0, 1.1);
        $e3 = $this->makeCollection($vendorB, $collector, $c3, 150, 4.0, 1.5);

        $this->actingAs($admin)->post(route('admin.batches.review'), [
            'mode' => 'segregated',
            'storage_location_id' => $loc->id,
            'selected' => [$e1->id, $e2->id, $e3->id],
            'allocations' => [
                $e1->id => ['liters' => '100'],
                $e2->id => ['liters' => '50'],
                $e3->id => ['liters' => '150'],
            ],
        ])
            ->assertStatus(200)
            ->assertSee('2.33%')
            ->assertSee('4.00%')
            ->assertSee('3.17%')
            ->assertSee('Animal Origin Flag Active');

        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'mode' => 'segregated',
            'storage_location_id' => $loc->id,
            'selected' => [$e1->id, $e2->id, $e3->id],
            'allocations' => [
                $e1->id => ['liters' => '100'],
                $e2->id => ['liters' => '50'],
                $e3->id => ['liters' => '150'],
            ],
            'confirm_append_only' => '1',
        ])->assertRedirect();

        $batch = Batch::firstOrFail();
        $this->assertMatchesRegularExpression('/^BAT-\d{4}-0001$/', $batch->batch_code);
        $this->assertEquals(300.0, $batch->total_liters);
        $this->assertEquals(276.0, $batch->total_kg);
        $this->assertTrue($batch->has_animal_origin);
        $this->assertEquals(3.1667, $batch->weighted_ffa);

        $sumA = $batch->vendorSummaries()->where('vendor_id', $vendorA->id)->firstOrFail();
        $sumB = $batch->vendorSummaries()->where('vendor_id', $vendorB->id)->firstOrFail();
        $this->assertEquals(2.3333, $sumA->weighted_ffa);
        $this->assertEquals(50.0, $sumA->share_pct);
        $this->assertEquals(4.0, $sumB->weighted_ffa);

        // Vendor mutation after batching must not alter past batch lineage snapshot (FR-A15, FR-A16).
        $vendorB->update([
            'name' => 'Renamed Vendor B',
            'has_animal_origin' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('Vendor B Grill')
            ->assertSee('Animal Origin: Vendor B Grill')
            ->assertDontSee('Renamed Vendor B');

        // Cross-links from collection & vendor edit (FR-A14).
        $this->actingAs($admin)
            ->get(route('admin.events.show', $e1))
            ->assertStatus(200)
            ->assertSee($batch->batch_code);

        $this->actingAs($admin)
            ->get(route('admin.vendors.edit', $vendorA))
            ->assertStatus(200)
            ->assertSee($batch->batch_code);
    }

    public function test_append_only_protection_and_over_allocation_guard(): void
    {
        $admin = $this->createAdmin();
        $collector = $this->createCollector();
        $loc = StorageLocation::create(['code' => 'DRUM-1', 'name' => 'Drum Bay 1', 'type' => 'drum', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-10',
            'name' => 'Split Vendor',
            'tier' => 'street',
            'gps_lat' => 5.55,
            'gps_lng' => -0.18,
            'is_active' => true,
        ]);
        $cnt = Container::create(['qr_code' => 'QR-SPL1', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);
        $event = $this->makeCollection($vendor, $collector, $cnt, 100.0, 2.5, 0.8);

        // Allocate 60L first (partial allocation allowed per A4).
        $service = app(BatchService::class);
        $b1 = $service->createBatch([$event->id => ['liters' => '60']], $loc->id, 'segregated', $admin->id);
        $this->assertEquals(40.0, $service->remainingLitersForEvent($event));

        // Attempting to allocate 50L (over 40L remaining) fails cleanly (Scenario #11).
        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'mode' => 'segregated',
            'storage_location_id' => $loc->id,
            'selected' => [$event->id],
            'allocations' => [$event->id => ['liters' => '50']],
            'confirm_append_only' => '1',
        ])->assertRedirect(route('admin.batches.create'))
            ->assertSessionHasErrors("allocations.{$event->id}.liters");

        // No edit/update/delete routes exist on batches.
        $this->actingAs($admin)->delete("/admin/batches/{$b1->id}")->assertStatus(405);
        $this->actingAs($admin)->put("/admin/batches/{$b1->id}", [])->assertStatus(405);

        // Model guard rejects update/delete.
        $threwModelUpdate = false;
        try {
            $b1->update(['notes' => 'tamper']);
        } catch (LogicException) {
            $threwModelUpdate = true;
        }
        $this->assertTrue($threwModelUpdate);

        // Database trigger rejects direct SQL UPDATE & DELETE (Scenario #4).
        $threwSqlUpdate = false;
        try {
            DB::table('batches')->where('id', $b1->id)->update(['notes' => 'raw tamper']);
        } catch (QueryException) {
            $threwSqlUpdate = true;
        }
        $this->assertTrue($threwSqlUpdate);

        $threwSqlDelete = false;
        try {
            DB::table('batch_collections')->where('batch_id', $b1->id)->delete();
        } catch (QueryException) {
            $threwSqlDelete = true;
        }
        $this->assertTrue($threwSqlDelete);
    }

    public function test_batch_corrections_disputed_ack_and_source_correction_warning(): void
    {
        $admin = $this->createAdmin();
        $collector = $this->createCollector();
        $loc1 = StorageLocation::create(['code' => 'TANK-1', 'name' => 'Tank 1', 'type' => 'tank', 'is_active' => true]);
        $loc2 = StorageLocation::create(['code' => 'TANK-2', 'name' => 'Tank 2', 'type' => 'tank', 'is_active' => true]);

        $v1 = Vendor::create(['vendor_code' => 'V1', 'name' => 'V1', 'tier' => 'hotel', 'gps_lat' => 5.55, 'gps_lng' => -0.18, 'is_active' => true]);
        $v2 = Vendor::create(['vendor_code' => 'V2', 'name' => 'V2', 'tier' => 'restaurant', 'gps_lat' => 5.56, 'gps_lng' => -0.18, 'has_animal_origin' => true, 'is_active' => true]);
        $c1 = Container::create(['qr_code' => 'QR-1', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);
        $c2 = Container::create(['qr_code' => 'QR-2', 'qualiplast_tier' => '25L', 'capacity_liters' => 25, 'status' => 'active']);

        $e1 = $this->makeCollection($v1, $collector, $c1, 100, 2.0, null);
        $e2 = $this->makeCollection($v2, $collector, $c2, 100, 4.0, 1.0);

        CollectionConfirmation::create([
            'collection_event_id' => $e2->id,
            'token' => hash('sha256', 'disp-' . $e2->id),
            'status' => 'disputed',
            'dispute_reason' => 'Volume mismatch',
            'expires_at' => now()->addDay(),
        ]);

        // Disputed collection is blocked from batching even if acknowledged.
        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'mode' => 'mass_balance',
            'storage_location_id' => $loc1->id,
            'selected' => [$e1->id, $e2->id],
            'allocations' => [
                $e1->id => ['liters' => '100'],
                $e2->id => ['liters' => '100', 'disputed_acknowledged' => '1'],
            ],
            'confirm_append_only' => '1',
        ])->assertRedirect(route('admin.batches.create'))
            ->assertSessionHasErrors("allocations.{$e2->id}.liters");

        // Once resolved/confirmed, batching succeeds.
        $e2->confirmation->update(['status' => 'confirmed']);

        $this->actingAs($admin)->post(route('admin.batches.store'), [
            'mode' => 'mass_balance',
            'storage_location_id' => $loc1->id,
            'selected' => [$e1->id, $e2->id],
            'allocations' => [
                $e1->id => ['liters' => '100'],
                $e2->id => ['liters' => '100'],
            ],
            'confirm_append_only' => '1',
        ])->assertRedirect();

        $batch = Batch::firstOrFail();
        $this->assertTrue($batch->has_animal_origin);

        // Remove $e2 (animal origin vendor) via batch correction -> recalculates effective values & clears animal origin.
        $this->actingAs($admin)->post(route('admin.batches.corrections.store', $batch), [
            'type' => 'remove_collection',
            'collection_event_id' => $e2->id,
            'reason' => 'Vendor disputed delivery removed after check',
        ])->assertRedirect(route('admin.batches.show', $batch));

        $eff = $batch->fresh()->latestEffectiveResult;
        $this->assertEquals(100.0, $eff->total_liters);
        $this->assertEquals(2.0, $eff->weighted_ffa);
        $this->assertFalse($eff->has_animal_origin);
        // Removed collection returns to available pool.
        $this->assertEquals(100.0, app(BatchService::class)->remainingLitersForEvent($e2));

        // Change storage location via correction.
        $this->actingAs($admin)->post(route('admin.batches.corrections.store', $batch), [
            'type' => 'change_storage_location',
            'new_storage_location_id' => $loc2->id,
            'reason' => 'Transferred tank due to maintenance',
        ])->assertRedirect(route('admin.batches.show', $batch));
        $this->assertSame($loc2->id, $batch->fresh()->latestEffectiveResult->storage_location_id);

        // Phase 1 correction on $e1 triggers FR-A19 warning until source_reviewed is logged.
        CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $v1->id,
            'collector_id' => $collector->id,
            'container_id' => $c1->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => $e1->collected_at,
            'synced_at' => now(),
            'gps_lat' => $v1->gps_lat,
            'gps_lng' => $v1->gps_lng,
            'volume_liters' => 95,
            'volume_kg' => 87.4,
            'density_used' => 0.92,
            'field_ffa_percent' => 2.1,
            'field_device_type' => 'testo',
            'payment_amount' => 100,
            'payment_method' => 'cash',
            'supersedes_event_id' => $e1->id,
            'correction_reason' => 'Scale recount adjustment',
            'created_by_admin_id' => $admin->id,
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertSee('Source Collection Corrected in Phase 1');

        $this->travel(2)->seconds();

        $this->actingAs($admin)->post(route('admin.batches.corrections.store', $batch), [
            'type' => 'source_reviewed',
            'reason' => 'Verified physical tank gauge; minor 5L difference noted in next period.',
        ])->assertRedirect(route('admin.batches.show', $batch));

        $this->actingAs($admin)
            ->get(route('admin.batches.show', $batch))
            ->assertStatus(200)
            ->assertDontSee('Warning: Source Collection Corrected in Phase 1');

        $this->assertDatabaseHas('audit_logs', ['action' => 'batch_created', 'entity_type' => 'batch', 'entity_id' => $batch->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'batch_corrected', 'entity_type' => 'batch', 'entity_id' => $batch->id]);
    }
}
