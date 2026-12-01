<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\ContainerAssignment;
use App\Models\Vendor;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ContainerController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Request $request): View
    {
        $query = Container::with('assignedVendor:id,vendor_code,name,area_zone');

        $this->applyFilters($query, $request);

        $containers = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $vendors = Vendor::where('is_active', true)->orderBy('name')->get(['id', 'vendor_code', 'name']);

        $stats = [
            'total' => Container::count(),
            'active' => Container::where('status', 'active')->count(),
            'assigned' => Container::where('status', 'active')->whereNotNull('assigned_vendor_id')->count(),
            'in_transit' => Container::where('custody_state', 'collected')->count(),
            'at_depot' => Container::where('custody_state', 'at_depot')->count(),
            'damaged' => Container::whereIn('status', ['damaged', 'retired'])->count(),
        ];

        return view('admin.containers.index', compact('containers', 'vendors', 'stats'));
    }

    public function create(Request $request): View
    {
        $vendors = Vendor::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'vendor_code', 'name', 'area_zone', 'qualiplast_tier']);

        $selectedVendorId = $request->integer('vendor_id') ?: null;
        $selectedVendor = $selectedVendorId ? $vendors->firstWhere('id', $selectedVendorId) : null;

        $defaultTier = $selectedVendor?->qualiplast_tier && array_key_exists($selectedVendor->qualiplast_tier, Container::STANDARD_TIERS)
            ? $selectedVendor->qualiplast_tier
            : '20L Jerrycan';
        $defaultCap = Container::STANDARD_TIERS[$defaultTier] ?? 20;
        $defaultPrefix = ($defaultCap >= 100 ? 'DRM-' : 'QP-') . (int) $defaultCap . 'L';

        $nextNum = (Container::where('qr_code', 'like', $defaultPrefix . '-%')->count()) + 1;
        do {
            $suggestedCode = $defaultPrefix . '-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Container::where('qr_code', $suggestedCode)->exists());

        return view('admin.containers.form', [
            'container' => new Container([
                'qr_code' => $suggestedCode,
                'qualiplast_tier' => $defaultTier,
                'capacity_liters' => $defaultCap,
                'assigned_vendor_id' => $selectedVendor?->id,
                'status' => 'active',
            ]),
            'defaultPrefix' => $defaultPrefix,
            'selectedVendorId' => $selectedVendor?->id,
            'isEdit' => false,
            'vendors' => $vendors,
        ]);
    }

    public function edit(Container $container): View
    {
        $vendors = Vendor::where('is_active', true)->orderBy('name')->get(['id', 'vendor_code', 'name', 'area_zone']);
        $container->load([
            'assignments.fromVendor:id,vendor_code,name',
            'assignments.toVendor:id,vendor_code,name',
            'assignments.assignedBy:id,name',
        ]);

        return view('admin.containers.form', [
            'container' => $container,
            'isEdit' => true,
            'vendors' => $vendors,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'qr_code' => strtoupper(trim((string) $request->input('qr_code'))),
        ]);

        $validated = $request->validate([
            'qr_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:containers,qr_code'],
            'qualiplast_tier' => ['required', 'string', Rule::in(array_keys(Container::STANDARD_TIERS))],
            'capacity_liters' => ['required', 'numeric', 'gt:0', 'max:5000'],
            'assigned_vendor_id' => ['nullable', 'exists:vendors,id'],
            'status' => ['nullable', Rule::in(Container::STATUSES)],
        ]);

        $container = DB::transaction(function () use ($validated, $request) {
            $status = $validated['status'] ?? 'active';
            $assignedVendorId = $validated['assigned_vendor_id'] ?? null;
            $custodyState = $status !== 'active'
                ? $status
                : ($assignedVendorId ? 'at_vendor' : 'at_depot');

            $container = Container::create([
                'qr_code' => $validated['qr_code'],
                'qualiplast_tier' => $validated['qualiplast_tier'],
                'capacity_liters' => $validated['capacity_liters'],
                'assigned_vendor_id' => $assignedVendorId,
                'status' => $status,
                'custody_state' => $custodyState,
            ]);

            $this->recordAssignment(
                container: $container,
                fromVendorId: null,
                toVendorId: $container->assigned_vendor_id,
                actorId: $request->user()?->id,
                action: $container->assigned_vendor_id ? 'assigned' : 'created',
                notes: 'Initial container registration'
            );

            return $container;
        });

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'container_created',
            entityType: 'container',
            entityId: $container->id,
            metadata: [
                'qr_code' => $container->qr_code,
                'qualiplast_tier' => $container->qualiplast_tier,
                'assigned_vendor_id' => $container->assigned_vendor_id,
            ],
            ipAddress: $request->ip()
        );

        return redirect()->route('admin.containers.index')
            ->with('success', "Container {$container->qr_code} registered.");
    }

    public function generateBatch(Request $request): RedirectResponse
    {
        $request->merge([
            'prefix' => strtoupper(trim((string) $request->input('prefix'))),
        ]);

        $validated = $request->validate([
            'prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'qualiplast_tier' => ['required', 'string', Rule::in(array_keys(Container::STANDARD_TIERS))],
            'capacity_liters' => ['required', 'numeric', 'gt:0', 'max:5000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'assigned_vendor_id' => ['nullable', 'exists:vendors,id'],
        ]);

        $prefix = $validated['prefix'];
        $actorId = $request->user()?->id;
        $assignedVendorId = ! empty($validated['assigned_vendor_id']) ? (int) $validated['assigned_vendor_id'] : null;
        $custodyState = $assignedVendorId ? 'at_vendor' : 'at_depot';

        $createdCodes = DB::transaction(function () use ($prefix, $validated, $actorId, $assignedVendorId, $custodyState) {
            $existingCodes = Container::where('qr_code', 'like', "{$prefix}-%")->pluck('qr_code')->all();
            $existingSet = array_flip($existingCodes);

            $startNum = count($existingCodes) + 1;
            $codes = [];
            $rows = [];
            $now = now();
            $num = $startNum;

            for ($i = 0; $i < $validated['quantity']; $i++) {
                do {
                    $code = $prefix . '-' . str_pad((string) $num, 3, '0', STR_PAD_LEFT);
                    $num++;
                } while (isset($existingSet[$code]));

                $existingSet[$code] = true;
                $codes[] = $code;
                $rows[] = [
                    'qr_code' => $code,
                    'qualiplast_tier' => $validated['qualiplast_tier'],
                    'capacity_liters' => $validated['capacity_liters'],
                    'assigned_vendor_id' => $assignedVendorId,
                    'status' => 'active',
                    'custody_state' => $custodyState,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 250) as $chunk) {
                Container::insert($chunk);
            }

            $action = $assignedVendorId ? 'assigned' : 'created';
            foreach (array_chunk($codes, 250) as $codeChunk) {
                $idMap = Container::whereIn('qr_code', $codeChunk)->pluck('id', 'qr_code');
                $assignRows = [];
                foreach ($codeChunk as $c) {
                    if (! isset($idMap[$c])) {
                        continue;
                    }
                    $assignRows[] = [
                        'container_id' => $idMap[$c],
                        'from_vendor_id' => null,
                        'to_vendor_id' => $assignedVendorId,
                        'assigned_by_user_id' => $actorId,
                        'action' => $action,
                        'notes' => 'Batch QR generation',
                        'created_at' => $now,
                    ];
                }
                if (! empty($assignRows)) {
                    ContainerAssignment::insert($assignRows);
                }
            }

            return $codes;
        });

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'containers_batch_generated',
            entityType: 'container',
            metadata: [
                'count' => count($createdCodes),
                'first' => $createdCodes[0] ?? null,
                'qualiplast_tier' => $validated['qualiplast_tier'],
            ],
            ipAddress: $request->ip()
        );

        return redirect()->route('admin.containers.index')
            ->with('success', count($createdCodes) . " QR container codes generated ({$createdCodes[0]} .. " . end($createdCodes) . ').');
    }

    public function update(Request $request, Container $container): RedirectResponse
    {
        $validated = $request->validate([
            'qualiplast_tier' => ['sometimes', 'required', 'string', Rule::in(array_keys(Container::STANDARD_TIERS))],
            'capacity_liters' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:5000'],
            'assigned_vendor_id' => ['nullable', 'exists:vendors,id'],
            'status' => ['required', Rule::in(Container::STATUSES)],
            'assignment_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $oldVendorId = $container->assigned_vendor_id;
        $oldStatus = $container->status;
        $oldCustody = $container->custody_state;
        $newVendorId = array_key_exists('assigned_vendor_id', $validated) && $validated['assigned_vendor_id'] !== null
            ? (int) $validated['assigned_vendor_id']
            : null;
        $newStatus = $validated['status'];

        if ($oldCustody === 'collected' && $oldVendorId !== $newVendorId && $newStatus === 'active') {
            return back()->withErrors([
                'assigned_vendor_id' => 'Container is currently Collected (In Transit). Mark it At Depot before reassigning or unassigning.',
            ])->withInput();
        }

        $newCustodyState = match (true) {
            $newStatus === 'damaged' => 'damaged',
            $newStatus === 'retired' => 'retired',
            $newVendorId === null => 'at_depot',
            $oldVendorId !== $newVendorId => 'at_vendor',
            in_array($oldCustody, ['damaged', 'retired'], true) => 'at_vendor',
            default => $oldCustody ?: 'at_vendor',
        };

        $auditFields = ['qualiplast_tier', 'capacity_liters', 'assigned_vendor_id', 'status', 'custody_state'];
        $before = $container->only($auditFields);

        DB::transaction(function () use ($container, $validated, $oldVendorId, $newVendorId, $oldStatus, $newStatus, $newCustodyState, $request) {
            $container->update([
                'qualiplast_tier' => $validated['qualiplast_tier'] ?? $container->qualiplast_tier,
                'capacity_liters' => $validated['capacity_liters'] ?? $container->capacity_liters,
                'assigned_vendor_id' => $newVendorId,
                'status' => $newStatus,
                'custody_state' => $newCustodyState,
            ]);

            $notes = isset($validated['assignment_notes']) ? trim((string) $validated['assignment_notes']) ?: null : null;

            if ($oldVendorId !== $newVendorId) {
                $action = match (true) {
                    $oldVendorId === null && $newVendorId !== null => 'assigned',
                    $oldVendorId !== null && $newVendorId === null => 'unassigned',
                    default => 'transferred',
                };
                $this->recordAssignment($container, $oldVendorId, $newVendorId, $request->user()?->id, $action, $notes);
            }

            if ($oldStatus !== $newStatus) {
                $statusNote = "Status changed: {$oldStatus} -> {$newStatus}" . ($notes ? " ({$notes})" : '');
                $this->recordAssignment($container, $newVendorId, $newVendorId, $request->user()?->id, 'status_changed', $statusNote);
            }
        });

        $changes = $this->auditService->computeDiff($before, $container->fresh()->only($auditFields));

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'container_updated',
            entityType: 'container',
            entityId: $container->id,
            metadata: [
                'qr_code' => $container->qr_code,
                'old_vendor_id' => $oldVendorId,
                'new_vendor_id' => $newVendorId,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'changes' => $changes,
            ],
            ipAddress: $request->ip()
        );

        return redirect()->route('admin.containers.index')
            ->with('success', "Container {$container->qr_code} updated.");
    }

    public function markAtDepot(Request $request, Container $container): RedirectResponse
    {
        if ($container->status !== 'active') {
            return back()->withErrors([
                'custody' => "Container {$container->qr_code} is {$container->status} and cannot be checked in as active depot stock.",
            ]);
        }

        $oldCustody = $container->custody_state;
        DB::transaction(function () use ($container, $request, $oldCustody) {
            $container->update(['custody_state' => 'at_depot']);
            $this->recordAssignment(
                container: $container,
                fromVendorId: $container->assigned_vendor_id,
                toVendorId: $container->assigned_vendor_id,
                actorId: $request->user()?->id,
                action: 'checked_in_depot',
                notes: "Custody changed: {$oldCustody} -> at_depot"
            );
        });

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'container_custody_changed',
            entityType: 'container',
            entityId: $container->id,
            metadata: [
                'qr_code' => $container->qr_code,
                'changes' => ['custody_state' => ['old' => $oldCustody, 'new' => 'at_depot']],
            ],
            ipAddress: $request->ip()
        );

        return back()->with('success', "Container {$container->qr_code} checked in at Depot.");
    }

    public function returnToVendor(Request $request, Container $container): RedirectResponse
    {
        if ($container->status !== 'active' || $container->assigned_vendor_id === null) {
            return back()->withErrors([
                'custody' => "Container {$container->qr_code} must be active and assigned to a vendor before returning it to site.",
            ]);
        }

        $oldCustody = $container->custody_state;
        DB::transaction(function () use ($container, $request, $oldCustody) {
            $container->update(['custody_state' => 'at_vendor']);
            $this->recordAssignment(
                container: $container,
                fromVendorId: $container->assigned_vendor_id,
                toVendorId: $container->assigned_vendor_id,
                actorId: $request->user()?->id,
                action: 'returned_to_vendor',
                notes: "Custody changed: {$oldCustody} -> at_vendor"
            );
        });

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'container_custody_changed',
            entityType: 'container',
            entityId: $container->id,
            metadata: [
                'qr_code' => $container->qr_code,
                'changes' => ['custody_state' => ['old' => $oldCustody, 'new' => 'at_vendor']],
            ],
            ipAddress: $request->ip()
        );

        return back()->with('success', "Container {$container->qr_code} returned to vendor site.");
    }

    public function printQrPdf(Request $request): Response
    {
        $query = Container::with('assignedVendor:id,vendor_code,name')
            ->orderBy('qr_code');

        if ($ids = $request->input('ids')) {
            $idArray = array_filter(explode(',', (string) $ids));
            if ($idArray !== []) {
                $query->whereIn('id', $idArray);
            }
        } else {
            if (! $request->filled('status')) {
                $query->where('status', 'active');
            }
            $this->applyFilters($query, $request);
        }

        // Supports full 100-container batches without silent 60-item truncation.
        $containers = $query->limit(250)->get()->map(function (Container $c) {
            $svg = QrCode::format('svg')->size(140)->margin(1)->generate($c->qr_code);
            return [
                'container' => $c,
                'qr_data_uri' => 'data:image/svg+xml;base64,' . base64_encode($svg),
            ];
        });

        $pdf = Pdf::loadView('admin.containers.qr-pdf', [
            'items' => $containers,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('uco-container-qr-stickers.pdf');
    }

    private function recordAssignment(
        Container $container,
        ?int $fromVendorId,
        ?int $toVendorId,
        ?int $actorId,
        string $action,
        ?string $notes = null
    ): void {
        ContainerAssignment::create([
            'container_id' => $container->id,
            'from_vendor_id' => $fromVendorId,
            'to_vendor_id' => $toVendorId,
            'assigned_by_user_id' => $actorId,
            'action' => $action,
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }

    private function applyFilters($query, Request $request): void
    {
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('qr_code', 'like', "%{$search}%")
                    ->orWhere('qualiplast_tier', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($custody = $request->input('custody_state')) {
            $query->where('custody_state', $custody);
        }

        if ($vendorId = $request->input('vendor_id')) {
            if ($vendorId === 'unassigned') {
                $query->whereNull('assigned_vendor_id');
            } else {
                $query->where('assigned_vendor_id', $vendorId);
            }
        }

        if ($capacity = $request->input('capacity_liters')) {
            $query->where('capacity_liters', (float) $capacity);
        }
    }
}
