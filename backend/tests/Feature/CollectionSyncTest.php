<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CollectionConfirmation;
use App\Models\CollectionEvent;
use App\Models\CollectionPhoto;
use App\Models\Container;
use App\Models\DailyTrip;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CollectionSyncTest extends TestCase
{
    use RefreshDatabase;

    private function createCollector(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Field Collector',
            'email' => 'collector@ucotrace.gh',
            'phone' => '+233240000001',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => true,
        ], $overrides));
    }

    private function createVendor(array $overrides = []): Vendor
    {
        return Vendor::create(array_merge([
            'vendor_code' => 'VND-001',
            'name' => 'Accra Test Kitchen',
            'tier' => 'restaurant',
            'gps_lat' => 5.6037000,
            'gps_lng' => -0.1870000,
            'mou_status' => 'mou_active',
            'is_active' => true,
        ], $overrides));
    }

    private function createContainer(Vendor $vendor, array $overrides = []): Container
    {
        return Container::create(array_merge([
            'qr_code' => 'QP-20L-001',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20.0,
            'assigned_vendor_id' => $vendor->id,
            'status' => 'active',
        ], $overrides));
    }

    public function test_seeder_only_creates_admin_with_no_fake_operational_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEquals(1, User::count());
        $this->assertEquals(User::ROLE_ADMIN, User::first()->role);
        $this->assertEquals(0, Vendor::count());
        $this->assertEquals(0, Container::count());
        $this->assertEquals(0, CollectionEvent::count());
    }

    public function test_collector_can_login_with_phone_or_email_and_blocked_when_inactive(): void
    {
        $collector = $this->createCollector();
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@ucotrace.gh',
            'password' => Hash::make('Admin123!'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        // Phone login succeeds for collector
        $res = $this->postJson('/api/v1/auth/login', [
            'identifier' => '+233240000001',
            'password' => 'Secret123!',
        ]);
        $res->assertStatus(200)->assertJsonStructure(['token', 'collector' => ['id', 'name', 'role']]);

        // Admin cannot login to collector mobile API
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin@ucotrace.gh',
            'password' => 'Admin123!',
        ])->assertStatus(403);

        // Deactivated collector rejected
        $collector->update(['is_active' => false]);
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'collector@ucotrace.gh',
            'password' => 'Secret123!',
        ])->assertStatus(403);
    }

    public function test_offline_collection_sync_is_idempotent_and_flags_gps_and_container_mismatches(): void
    {
        $collector = $this->createCollector();
        $vendorA = $this->createVendor();
        $vendorB = $this->createVendor([
            'vendor_code' => 'VND-002',
            'name' => 'Osu Street Stall',
            'tier' => 'street',
            'gps_lat' => 5.5560000,
            'gps_lng' => -0.1820000,
        ]);
        $containerA = $this->createContainer($vendorA);

        $uuid = (string) Str::uuid();
        $payload = [
            'client_event_uuid' => $uuid,
            'vendor_id' => $vendorB->id,
            'collector_id' => 9999, // spoof attempt should be ignored
            'container_qr_code' => $containerA->qr_code, // belongs to vendorA -> mismatch!
            'scan_method' => 'qr_scan',
            'collected_at' => now()->subMinutes(15)->toIso8601String(),
            'gps_lat' => 5.5600000, // ~444m away from vendorB -> >200m flag!
            'gps_lng' => -0.1820000,
            'gps_accuracy_meters' => 8.5,
            'gps_is_mocked' => false,
            'volume_liters' => 18.5,
            'field_ffa_percent' => 2.4,
            'field_miu_percent' => 0.6,
            'field_device_type' => 'testo',
            'payment_amount' => 140.0,
            'payment_method' => 'momo',
            'payment_reference' => 'MM-10023',
        ];

        $first = $this->actingAs($collector, 'sanctum')
            ->postJson('/api/v1/collections/sync', $payload);

        $first->assertStatus(201)
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('event.gps_mismatch_flag', true)
            ->assertJsonPath('event.container_mismatch_flag', true);

        $event = CollectionEvent::where('client_event_uuid', $uuid)->firstOrFail();
        $this->assertEquals($collector->id, $event->collector_id);
        $this->assertGreaterThan(200.0, $event->gps_distance_meters);

        // Retry with same client_event_uuid -> idempotent 200, no duplicate!
        $retry = $this->actingAs($collector, 'sanctum')
            ->postJson('/api/v1/collections/sync', $payload);

        $retry->assertStatus(200)->assertJsonPath('status', 'already_synced');
        $this->assertEquals(1, CollectionEvent::where('client_event_uuid', $uuid)->count());
    }

    public function test_manual_qr_fallback_requires_reason(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $container = $this->createContainer($vendor);

        $basePayload = [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $container->id,
            'scan_method' => 'manual_fallback',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037000,
            'gps_lng' => -0.1870000,
            'volume_liters' => 20.0,
            'field_device_type' => 'colorimetric_kit',
            'payment_amount' => 100.0,
            'payment_method' => 'cash',
        ];

        // Missing reason -> 422
        $this->actingAs($collector, 'sanctum')
            ->postJson('/api/v1/collections/sync', $basePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fallback_reason']);

        // With reason -> 201
        $basePayload['fallback_reason'] = 'QR sticker covered in oil and scratched';
        $this->actingAs($collector, 'sanctum')
            ->postJson('/api/v1/collections/sync', $basePayload)
            ->assertStatus(201);
    }

    public function test_photo_upload_verifies_sha256_is_idempotent_and_isolates_collectors(): void
    {
        Storage::fake('local');

        $collector1 = $this->createCollector();
        $collector2 = $this->createCollector([
            'email' => 'collector2@ucotrace.gh',
            'phone' => '+233240000002',
        ]);
        $vendor = $this->createVendor();
        $container = $this->createContainer($vendor);
        $uuid = (string) Str::uuid();

        $this->actingAs($collector1, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => $uuid,
            'vendor_id' => $vendor->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 15.0,
            'field_device_type' => 'ebro',
        ])->assertStatus(201);

        $file = UploadedFile::fake()->image('pickup.jpg', 800, 600);
        $realHash = hash_file('sha256', $file->getRealPath());

        // Collector 2 cannot upload to collector 1's event
        $this->actingAs($collector2, 'sanctum')
            ->post("/api/v1/collections/{$uuid}/photos", [
                'photo' => $file,
                'photo_type' => 'pickup_evidence',
                'sha256_hash' => $realHash,
            ])->assertStatus(403);

        // Bad SHA-256 rejected
        $this->actingAs($collector1, 'sanctum')
            ->postJson("/api/v1/collections/{$uuid}/photos", [
                'photo' => $file,
                'photo_type' => 'pickup_evidence',
                'sha256_hash' => str_repeat('a', 64),
            ])->assertStatus(422);

        // Valid upload succeeds
        $this->actingAs($collector1, 'sanctum')
            ->postJson("/api/v1/collections/{$uuid}/photos", [
                'photo' => $file,
                'photo_type' => 'pickup_evidence',
                'sha256_hash' => $realHash,
            ])->assertStatus(201)->assertJsonPath('status', 'uploaded');

        // Retry same photo -> idempotent 200
        $this->actingAs($collector1, 'sanctum')
            ->postJson("/api/v1/collections/{$uuid}/photos", [
                'photo' => $file,
                'photo_type' => 'pickup_evidence',
                'sha256_hash' => $realHash,
            ])->assertStatus(200)->assertJsonPath('status', 'already_uploaded');

        $this->assertEquals(1, CollectionPhoto::count());
    }

    public function test_custody_records_are_strictly_append_only(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $container = $this->createContainer($vendor);

        $event = CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now(),
            'synced_at' => now(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 20.0,
            'field_device_type' => 'colorimetric_kit',
            'created_at' => now(),
        ]);

        // Eloquent update blocked
        $this->expectException(LogicException::class);
        $event->update(['volume_liters' => 999.0]);
    }

    public function test_database_triggers_block_raw_updates_and_deletes_on_custody_tables(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $container = $this->createContainer($vendor);

        $event = CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now(),
            'synced_at' => now(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 20.0,
            'field_device_type' => 'colorimetric_kit',
            'created_at' => now(),
        ]);

        $audit = AuditLog::create([
            'actor_user_id' => $collector->id,
            'action' => 'test_action',
            'entity_type' => 'collection_event',
            'entity_id' => $event->id,
            'created_at' => now(),
        ]);

        $updateBlocked = false;
        try {
            DB::table('collection_events')->where('id', $event->id)->update(['volume_liters' => 500]);
        } catch (\Throwable) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            DB::table('audit_logs')->where('id', $audit->id)->delete();
        } catch (\Throwable) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);
    }

    public function test_phase1_scope_fields_collector_profile_weighbridge_photo_and_above_expected_flag(): void
    {
        Storage::fake('local');

        $collector = $this->createCollector([
            'collector_id_number' => 'COL-777',
            'assigned_area' => 'Airport Residential',
            'vehicle_details' => 'Motor King - GR-8890-24',
        ]);

        // Vendor expects 20 kg/mo (~21.74 L at 0.92 kg/L density)
        $vendor = $this->createVendor([
            'area_zone' => 'Airport Residential',
            'expected_monthly_volume' => 20.0,
            'expected_volume_unit' => 'kg',
        ]);
        $container = $this->createContainer($vendor, [
            'qualiplast_tier' => '25L Jerrycan',
            'capacity_liters' => 25.0,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $collector->email,
            'password' => 'Secret123!',
            'device_name' => 'Redmi-Note',
        ])
            ->assertStatus(200)
            ->assertJsonPath('collector.collector_id_number', 'COL-777')
            ->assertJsonPath('collector.assigned_area', 'Airport Residential')
            ->assertJsonPath('collector.vehicle_details', 'Motor King - GR-8890-24');

        $this->actingAs($collector, 'sanctum')
            ->getJson('/api/v1/master-data')
            ->assertStatus(200)
            ->assertJsonPath('collector_profile.collector_id_number', 'COL-777')
            ->assertJsonPath('collector_profile.assigned_area', 'Airport Residential')
            ->assertJsonPath('collector_profile.vehicle_details', 'Motor King - GR-8890-24')
            ->assertJsonPath('settings.density_kg_per_liter', 0.92)
            ->assertJsonPath('settings.gps_mismatch_threshold_meters', 200);

        $uuid = (string) Str::uuid();
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => $uuid,
            'vendor_id' => $vendor->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => '25,0',
            'weighbridge_kg' => '26,5',
            'field_device_type' => 'colorimetric_kit',
            'payment_amount' => 125.0,
            'payment_method' => 'cash',
            'collector_pay' => 20.0,
            'fuel_trip_cost' => 11.5,
            'trip_distance_km' => 9.8,
            'receipt_channel' => 'whatsapp',
        ])
            ->assertStatus(201)
            ->assertJsonPath('event.volume_above_expected_flag', true)
            ->assertJsonPath('event.weighbridge_mismatch_flag', true)
            ->assertJsonPath('event.confirmation_status', 'pending');

        $event = CollectionEvent::where('client_event_uuid', $uuid)->firstOrFail();
        $this->assertEquals(23.0, (float) $event->volume_kg);
        $this->assertEquals(0.92, (float) $event->density_used);
        $this->assertEquals(26.5, (float) $event->weighbridge_kg);
        $this->assertTrue((bool) $event->weighbridge_mismatch_flag);
        $this->assertTrue($event->volume_above_expected_flag);
        $this->assertNotNull($event->daily_trip_id);
        $this->assertEquals('collected', $container->fresh()->custody_state);
        $this->assertEquals(20.0, (float) $event->collector_pay);
        $this->assertEquals(11.5, (float) $event->fuel_trip_cost);
        $this->assertEquals(9.8, (float) $event->trip_distance_km);
        $this->assertEquals('whatsapp', $event->receipt_channel);

        $ticket = UploadedFile::fake()->image('weighbridge.jpg');
        $hash = hash_file('sha256', $ticket->getRealPath());
        $this->actingAs($collector, 'sanctum')
            ->postJson("/api/v1/collections/{$uuid}/photos", [
                'photo' => $ticket,
                'photo_type' => 'weighbridge_ticket',
                'sha256_hash' => $hash,
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', 'uploaded');

        $this->actingAs($collector, 'sanctum')
            ->getJson('/api/v1/collections/my-history')
            ->assertStatus(200)
            ->assertJsonPath('events.0.volume_above_expected_flag', true)
            ->assertJsonPath('events.0.weighbridge_mismatch_flag', true)
            ->assertJsonPath('events.0.receipt_channel', 'whatsapp')
            ->assertJsonPath('events.0.volume_kg', 23);
    }

    public function test_master_data_enforces_collector_area_and_direct_assignments_and_flags_inactive_entities_and_blocks_overload(): void
    {
        $collector = $this->createCollector([
            'assigned_area' => 'Osu Corridor',
        ]);
        $otherCollector = $this->createCollector([
            'email' => 'other@ucotrace.gh',
            'phone' => '+233240000099',
            'assigned_area' => 'Tema Zone',
        ]);

        $areaVendor = $this->createVendor([
            'vendor_code' => 'VND-OSU',
            'name' => 'Osu Diner',
            'area_zone' => 'Osu Corridor',
        ]);
        $directVendor = $this->createVendor([
            'vendor_code' => 'VND-DIR',
            'name' => 'Tema Assigned Hotel',
            'area_zone' => 'Tema Zone',
            'assigned_collector_id' => $collector->id,
        ]);
        $excludedVendor = $this->createVendor([
            'vendor_code' => 'VND-EXC',
            'name' => 'Kumasi Outside Cafe',
            'area_zone' => 'Kumasi Central',
            'assigned_collector_id' => $otherCollector->id,
        ]);

        $this->actingAs($collector, 'sanctum')
            ->getJson('/api/v1/master-data')
            ->assertStatus(200)
            ->assertJsonCount(2, 'vendors')
            ->assertJsonFragment(['vendor_code' => $areaVendor->vendor_code])
            ->assertJsonFragment(['vendor_code' => $directVendor->vendor_code])
            ->assertJsonMissing(['vendor_code' => $excludedVendor->vendor_code]);

        // COL-006: Collector with no assigned area and no assigned vendors sees 0 vendors
        $unassignedCollector = $this->createCollector([
            'email' => 'unassigned@ucotrace.gh',
            'phone' => '+233240000199',
            'assigned_area' => null,
        ]);

        $this->actingAs($unassignedCollector, 'sanctum')
            ->getJson('/api/v1/master-data')
            ->assertStatus(200)
            ->assertJsonCount(0, 'vendors');

        $damagedContainer = Container::create([
            'qr_code' => 'QP-20L-DMG',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'assigned_vendor_id' => $areaVendor->id,
            'status' => 'damaged',
            'custody_state' => 'damaged',
        ]);

        // CON-021: Reject volume > container capacity
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $areaVendor->id,
            'container_id' => $damagedContainer->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 25.0,
            'field_device_type' => 'testo',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['volume_liters']);

        // SYN-013: Deactivated vendor & damaged container offline sync still upload and get flagged
        $areaVendor->update(['is_active' => false]);
        $uuid = (string) Str::uuid();
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => $uuid,
            'vendor_id' => $areaVendor->id,
            'container_id' => $damagedContainer->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 18.0,
            'field_device_type' => 'testo',
        ])
            ->assertStatus(201)
            ->assertJsonPath('event.inactive_container_flag', true)
            ->assertJsonPath('event.inactive_vendor_flag', true);
    }

    public function test_container_swap_vs_pour_lifecycle_blocks_second_swap_until_depot_return(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $swapCan = $this->createContainer($vendor, ['qr_code' => 'QP-20L-SWP']);
        $pourDrum = $this->createContainer($vendor, [
            'qr_code' => 'DRM-50L-POUR',
            'qualiplast_tier' => '50L Drum',
            'capacity_liters' => 50,
        ]);

        // Pour stays at_vendor and allows consecutive pickups
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $pourDrum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->subHour()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 30,
            'field_device_type' => 'testo',
        ])->assertStatus(201);
        $this->assertEquals('at_vendor', $pourDrum->fresh()->custody_state);

        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $pourDrum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 25,
            'field_device_type' => 'testo',
        ])->assertStatus(201);

        // Swap moves container to collected and blocks second swap until returned via depot
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $swapCan->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 18,
            'field_device_type' => 'testo',
        ])->assertStatus(201);
        $this->assertEquals('collected', $swapCan->fresh()->custody_state);

        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $swapCan->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => now()->addMinute()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 15,
            'field_device_type' => 'testo',
        ])->assertStatus(422)->assertJsonValidationErrors(['container_id']);
    }

    public function test_daily_trip_sync_and_proportional_cost_allocation_across_pickups(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $drum = $this->createContainer($vendor, ['qualiplast_tier' => '50L Drum', 'capacity_liters' => 50]);
        $today = now('UTC')->toDateString();

        $e1Res = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => $today . 'T09:00:00Z',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 20,
            'field_device_type' => 'testo',
        ])->assertStatus(201);

        $e2Res = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => $today . 'T14:00:00Z',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 30,
            'field_device_type' => 'testo',
        ])->assertStatus(201);

        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/trips/sync', [
            'trip_date' => $today,
            'total_distance_km' => '40,5',
            'fuel_trip_cost' => '100',
            'collector_pay' => '50',
        ])->assertStatus(200)->assertJsonPath('status', 'synced');

        $this->actingAs($collector, 'sanctum')
            ->getJson('/api/v1/trips/today?date=' . $today)
            ->assertStatus(200)
            ->assertJsonPath('trip.fuel_trip_cost', 100)
            ->assertJsonPath('trip.total_liters', 50);

        $trip = DailyTrip::where('collector_id', $collector->id)->firstOrFail();
        $e1 = CollectionEvent::findOrFail($e1Res->json('event.id'));
        $e2 = CollectionEvent::findOrFail($e2Res->json('event.id'));

        $alloc1 = $trip->allocateForEvent($e1);
        $alloc2 = $trip->allocateForEvent($e2);
        $this->assertEquals(40.0, $alloc1['allocated_fuel']);
        $this->assertEquals(20.0, $alloc1['allocated_pay']);
        $this->assertEquals(60.0, $alloc2['allocated_fuel']);
        $this->assertEquals(30.0, $alloc2['allocated_pay']);
    }

    public function test_public_vendor_confirmation_link_supports_confirm_dispute_single_use_and_expiry(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $drum = $this->createContainer($vendor, ['qualiplast_tier' => '50L Drum', 'capacity_liters' => 50]);

        $res1 = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 25,
            'field_device_type' => 'testo',
        ])->assertStatus(201);

        $cnf1 = CollectionConfirmation::where('collection_event_id', $res1->json('event.id'))->firstOrFail();
        $this->get(route('confirm.show', $cnf1->token))->assertStatus(200)->assertSee('Confirm Delivery');

        $this->post(route('confirm.respond', $cnf1->token), ['decision' => 'confirm'])->assertRedirect();
        $this->assertEquals('confirmed', $cnf1->fresh()->status);

        // Single-use lock blocks flipping to disputed afterward
        $this->post(route('confirm.respond', $cnf1->token), [
            'decision' => 'dispute',
            'dispute_reason' => 'Too late change',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('confirmed', $cnf1->fresh()->status);

        // Second confirmation disputed + expired link check
        $res2 = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 20,
            'field_device_type' => 'testo',
        ])->assertStatus(201);

        $cnf2 = CollectionConfirmation::where('collection_event_id', $res2->json('event.id'))->firstOrFail();
        $this->post(route('confirm.respond', $cnf2->token), [
            'decision' => 'dispute',
            'dispute_reason' => 'Delivered only 15L',
        ])->assertRedirect();
        $this->assertEquals('disputed', $cnf2->fresh()->status);
        $this->assertEquals('Delivered only 15L', $cnf2->fresh()->dispute_reason);

        // Expired token blocks response
        $cnf2->update(['status' => 'pending', 'expires_at' => now()->subDay()]);
        $this->post(route('confirm.respond', $cnf2->token), ['decision' => 'confirm'])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_collector_api_rate_limit_gps_low_accuracy_and_dynamic_density_snapshot(): void
    {
        $collector = $this->createCollector();
        $vendor = $this->createVendor();
        $drum = $this->createContainer($vendor, ['qualiplast_tier' => '50L Drum', 'capacity_liters' => 50]);

        // Historical event uses default 0.92 density and triggers low GPS accuracy flag (>100m)
        $resOld = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->subMinute()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'gps_accuracy_meters' => 145.0,
            'volume_liters' => 10.0,
            'field_device_type' => 'testo',
        ])->assertStatus(201)
            ->assertJsonPath('event.gps_low_accuracy_flag', true)
            ->assertJsonPath('event.density_used', 0.92);

        // Change global setting to 0.95 kg/L & 500m GPS threshold
        AppSetting::setValue('uco_density_kg_per_liter', '0.95');
        AppSetting::setValue('gps_mismatch_threshold_meters', '500');

        $resNew = $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'container_id' => $drum->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'pour',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6068, // ~350m away -> accepted under 500m threshold!
            'gps_lng' => -0.1870,
            'volume_liters' => 10.0,
            'field_device_type' => 'testo',
        ])->assertStatus(201)
            ->assertJsonPath('event.gps_mismatch_flag', false);

        $oldEvt = CollectionEvent::findOrFail($resOld->json('event.id'));
        $newEvt = CollectionEvent::findOrFail($resNew->json('event.id'));
        $this->assertEquals(9.2, $oldEvt->computedKg());
        $this->assertEquals(9.5, $newEvt->computedKg());

        // COL-008: Rate limit after 5 failed collector login attempts
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'identifier' => 'collector@ucotrace.gh',
                'password' => 'WrongPassword!',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'collector@ucotrace.gh',
            'password' => 'WrongPassword!',
        ])->assertStatus(429);
    }
}
