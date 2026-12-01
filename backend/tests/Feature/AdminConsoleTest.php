<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\ContainerAssignment;
use App\Models\DailyTrip;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin@ucotrace.gh',
            'password' => Hash::make('Admin123!'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_login_and_view_clean_empty_dashboard(): void
    {
        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('Admin Sign In')
            ->assertSee('UCO Traceability Platform');

        $admin = $this->createAdmin();

        $this->post('/login', [
            'email' => 'admin@ucotrace.gh',
            'password' => 'Admin123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertStatus(200)
            ->assertSee('Overview')
            ->assertSee('Daily Collection Volume (Liters)')
            ->assertSee('No collectors created yet.');

        $this->actingAs($admin)
            ->get(route('admin.collectors.index'))
            ->assertStatus(200)
            ->assertSee('Collectors');

        $this->actingAs($admin)
            ->get(route('admin.collectors.create'))
            ->assertStatus(200)
            ->assertSee('autocomplete="new-password"', false);
    }

    public function test_collector_is_forbidden_from_admin_console(): void
    {
        $collector = User::create([
            'name' => 'Collector',
            'email' => 'col@ucotrace.gh',
            'phone' => '+233241111111',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => true,
        ]);

        $this->actingAs($collector)
            ->get(route('admin.dashboard'))
            ->assertStatus(403);
    }

    public function test_admin_can_crud_vendor_generate_qr_batch_and_print_pdf(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'vendor_code' => 'VND-001',
            'name' => 'Osu Demo Kitchen',
            'tier' => 'restaurant',
            'gps_lat' => 5.5560,
            'gps_lng' => -0.1820,
            'mou_status' => 'mou_active',
            'is_active' => '1',
            'contact_names' => ['Ama Mensah'],
            'contact_roles' => ['Manager'],
            'contact_phones' => ['+233244000111'],
        ])->assertRedirect(route('admin.vendors.index'));

        $vendor = Vendor::where('vendor_code', 'VND-001')->firstOrFail();
        $this->assertEquals('Ama Mensah', $vendor->contact_chain_json[0]['name']);

        $this->actingAs($admin)->post(route('admin.containers.batch'), [
            'prefix' => 'QP-20L',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'quantity' => 3,
            'assigned_vendor_id' => $vendor->id,
        ])->assertRedirect(route('admin.containers.index'));

        $this->assertEquals(3, Container::count());

        $this->actingAs($admin)
            ->get(route('admin.containers.print-qr'))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_deactivating_collector_revokes_sanctum_tokens_and_admin_can_log_correction(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.collectors.store'), [
            'name' => 'Kwame',
            'email' => 'kwame@ucotrace.gh',
            'phone' => '+233249999999',
            'password' => 'Password123!',
        ])->assertRedirect(route('admin.collectors.index'));

        $collector = User::where('email', 'kwame@ucotrace.gh')->firstOrFail();
        $collector->createToken('mobile');
        $this->assertEquals(1, $collector->tokens()->count());

        // Deactivate revokes tokens
        $this->actingAs($admin)->put(route('admin.collectors.update', $collector), [
            'name' => 'Kwame',
            'email' => 'kwame@ucotrace.gh',
            'phone' => '+233249999999',
            'is_active' => '0',
        ])->assertRedirect(route('admin.collectors.index'));

        $this->assertEquals(0, $collector->fresh()->tokens()->count());

        // Create event and log append-only correction
        $vendor = Vendor::create([
            'vendor_code' => 'VND-010',
            'name' => 'Labadi Kitchen',
            'tier' => 'hotel',
            'gps_lat' => 5.5600,
            'gps_lng' => -0.1500,
            'mou_status' => 'loi',
        ]);
        $container = Container::create([
            'qr_code' => 'QP-50L-001',
            'qualiplast_tier' => '50L Drum',
            'capacity_liters' => 50,
            'assigned_vendor_id' => $vendor->id,
            'status' => 'active',
        ]);
        $original = CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now(),
            'synced_at' => now(),
            'gps_lat' => 5.5600,
            'gps_lng' => -0.1500,
            'volume_liters' => 450.0,
            'field_device_type' => 'testo',
            'payment_amount' => 300.0,
            'payment_method' => 'cash',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.events.correction', $original), [
                'volume_liters' => 45.0,
                'field_ffa_percent' => 2.5,
                'payment_amount' => 300.0,
                'payment_method' => 'cash',
                'correction_reason' => 'Typo during pickup entry: 450L instead of 45L.',
            ])->assertRedirect();

        $this->assertEquals(2, CollectionEvent::count());
        $correction = CollectionEvent::where('supersedes_event_id', $original->id)->firstOrFail();
        $this->assertEquals(45.0, $correction->volume_liters);
        $this->assertEquals($admin->id, $correction->created_by_admin_id);

        // Admin can also sync vendor GPS from a verified field pickup
        $this->actingAs($admin)
            ->post(route('admin.events.set-vendor-gps', $correction))
            ->assertRedirect();
        $this->assertEquals($correction->gps_lat, $vendor->fresh()->gps_lat);
    }

    public function test_admin_can_manage_extended_vendor_compliance_iscc_docs_and_filters(): void
    {
        Storage::fake('local');
        $admin = $this->createAdmin();

        $isccFile = UploadedFile::fake()->create('iscc-signed.pdf', 80, 'application/pdf');
        $permitFile = UploadedFile::fake()->create('epa-permit.pdf', 120, 'application/pdf');

        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'vendor_code' => 'VND-020',
            'name' => 'Airport Kempinski Kitchen',
            'legal_name' => 'Kempinski Gold Coast Ltd',
            'tier' => 'hotel',
            'address' => 'Gamel Abdul Nasser Ave',
            'area_zone' => 'Airport Residential',
            'gps_lat' => 5.5592,
            'gps_lng' => -0.1973,
            'mou_status' => 'mou_active',
            'mou_expiry_date' => now()->addMonths(6)->toDateString(),
            'qualiplast_tier' => '50L Drum',
            'expected_monthly_volume' => 11500,
            'expected_volume_unit' => 'kg',
            'produces_10_plus_tonnes_monthly' => '1',
            'has_animal_origin' => '1',
            'iscc_declaration_status' => 'active',
            'iscc_signed_date' => now()->subMonths(11)->toDateString(),
            'iscc_expiry_date' => now()->addDays(7)->toDateString(),
            'iscc_doc' => $isccFile,
            'doc_type' => 'environmental_permit',
            'doc_reference_number' => 'EPA-GH-9901',
            'doc_issue_date' => now()->subMonths(6)->toDateString(),
            'doc_expiry_date' => now()->addDays(10)->toDateString(),
            'onboarding_docs' => [$permitFile],
            'is_active' => '1',
            'contact_names' => ['Kofi Boateng'],
            'contact_roles' => ['Executive Chef'],
            'contact_phones' => ['+233245000222'],
            'contact_emails' => ['chef@kempinski.gh'],
        ])->assertRedirect(route('admin.vendors.index'));

        $vendor = Vendor::where('vendor_code', 'VND-020')->firstOrFail();
        $this->assertEquals('Airport Residential', $vendor->area_zone);
        $this->assertEquals(11500.0, $vendor->expected_monthly_volume);
        $this->assertEquals('kg', $vendor->expected_volume_unit);
        $this->assertTrue($vendor->produces_10_plus_tonnes_monthly);
        $this->assertTrue($vendor->has_animal_origin);
        $this->assertTrue($vendor->isIsccExpiringSoon(15));
        $this->assertFalse($vendor->isIsccExpired());
        $this->assertNotNull($vendor->iscc_doc_path);
        $this->assertEquals('chef@kempinski.gh', $vendor->contact_chain_json[0]['email']);

        $this->assertEquals(2, $vendor->documents()->count());
        $permitDoc = $vendor->documents()->where('doc_type', 'environmental_permit')->firstOrFail();

        // Download ISCC declaration and permit document
        $this->actingAs($admin)->get(route('admin.vendors.iscc-doc', $vendor))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.vendors.documents.download', [$vendor, $permitDoc]))->assertStatus(200);

        // Renew/replace existing permit document via standalone document upload
        $renewedPermit = UploadedFile::fake()->create('epa-permit-renewed.pdf', 140, 'application/pdf');
        $this->actingAs($admin)->post(route('admin.vendors.documents.store', $vendor), [
            'doc_type' => 'environmental_permit',
            'doc_reference_number' => 'EPA-GH-2027-01',
            'doc_issue_date' => now()->toDateString(),
            'doc_expiry_date' => now()->addYear()->toDateString(),
            'replace_document_id' => $permitDoc->id,
            'document_file' => $renewedPermit,
        ])->assertRedirect(route('admin.vendors.edit', $vendor));

        $newDoc = VendorDocument::where('reference_number', 'EPA-GH-2027-01')->firstOrFail();
        $this->assertEquals('replaced', $permitDoc->fresh()->status);
        $this->assertEquals($newDoc->id, $permitDoc->fresh()->replaced_by_document_id);

        // Mark renewed doc expired and verify edit view + filters + dashboard alerts
        $this->actingAs($admin)
            ->post(route('admin.vendors.documents.expire', [$vendor, $newDoc]))
            ->assertRedirect(route('admin.vendors.edit', $vendor));
        $this->assertEquals('expired', $newDoc->fresh()->status);

        $this->actingAs($admin)
            ->get(route('admin.vendors.edit', $vendor))
            ->assertStatus(200)
            ->assertSee('Vendor Performance & Compliance Snapshot')
            ->assertSee('Animal Origin Declared')
            ->assertSee('10+ Tonnes/Mo Producer')
            ->assertSee('EPA-GH-2027-01');

        $this->actingAs($admin)
            ->get(route('admin.vendors.index', ['compliance_flag' => 'expiring_attention']))
            ->assertStatus(200)
            ->assertSee('Airport Kempinski Kitchen');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertStatus(200)
            ->assertSee('ISCC Self-Declaration records are expired or expiring within 15 days');

        // Unchecking booleans resets them cleanly while preserving existing ISCC file
        $existingIsccPath = $vendor->iscc_doc_path;
        $this->actingAs($admin)->put(route('admin.vendors.update', $vendor), [
            'vendor_code' => 'VND-020',
            'name' => 'Airport Kempinski Kitchen',
            'tier' => 'hotel',
            'area_zone' => 'Airport Residential',
            'gps_lat' => 5.5592,
            'gps_lng' => -0.1973,
            'mou_status' => 'mou_active',
            'expected_volume_unit' => 'liters',
            'produces_10_plus_tonnes_monthly' => '0',
            'has_animal_origin' => '0',
            'iscc_declaration_status' => 'active',
            'is_active' => '1',
            'contact_names' => ['Kofi Boateng'],
            'contact_roles' => ['Executive Chef'],
            'contact_phones' => ['+233245000222'],
            'contact_emails' => ['chef@kempinski.gh'],
        ])->assertRedirect(route('admin.vendors.index'));

        $freshVendor = $vendor->fresh();
        $this->assertFalse($freshVendor->produces_10_plus_tonnes_monthly);
        $this->assertFalse($freshVendor->has_animal_origin);
        $this->assertEquals($existingIsccPath, $freshVendor->iscc_doc_path);
    }

    public function test_admin_separated_collectors_and_containers_crud_with_phase1_profile_and_qr_filters(): void
    {
        $admin = $this->createAdmin();
        $vendor = Vendor::create([
            'vendor_code' => 'VND-300',
            'name' => 'Osu Marina Bistro',
            'tier' => 'restaurant',
            'area_zone' => 'Osu Corridor',
            'gps_lat' => 5.5560,
            'gps_lng' => -0.1820,
            'mou_status' => 'mou_active',
        ]);

        // Create collector on dedicated /create route with Phase 1 fields
        $this->actingAs($admin)
            ->post(route('admin.collectors.store'), [
                'name' => 'Ibrahim Mensah',
                'email' => 'ibrahim@ucotrace.com',
                'phone' => '+233240112233',
                'collector_id_number' => 'COL-088',
                'assigned_area' => 'Osu Corridor',
                'vehicle_details' => 'Tricycle Aboboyaa - GE-4412-24',
                'password' => 'SecretPass123!',
            ])
            ->assertRedirect(route('admin.collectors.index'));

        $collector = User::where('email', 'ibrahim@ucotrace.com')->firstOrFail();
        $this->assertEquals('COL-088', $collector->collector_id_number);
        $this->assertEquals('Osu Corridor', $collector->assigned_area);
        $this->assertEquals('Tricycle Aboboyaa - GE-4412-24', $collector->vehicle_details);

        // Collector directory filter & edit page
        $this->actingAs($admin)
            ->get(route('admin.collectors.index', ['assigned_area' => 'Osu Corridor']))
            ->assertStatus(200)
            ->assertSee('Ibrahim Mensah')
            ->assertSee('COL-088');

        $this->actingAs($admin)
            ->get(route('admin.collectors.edit', $collector))
            ->assertStatus(200)
            ->assertSee('COL-088')
            ->assertSee('Tricycle Aboboyaa - GE-4412-24');

        // Dedicated Container create + edit + lowercase QR normalization guard
        $this->actingAs($admin)->get(route('admin.containers.create'))->assertStatus(200);

        $this->actingAs($admin)->post(route('admin.containers.store'), [
            'qr_code' => 'qp-25l-001',
            'qualiplast_tier' => '25L Jerrycan',
            'capacity_liters' => 25,
            'assigned_vendor_id' => $vendor->id,
        ])->assertRedirect(route('admin.containers.index'));

        $container = Container::where('qr_code', 'QP-25L-001')->firstOrFail();

        // Duplicate lowercase variant is rejected after normalization
        $this->actingAs($admin)->post(route('admin.containers.store'), [
            'qr_code' => 'qp-25l-001',
            'qualiplast_tier' => '25L Jerrycan',
            'capacity_liters' => 25,
        ])->assertSessionHasErrors('qr_code');

        // Arbitrary free-text container tier is rejected
        $this->actingAs($admin)->post(route('admin.containers.store'), [
            'qr_code' => 'qp-99l-001',
            'qualiplast_tier' => '200LL Typo Drum',
            'capacity_liters' => 200,
        ])->assertSessionHasErrors('qualiplast_tier');

        $this->actingAs($admin)->get(route('admin.containers.edit', $container))->assertStatus(200);

        $this->actingAs($admin)->put(route('admin.containers.update', $container), [
            'qualiplast_tier' => '50L Drum',
            'capacity_liters' => 50,
            'assigned_vendor_id' => '',
            'status' => 'damaged',
            'assignment_notes' => 'Returned damaged after pickup',
        ])->assertRedirect(route('admin.containers.index'));

        $this->assertEquals(3, ContainerAssignment::where('container_id', $container->id)->count());
        $this->assertTrue(
            ContainerAssignment::where('container_id', $container->id)->where('action', 'unassigned')->exists()
        );
        $this->assertTrue(
            ContainerAssignment::where('container_id', $container->id)->where('action', 'status_changed')->exists()
        );

        $freshContainer = $container->fresh();
        $this->assertEquals('50L Drum', $freshContainer->qualiplast_tier);
        $this->assertEquals(50, $freshContainer->capacity_liters);
        $this->assertNull($freshContainer->assigned_vendor_id);
        $this->assertEquals('damaged', $freshContainer->status);

        // Filtered container list + filtered QR sticker PDF
        $this->actingAs($admin)
            ->get(route('admin.containers.index', ['vendor_id' => 'unassigned', 'status' => 'damaged']))
            ->assertStatus(200)
            ->assertSee('QP-25L-001');

        $this->actingAs($admin)
            ->get(route('admin.containers.print-qr', ['vendor_id' => 'unassigned', 'status' => 'damaged']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_admin_events_displays_phase1_kpis_kg_above_expected_flag_and_cost_correction(): void
    {
        $admin = $this->createAdmin();
        $collector = User::create([
            'name' => 'Kojo Field',
            'email' => 'kojo@ucotrace.com',
            'phone' => '+233240223344',
            'collector_id_number' => 'COL-099',
            'assigned_area' => 'Tema Hub',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => true,
        ]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-400',
            'name' => 'Tema Chop Bar',
            'tier' => 'restaurant',
            'gps_lat' => 5.6698,
            'gps_lng' => -0.0166,
            'mou_status' => 'mou_active',
        ]);
        $container = Container::create([
            'qr_code' => 'QP-20L-400',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'assigned_vendor_id' => $vendor->id,
            'status' => 'active',
        ]);

        // Vendor listing derives assigned container tier when qualiplast_tier is blank
        $this->actingAs($admin)
            ->get(route('admin.vendors.index'))
            ->assertStatus(200)
            ->assertSee('20L Jerrycan (QR)')
            ->assertDontSee('Tier not set');

        // Containers create pre-fills vendor's preferred Qualiplast tier when ?vendor_id= is passed
        $drumVendor = Vendor::create([
            'vendor_code' => 'VND-401',
            'name' => 'Accra Drum Hotel',
            'tier' => 'hotel',
            'gps_lat' => 5.6698,
            'gps_lng' => -0.0166,
            'mou_status' => 'mou_active',
            'qualiplast_tier' => '50L Drum',
        ]);
        $this->actingAs($admin)
            ->get(route('admin.containers.create', ['vendor_id' => $drumVendor->id]))
            ->assertStatus(200)
            ->assertSee('value="50L Drum"', false)
            ->assertSee('value="QP-50L"', false);

        // Reject arbitrary free-text Qualiplast tier on vendor
        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'vendor_code' => 'VND-BADTIER',
            'name' => 'Bad Tier Vendor',
            'tier' => 'street',
            'gps_lat' => 5.6698,
            'gps_lng' => -0.0166,
            'mou_status' => 'loi',
            'qualiplast_tier' => 'random-free-text',
        ])->assertSessionHasErrors('qualiplast_tier');

        $event = CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'scan_method' => 'qr_scan',
            'collected_at' => now(),
            'synced_at' => now(),
            'gps_lat' => 5.6698,
            'gps_lng' => -0.0166,
            'volume_liters' => 30.0,
            'volume_kg' => 27.60,
            'container_overload_flag' => true,
            'volume_above_expected_flag' => true,
            'field_device_type' => 'testo',
            'payment_amount' => 150.0,
            'payment_method' => 'momo',
            'collector_pay' => 25.0,
            'fuel_trip_cost' => 14.5,
            'trip_distance_km' => 12.4,
            'receipt_channel' => 'whatsapp',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['flag' => 'above_expected']))
            ->assertStatus(200)
            ->assertSee('Tema Chop Bar')
            ->assertSee('30.0 L');

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertStatus(200)
            ->assertSee('whatsapp')
            ->assertSee('12.4')
            ->assertSee('Send via WhatsApp (Free)')
            ->assertSee('https://wa.me/');

        $this->actingAs($admin)
            ->post(route('admin.events.correction', $event), [
                'volume_liters' => 28.0,
                'payment_amount' => 140.0,
                'payment_method' => 'momo',
                'collector_pay' => 30.0,
                'fuel_trip_cost' => 16.0,
                'trip_distance_km' => 13.0,
                'correction_reason' => 'Reweighed at hub intake scale.',
            ])
            ->assertRedirect();

        $correction = CollectionEvent::where('supersedes_event_id', $event->id)->firstOrFail();
        $this->assertEquals(25.76, (float) $correction->volume_kg);
        $this->assertEquals(30.0, (float) $correction->collector_pay);
        $this->assertEquals(16.0, (float) $correction->fuel_trip_cost);
        $this->assertEquals(13.0, (float) $correction->trip_distance_km);
        $this->assertTrue((bool) $correction->container_overload_flag);

        // Receipt dispatch logs append-only audit entry without mutating collection_events
        $this->actingAs($admin)
            ->postJson(route('admin.events.receipt-dispatched', $correction), ['channel' => 'whatsapp'])
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $this->assertTrue(
            AuditLog::where('action', 'vendor_receipt_dispatched')
                ->where('entity_id', $correction->id)
                ->exists()
        );

        // Admin Audit Logs viewer renders and filters actions
        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['action' => 'collection_corrected']))
            ->assertStatus(200)
            ->assertSee('COLLECTION CORRECTED');
    }

    public function test_admin_settings_rate_limit_batch_1000_custody_lifecycle_trips_csv_export_and_audit_diffs(): void
    {
        $admin = $this->createAdmin();

        // Admin Settings update with comma decimal & diff audit log
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'uco_density_kg_per_liter' => '0,93',
            'gps_mismatch_threshold_meters' => 300,
        ])->assertRedirect(route('admin.settings.index'));

        $this->assertEquals(0.93, AppSetting::ucoDensity());
        $this->assertEquals(300.0, AppSetting::gpsThresholdMeters());
        $settingsAudit = AuditLog::where('action', 'settings_updated')->firstOrFail();
        $this->assertArrayHasKey('changes', $settingsAudit->metadata_json);

        // Vendor phone regex + primary contact + duplicate name & outside-Ghana non-blocking warnings + audit diff
        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'vendor_code' => 'VND-700',
            'name' => 'Accra Kitchen Alpha',
            'tier' => 'restaurant',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'mou_status' => 'mou_active',
            'contact_names' => ['Primary Lead'],
            'contact_phones' => ['123'],
        ])->assertSessionHasErrors('contact_phones.*');

        $this->actingAs($admin)->post(route('admin.vendors.store'), [
            'vendor_code' => 'VND-701',
            'name' => 'Outside Ghana Diner',
            'tier' => 'restaurant',
            'gps_lat' => 51.5074,
            'gps_lng' => -0.1278,
            'mou_status' => 'mou_active',
            'primary_contact_index' => '1',
            'contact_names' => ['Backup Chef', 'Owner Lead'],
            'contact_phones' => ['+233240111222', '+233240333444'],
        ])
            ->assertRedirect(route('admin.vendors.index'))
            ->assertSessionMissing('warning');

        $vendor = Vendor::where('vendor_code', 'VND-701')->firstOrFail();
        $this->assertEquals('+233240333444', $vendor->primaryContact()['phone']);

        $this->actingAs($admin)->put(route('admin.vendors.update', $vendor), [
            'vendor_code' => 'VND-701',
            'name' => 'Outside Ghana Diner',
            'tier' => 'hotel',
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'mou_status' => 'mou_active',
            'contact_names' => ['Owner Lead'],
            'contact_phones' => ['+233240333444'],
        ])->assertRedirect(route('admin.vendors.index'));

        $vendorAudit = AuditLog::where('action', 'vendor_updated')->where('entity_id', $vendor->id)->firstOrFail();
        $this->assertEquals('restaurant', $vendorAudit->metadata_json['changes']['tier']['old']);
        $this->assertEquals('hotel', $vendorAudit->metadata_json['changes']['tier']['new']);

        // Batch 1,000 containers + collected transfer block + depot check-in / return lifecycle
        $this->actingAs($admin)->post(route('admin.containers.batch'), [
            'prefix' => 'BULK-20L',
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'quantity' => 1000,
            'assigned_vendor_id' => $vendor->id,
        ])->assertRedirect(route('admin.containers.index'));
        $this->assertEquals(1000, Container::where('qr_code', 'like', 'BULK-20L-%')->count());

        $sampleContainer = Container::where('qr_code', 'BULK-20L-001')->firstOrFail();
        $sampleContainer->update(['custody_state' => 'collected']);

        $this->actingAs($admin)->put(route('admin.containers.update', $sampleContainer), [
            'qualiplast_tier' => '20L Jerrycan',
            'capacity_liters' => 20,
            'assigned_vendor_id' => '',
            'status' => 'active',
        ])->assertSessionHasErrors('assigned_vendor_id');

        $this->actingAs($admin)->post(route('admin.containers.mark-at-depot', $sampleContainer))->assertRedirect();
        $this->assertEquals('at_depot', $sampleContainer->fresh()->custody_state);

        $this->actingAs($admin)->post(route('admin.containers.return-to-vendor', $sampleContainer))->assertRedirect();
        $this->assertEquals('at_vendor', $sampleContainer->fresh()->custody_state);

        // Daily Trips page & CSV Export + sorting
        $collector = User::create([
            'name' => 'Trip Tester',
            'email' => 'trip@ucotrace.gh',
            'phone' => '+233245556667',
            'password' => Hash::make('Secret123!'),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => true,
        ]);
        $trip = DailyTrip::create([
            'collector_id' => $collector->id,
            'trip_date' => now()->toDateString(),
            'total_distance_km' => 12.0,
            'fuel_trip_cost' => 45.0,
            'collector_pay' => 30.0,
        ]);

        $this->actingAs($admin)->get(route('admin.trips.index'))->assertStatus(200)->assertSee('Trip Tester');
        $this->actingAs($admin)->put(route('admin.trips.update', $trip), [
            'total_distance_km' => 18.5,
            'fuel_trip_cost' => 60.0,
            'collector_pay' => 35.0,
        ])->assertRedirect();
        $this->assertEquals(18.5, (float) $trip->fresh()->total_distance_km);

        CollectionEvent::create([
            'client_event_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'daily_trip_id' => $trip->id,
            'container_id' => $sampleContainer->id,
            'scan_method' => 'qr_scan',
            'handling_mode' => 'swap',
            'collected_at' => now(),
            'synced_at' => now(),
            'gps_lat' => 5.6037,
            'gps_lng' => -0.1870,
            'volume_liters' => 16.0,
            'density_used' => 0.93,
            'volume_kg' => 14.88,
            'field_device_type' => 'testo',
            'payment_amount' => 90.0,
            'payment_method' => 'cash',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['sort' => 'volume_liters', 'dir' => 'asc']))
            ->assertStatus(200)
            ->assertSee('Export CSV');

        $csvRes = $this->actingAs($admin)->get(route('admin.events.export'));
        $csvRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('content-type'));
        $this->assertStringContainsString('BULK-20L-001', $csvRes->streamedContent());

        // Admin login rate limit after 5 bad attempts
        auth()->logout();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@ucotrace.gh', 'password' => 'WrongPass'])
                ->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'admin@ucotrace.gh', 'password' => 'WrongPass'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(AuditLog::where('action', 'admin_login_throttled')->exists());
    }
}
