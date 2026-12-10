<?php

namespace Tests\Feature;

use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\StockLedgerEntry;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_ledger_in_loss_depleted_reversal_and_period_close(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'TNK-S1', 'name' => 'Stock Tank', 'type' => 'tank', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-S1',
            'name' => 'Stock Vendor',
            'tier' => 'hotel',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'is_active' => true,
        ]);
        $container = Container::create([
            'qr_code' => 'QR-STK-1',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 100,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);
        $event = CollectionEvent::create([
            'client_event_uuid' => '66666666-6666-4666-8666-666666666666',
            'vendor_id' => $vendor->id,
            'collector_id' => $collector->id,
            'container_id' => $container->id,
            'volume_liters' => 100.0,
            'volume_kg' => 92.0,
            'density_used' => 0.92,
            'field_device_type' => 'colorimetric',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'collected_at' => now(),
            'synced_at' => now(),
        ]);

        // Batch creation automatically records In entry (FR-F01).
        $batch = app(BatchService::class)->createBatch([$event->id => ['liters' => 100.0]], $tank->id, 'segregated', $admin->id);
        $ledger = app(StockLedgerService::class);
        $this->assertEqualsWithDelta(100.0, $ledger->batchBalance($batch->id)['liters'], 0.01);

        // Negative balance rejected (FR-F03).
        $this->actingAs($admin)->post(route('admin.stock-ledger.loss.store'), [
            'batch_id' => $batch->id,
            'entry_date' => now()->toDateString(),
            'category' => 'spillage',
            'quantity' => 150.0,
            'unit' => 'liters',
            'reason' => 'Too large loss',
        ])->assertSessionHasErrors('quantity');

        // 100% Loss transitions batch to Depleted (FR-F09).
        $this->actingAs($admin)->post(route('admin.stock-ledger.loss.store'), [
            'batch_id' => $batch->id,
            'entry_date' => now()->toDateString(),
            'category' => 'spillage',
            'quantity' => 100.0,
            'unit' => 'liters',
            'reason' => 'Full tank spill test',
        ])->assertRedirect(route('admin.stock-ledger.index'));

        $this->assertEqualsWithDelta(0.0, $ledger->batchBalance($batch->id)['liters'], 0.01);
        $this->assertSame('depleted', $batch->fresh()->latestStatusHistory->status);

        // Reversal restores balance & status back to in_storage.
        $lossEntry = StockLedgerEntry::where('type', 'loss')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.stock-ledger.reverse', $lossEntry), [
            'reason' => 'Recorded on wrong batch',
        ])->assertRedirect(route('admin.stock-ledger.index'));

        $this->assertEqualsWithDelta(100.0, $ledger->batchBalance($batch->id)['liters'], 0.01);
        $this->assertSame('in_storage', $batch->fresh()->latestStatusHistory->status);

        // Period close with physical count variance (95 L physical vs 100 L book = -5 L).
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $this->actingAs($admin)->post(route('admin.stock-ledger.period-close'), [
            'period_start' => $start,
            'period_end' => $end,
            'physical' => [$tank->id => '95.00'],
            'notes' => 'Monthly physical dip',
        ])->assertRedirect(route('admin.stock-ledger.index'));

        $this->assertEqualsWithDelta(95.0, $ledger->batchBalance($batch->id)['liters'], 0.01);

        // Closed period rejects new entry dated inside it (FR-F07).
        $this->actingAs($admin)->post(route('admin.stock-ledger.loss.store'), [
            'batch_id' => $batch->id,
            'entry_date' => now()->toDateString(),
            'category' => 'sampling',
            'quantity' => 1.0,
            'unit' => 'liters',
            'reason' => 'Should be blocked in closed period',
        ])->assertSessionHasErrors('entry_date');

        // Append-only Eloquent + DB trigger check.
        $this->expectException(LogicException::class);
        $lossEntry->update(['liters' => -1]);
    }

    public function test_database_triggers_block_raw_updates_on_stock_ledger(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $collector = User::factory()->create(['role' => User::ROLE_COLLECTOR, 'is_active' => true]);
        $tank = StorageLocation::create(['code' => 'TNK-S2', 'name' => 'Stock Tank 2', 'type' => 'tank', 'is_active' => true]);
        $vendor = Vendor::create([
            'vendor_code' => 'VND-S2',
            'name' => 'Stock Vendor 2',
            'tier' => 'street',
            'gps_lat' => 5.6,
            'gps_lng' => -0.1,
            'mou_status' => 'active',
            'is_active' => true,
        ]);
        $container = Container::create([
            'qr_code' => 'QR-STK-2',
            'qualiplast_tier' => '20L',
            'capacity_liters' => 50,
            'status' => 'assigned',
            'assigned_vendor_id' => $vendor->id,
        ]);
        $event = CollectionEvent::create([
            'client_event_uuid' => '77777777-7777-4777-8777-777777777777',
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

        app(BatchService::class)->createBatch([$event->id => ['liters' => 50]], $tank->id, 'segregated', $admin->id);
        $entry = StockLedgerEntry::firstOrFail();

        $this->expectException(\Throwable::class);
        DB::table('stock_ledger_entries')->where('id', $entry->id)->delete();
    }
}
