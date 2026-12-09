<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchCorrection;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function __construct(private readonly BatchService $batchService) {}

    public function index(Request $request): View
    {
        $query = Batch::query()
            ->with([
                'storageLocation',
                'creator',
                'latestStatusHistory',
                'latestEffectiveResult.storageLocation',
                'corrections',
                'vendorSummaries',
                'batchCollections.collectionEvent.supersededBy',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('batch_code', 'like', "%{$search}%")
                    ->orWhereHas('vendorSummaries', function ($vq) use ($search) {
                        $vq->where('vendor_name_snapshot', 'like', "%{$search}%")
                            ->orWhere('vendor_code_snapshot', 'like', "%{$search}%");
                    });
            });
        }

        if ($mode = $request->input('mode')) {
            if (in_array($mode, Batch::MODES, true)) {
                $query->where('mode', $mode);
            }
        }

        if ($locationId = $request->input('storage_location_id')) {
            $locInt = (int) $locationId;
            $query->whereHas('latestEffectiveResult', fn ($eq) => $eq->where('storage_location_id', $locInt));
        }

        if ($status = $request->input('status')) {
            if (in_array($status, Batch::STATUSES, true)) {
                $query->whereHas('latestStatusHistory', fn ($sq) => $sq->where('status', $status));
            }
        }

        if ($vendorId = $request->input('vendor_id')) {
            $vInt = (int) $vendorId;
            $query->whereHas('batchCollections', fn ($cq) => $cq->where('vendor_id', $vInt));
        }

        if ($request->filled('animal_origin')) {
            $ao = $request->input('animal_origin') === '1';
            $query->whereHas('latestEffectiveResult', fn ($eq) => $eq->where('has_animal_origin', $ao));
        }

        if ($from = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        $batches = $query->paginate(20)->withQueryString();

        $allEffective = Batch::query()
            ->with(['latestEffectiveResult', 'latestStatusHistory', 'corrections'])
            ->get();

        $summary = [
            'total_batches' => $allEffective->count(),
            'total_liters' => (float) $allEffective->sum(fn (Batch $b) => (float) ($b->latestEffectiveResult?->total_liters ?? $b->total_liters)),
            'total_kg' => (float) $allEffective->sum(fn (Batch $b) => (float) ($b->latestEffectiveResult?->total_kg ?? $b->total_kg)),
            'animal_origin_count' => $allEffective->filter(fn (Batch $b) => (bool) ($b->latestEffectiveResult?->has_animal_origin ?? $b->has_animal_origin))->count(),
            'corrected_count' => $allEffective->filter(fn (Batch $b) => $b->corrections->isNotEmpty())->count(),
        ];

        $locations = StorageLocation::where('type', '!=', 'sample_store')->orderBy('name')->get(['id', 'code', 'name']);
        $vendors = Vendor::orderBy('name')->get(['id', 'vendor_code', 'name']);

        return view('admin.batches.index', compact('batches', 'summary', 'locations', 'vendors'));
    }

    public function create(Request $request): View
    {
        $filters = $request->only([
            'search', 'date_from', 'date_to', 'vendor_id', 'tier', 'collector_id',
            'ffa_min', 'ffa_max', 'miu_min', 'miu_max',
            'gps_mismatch', 'over_volume', 'weighbridge_mismatch',
            'iscc_status', 'confirmation_status',
        ]);

        $eligibleEvents = $this->batchService
            ->eligibleCollectionsQuery($filters)
            ->paginate(30)
            ->withQueryString();

        $locations = StorageLocation::active()
            ->where('type', '!=', 'sample_store')
            ->orderBy('name')
            ->get();

        $vendors = Vendor::orderBy('name')->get(['id', 'vendor_code', 'name']);
        $collectors = User::where('role', User::ROLE_COLLECTOR)->orderBy('name')->get(['id', 'name']);

        return view('admin.batches.create', compact('eligibleEvents', 'locations', 'vendors', 'collectors', 'filters'));
    }

    public function review(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(Batch::MODES)],
            'storage_location_id' => ['required', 'integer', 'exists:storage_locations,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['integer'],
            'allocations' => ['required', 'array'],
        ]);

        $allocationsMap = $this->extractSelectedAllocations($request, $validated['selected']);
        $preview = $this->batchService->buildPreview(
            $allocationsMap,
            (int) $validated['storage_location_id'],
            $validated['mode'],
            $validated['notes'] ?? null
        );

        return view('admin.batches.review', [
            'preview' => $preview,
            'allocationsMap' => $allocationsMap,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(Batch::MODES)],
            'storage_location_id' => ['required', 'integer', 'exists:storage_locations,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['integer'],
            'allocations' => ['required', 'array'],
            'confirm_append_only' => ['accepted'],
        ]);

        $allocationsMap = $this->extractSelectedAllocations($request, $validated['selected']);

        try {
            $batch = $this->batchService->createBatch(
                allocationsMap: $allocationsMap,
                storageLocationId: (int) $validated['storage_location_id'],
                mode: $validated['mode'],
                actorUserId: $request->user()->id,
                notes: $validated['notes'] ?? null,
                ipAddress: $request->ip()
            );
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.batches.create')
                ->withErrors($e->errors())
                ->withInput();
        }

        return redirect()
            ->route('admin.batches.show', $batch)
            ->with('success', "Batch {$batch->batch_code} created ({$batch->collection_count} collections, " . number_format((float) $batch->total_liters, 2) . ' L).');
    }

    public function show(Batch $batch): View
    {
        $batch->load([
            'storageLocation',
            'creator',
            'batchCollections.collectionEvent.collector',
            'batchCollections.collectionEvent.container',
            'batchCollections.collectionEvent.supersededBy',
            'vendorSummaries',
            'statusHistories.actor',
            'corrections.creator',
            'corrections.newStorageLocation',
            'corrections.lines.collectionEvent',
            'effectiveResults.storageLocation',
            'latestEffectiveResult.storageLocation',
            'retainedSamples.storageLocation',
            'retainedSamples.takenByUser',
            'retainedSamples.histories.storageLocation',
            'retainedSamples.histories.actor',
            'labResults.creator',
            'labResults.supersededBy',
            'batchCollections.collectionEvent.labResults.creator',
            'batchCollections.collectionEvent.labResults.supersededBy',
        ]);

        $effectiveLineage = $this->batchService->effectiveLineageRows($batch);
        $pendingSourceCorrections = $this->batchService->pendingSourceCorrections($batch);
        $locations = StorageLocation::active()
            ->where('type', '!=', 'sample_store')
            ->orderBy('name')
            ->get();
        $sampleLocations = StorageLocation::active()
            ->where('type', 'sample_store')
            ->orderBy('name')
            ->get();
        $hasActiveSample = $batch->retainedSamples->contains(
            fn ($s) => $s->effectiveStatus() !== 'used_up'
        );

        $auditLogs = AuditLog::query()
            ->with('actor')
            ->where('entity_type', 'batch')
            ->where('entity_id', $batch->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.batches.show', compact(
            'batch',
            'effectiveLineage',
            'pendingSourceCorrections',
            'locations',
            'sampleLocations',
            'hasActiveSample',
            'auditLogs'
        ));
    }

    public function storeCorrection(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(BatchCorrection::TYPES)],
            'collection_event_id' => ['nullable', 'integer'],
            'new_liters' => ['nullable', 'string'],
            'new_storage_location_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $correction = $this->batchService->applyCorrection(
            batch: $batch,
            payload: $validated,
            actorUserId: $request->user()->id,
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.batches.show', $batch)
            ->with('success', "Append-only batch correction #{$correction->id} recorded.");
    }

    /**
     * @param  array<int, int|string>  $selectedIds
     * @return array<int, array{liters: mixed, disputed_acknowledged: bool}>
     */
    private function extractSelectedAllocations(Request $request, array $selectedIds): array
    {
        $rawAllocations = $request->input('allocations', []);
        $map = [];
        foreach ($selectedIds as $id) {
            $intId = (int) $id;
            $row = is_array($rawAllocations[$intId] ?? null) ? $rawAllocations[$intId] : [];
            $map[$intId] = [
                'liters' => $row['liters'] ?? '',
                'disputed_acknowledged' => ! empty($row['disputed_acknowledged']),
            ];
        }

        return $map;
    }
}
