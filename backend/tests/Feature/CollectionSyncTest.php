<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CollectionEvent;
use App\Models\CollectionPhoto;
use App\Models\Container;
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
        $container = $this->createContainer($vendor);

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
            ->assertJsonPath('collector_profile.vehicle_details', 'Motor King - GR-8890-24');

        $uuid = (string) Str::uuid();
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => $uuid,
            'vendor_id' => $vendor->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 25.0,
            'field_device_type' => 'colorimetric_kit',
            'payment_amount' => 125.0,
            'payment_method' => 'cash',
            'collector_pay' => 20.0,
            'fuel_trip_cost' => 11.5,
            'trip_distance_km' => 9.8,
            'receipt_channel' => 'whatsapp',
        ])
            ->assertStatus(201)
            ->assertJsonPath('event.volume_above_expected_flag', true);

        $event = CollectionEvent::where('client_event_uuid', $uuid)->firstOrFail();
        $this->assertEquals(23.0, (float) $event->volume_kg);
        $this->assertTrue($event->volume_above_expected_flag);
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
            ->assertJsonPath('events.0.container_overload_flag', true)
            ->assertJsonPath('events.0.receipt_channel', 'whatsapp')
            ->assertJsonPath('events.0.volume_kg', 23);
    }

    public function test_master_data_enforces_collector_area_and_direct_assignments_and_flags_inactive_or_overloaded_containers(): void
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

        $damagedContainer = Container::create([
            'qr_code' => 'QP-20L-DMG',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'assigned_vendor_id' => $areaVendor->id,
            'status' => 'damaged',
        ]);

        $uuid = (string) Str::uuid();
        $this->actingAs($collector, 'sanctum')->postJson('/api/v1/collections/sync', [
            'client_event_uuid' => $uuid,
            'vendor_id' => $areaVendor->id,
            'container_id' => $damagedContainer->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now()->toIso8601String(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 45.0,
            'field_device_type' => 'testo',
        ])
            ->assertStatus(201)
            ->assertJsonPath('event.container_overload_flag', true)
            ->assertJsonPath('event.inactive_container_flag', true);
    }
}
