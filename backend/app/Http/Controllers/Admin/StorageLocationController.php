<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BatchEffectiveResult;
use App\Models\RetainedSample;
use App\Models\StorageLocation;
use App\Services\AuditService;
use App\Services\BatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StorageLocationController extends Controller
{
    public function __construct(
        private readonly BatchService $batchService,
        private readonly AuditService $auditService,
    ) {}

    public function index(): View
    {
        $locations = StorageLocation::query()
            ->withCount('batches')
            ->orderByDesc('is_active')
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $stockByLocation = [];
        foreach ($locations as $loc) {
            $stockByLocation[$loc->id] = $this->batchService->currentLitersInLocation($loc->id);
        }

        $activeSamplesByLocation = RetainedSample::query()
            ->with(['batch', 'storageLocation', 'histories.storageLocation'])
            ->orderByDesc('id')
            ->get()
            ->filter(fn (RetainedSample $s) => $s->effectiveStatus() !== 'used_up')
            ->groupBy(fn (RetainedSample $s) => $s->effectiveStorageLocation()?->id);

        return view('admin.storage-locations.index', compact('locations', 'stockByLocation', 'activeSamplesByLocation'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:storage_locations,code'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(StorageLocation::TYPES)],
            'capacity_liters' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $location = StorageLocation::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'capacity_liters' => $validated['capacity_liters'] !== null && $validated['capacity_liters'] !== ''
                ? (float) $validated['capacity_liters']
                : null,
            'notes' => $validated['notes'] ? trim($validated['notes']) : null,
            'is_active' => true,
        ]);

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'storage_location_created',
            entityType: 'storage_location',
            entityId: $location->id,
            metadata: [
                'code' => $location->code,
                'name' => $location->name,
                'type' => $location->type,
                'capacity_liters' => $location->capacity_liters,
            ],
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.storage-locations.index')
            ->with('success', "Storage location {$location->code} ({$location->name}) added.");
    }

    public function update(Request $request, StorageLocation $storageLocation): RedirectResponse
    {
        $before = $storageLocation->only(['name', 'capacity_liters', 'notes']);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'capacity_liters' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $storageLocation->update([
            'name' => trim($validated['name']),
            'capacity_liters' => $validated['capacity_liters'] !== null && $validated['capacity_liters'] !== ''
                ? (float) $validated['capacity_liters']
                : null,
            'notes' => $validated['notes'] ? trim($validated['notes']) : null,
        ]);

        $diff = $this->auditService->computeDiff(
            $before,
            $storageLocation->fresh()->only(['name', 'capacity_liters', 'notes'])
        );

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'storage_location_updated',
            entityType: 'storage_location',
            entityId: $storageLocation->id,
            metadata: [
                'code' => $storageLocation->code,
                'changes' => $diff,
            ],
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.storage-locations.index')
            ->with('success', "Storage location {$storageLocation->code} updated.");
    }

    public function toggleActive(Request $request, StorageLocation $storageLocation): RedirectResponse
    {
        $oldActive = $storageLocation->is_active;

        // Protect against deactivating if actively holding non-zero stock is optional; FR-A07 allows deactivating
        // while keeping existing records intact and preventing deletion.
        $storageLocation->update(['is_active' => ! $oldActive]);

        $hasReferences = $storageLocation->batches()->exists()
            || BatchEffectiveResult::where('storage_location_id', $storageLocation->id)->exists();

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: $storageLocation->is_active ? 'storage_location_activated' : 'storage_location_deactivated',
            entityType: 'storage_location',
            entityId: $storageLocation->id,
            metadata: [
                'code' => $storageLocation->code,
                'old_active' => $oldActive,
                'new_active' => $storageLocation->is_active,
                'in_use' => $hasReferences,
            ],
            ipAddress: $request->ip()
        );

        $verb = $storageLocation->is_active ? 'activated' : 'deactivated';

        return redirect()
            ->route('admin.storage-locations.index')
            ->with('success', "Storage location {$storageLocation->code} {$verb}.");
    }
}
