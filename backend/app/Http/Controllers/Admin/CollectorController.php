<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CollectionEvent;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CollectorController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function index(Request $request): View
    {
        $query = User::where('role', User::ROLE_COLLECTOR)
            ->withCount('collectionEvents')
            ->withSum('collectionEvents', 'volume_liters');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('collector_id_number', 'like', "%{$search}%")
                    ->orWhere('assigned_area', 'like', "%{$search}%")
                    ->orWhere('vehicle_details', 'like', "%{$search}%");
            });
        }

        if ($area = trim((string) $request->input('assigned_area'))) {
            $query->where('assigned_area', $area);
        }

        if (($status = $request->input('status')) !== null && $status !== '') {
            $query->where('is_active', $status === 'active');
        }

        $collectors = $query->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $areaZones = $this->availableAreas();

        $summary = [
            'total' => User::where('role', User::ROLE_COLLECTOR)->count(),
            'active' => User::where('role', User::ROLE_COLLECTOR)->where('is_active', true)->count(),
            'areas_count' => User::where('role', User::ROLE_COLLECTOR)
                ->whereNotNull('assigned_area')
                ->where('assigned_area', '!=', '')
                ->distinct('assigned_area')
                ->count('assigned_area'),
            'total_pickups' => CollectionEvent::whereDoesntHave('supersededBy')->count(),
        ];

        return view('admin.collectors.index', compact('collectors', 'areaZones', 'summary'));
    }

    public function create(): View
    {
        return view('admin.collectors.form', [
            'collector' => new User(['is_active' => true]),
            'isEdit' => false,
            'areaZones' => $this->availableAreas(),
            'profileStats' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'collector_id_number' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone', $this->phoneValidationRule()],
            'assigned_area' => ['nullable', 'string', 'max:120'],
            'vehicle_details' => ['nullable', 'string', 'max:140'],
            'password' => ['required', 'string', 'min:8'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $collector = User::create([
            'name' => trim($validated['name']),
            'collector_id_number' => isset($validated['collector_id_number']) ? trim($validated['collector_id_number']) ?: null : null,
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'assigned_area' => isset($validated['assigned_area']) ? trim($validated['assigned_area']) ?: null : null,
            'vehicle_details' => isset($validated['vehicle_details']) ? trim($validated['vehicle_details']) ?: null : null,
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_COLLECTOR,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'collector_created',
            entityType: 'user',
            entityId: $collector->id,
            metadata: [
                'name' => $collector->name,
                'phone' => $collector->phone,
                'assigned_area' => $collector->assigned_area,
            ],
            ipAddress: $request->ip()
        );

        return redirect()->route('admin.collectors.index')
            ->with('success', "Collector {$collector->name} created.");
    }

    public function edit(User $collector): View
    {
        abort_unless($collector->isCollector(), 404);

        $effectiveEvents = CollectionEvent::where('collector_id', $collector->id)
            ->whereDoesntHave('supersededBy');

        $totalLiters = (float) (clone $effectiveEvents)->sum('volume_liters');
        $totalKg = (float) (clone $effectiveEvents)
            ->selectRaw('COALESCE(SUM(COALESCE(volume_kg, volume_liters * density_used)), 0) as total_kg')
            ->value('total_kg');

        $profileStats = [
            'pickups_count' => (clone $effectiveEvents)->count(),
            'total_liters' => $totalLiters,
            'total_kg' => round($totalKg, 1),
            'flagged_count' => (clone $effectiveEvents)->where(function ($q) {
                $q->where('gps_mismatch_flag', true)
                    ->orWhere('container_mismatch_flag', true)
                    ->orWhere('container_overload_flag', true)
                    ->orWhere('inactive_container_flag', true)
                    ->orWhere('scan_method', 'manual_fallback')
                    ->orWhere('volume_above_expected_flag', true);
            })->count(),
        ];

        return view('admin.collectors.form', [
            'collector' => $collector,
            'isEdit' => true,
            'areaZones' => $this->availableAreas(),
            'profileStats' => $profileStats,
        ]);
    }

    public function update(Request $request, User $collector): RedirectResponse
    {
        abort_unless($collector->isCollector(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'collector_id_number' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($collector->id)],
            'phone' => ['required', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($collector->id), $this->phoneValidationRule()],
            'assigned_area' => ['nullable', 'string', 'max:120'],
            'vehicle_details' => ['nullable', 'string', 'max:140'],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['required', 'boolean'],
        ]);

        $auditFields = ['name', 'collector_id_number', 'email', 'phone', 'assigned_area', 'vehicle_details', 'is_active'];
        $before = $collector->only($auditFields);

        $updateData = [
            'name' => trim($validated['name']),
            'collector_id_number' => isset($validated['collector_id_number']) ? trim($validated['collector_id_number']) ?: null : null,
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'assigned_area' => isset($validated['assigned_area']) ? trim($validated['assigned_area']) ?: null : null,
            'vehicle_details' => isset($validated['vehicle_details']) ? trim($validated['vehicle_details']) ?: null : null,
            'is_active' => (bool) $validated['is_active'],
        ];

        $passwordChanged = ! empty($validated['password']);
        if ($passwordChanged) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $collector->update($updateData);

        if (! $collector->is_active) {
            $collector->tokens()->delete();
        }

        $changes = $this->auditService->computeDiff($before, $collector->fresh()->only($auditFields));
        if ($passwordChanged) {
            $changes['password'] = ['old' => '***', 'new' => '*** (reset)'];
        }

        $this->auditService->log(
            actorUserId: $request->user()->id,
            action: 'collector_updated',
            entityType: 'user',
            entityId: $collector->id,
            metadata: [
                'is_active' => $collector->is_active,
                'assigned_area' => $collector->assigned_area,
                'changes' => $changes,
            ],
            ipAddress: $request->ip()
        );

        return redirect()->route('admin.collectors.index')
            ->with('success', "Collector {$collector->name} updated.");
    }

    private function phoneValidationRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $raw = trim((string) $value);
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (! preg_match('/^\+?[0-9\s\-]{7,30}$/', $raw) || strlen($digits) < 7 || strlen($digits) > 20) {
                $fail('Enter a valid phone number containing 7 to 20 digits (e.g. +233 24 000 0000).');
            }
        };
    }

    private function availableAreas()
    {
        return Vendor::query()
            ->whereNotNull('area_zone')
            ->where('area_zone', '!=', '')
            ->pluck('area_zone')
            ->merge(
                User::where('role', User::ROLE_COLLECTOR)
                    ->whereNotNull('assigned_area')
                    ->where('assigned_area', '!=', '')
                    ->pluck('assigned_area')
            )
            ->unique()
            ->sort()
            ->values();
    }
}
