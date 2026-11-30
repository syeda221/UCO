<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AuditLog::with('actor:id,name,role');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('entity_type', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('actor', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));
                if (ctype_digit($search)) {
                    $q->orWhere('entity_id', (int) $search);
                }
            });
        }

        if ($action = trim((string) $request->input('action'))) {
            $query->where('action', $action);
        }

        if ($entityType = trim((string) $request->input('entity_type'))) {
            $query->where('entity_type', $entityType);
        }

        if ($actorId = $request->input('actor_user_id')) {
            $query->where('actor_user_id', $actorId);
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $logs = $query->orderByDesc('id')->paginate(30)->withQueryString();

        $summary = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', today())->count(),
            'corrections' => AuditLog::where('action', 'collection_corrected')->count(),
            'security' => AuditLog::whereIn('action', ['collector_login', 'collector_updated'])->count(),
        ];

        $actions = AuditLog::query()->distinct()->orderBy('action')->pluck('action');
        $entityTypes = AuditLog::query()->distinct()->orderBy('entity_type')->pluck('entity_type');
        $actors = User::orderBy('name')->get(['id', 'name', 'role']);
        $collectorIds = $actors->where('role', User::ROLE_COLLECTOR)->pluck('id')->all();

        return view('admin.audit-logs.index', compact(
            'logs',
            'summary',
            'actions',
            'entityTypes',
            'actors',
            'collectorIds'
        ));
    }
}
