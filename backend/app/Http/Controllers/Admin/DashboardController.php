<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CollectionEvent;
use App\Models\Container;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorDocument;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        // Exclude superseded original events so corrected volumes are not double-counted.
        $effectiveEventsQuery = CollectionEvent::query()->whereDoesntHave('supersededBy');

        $totalLiters = (float) (clone $effectiveEventsQuery)->sum('volume_liters');
        $todayPickupsCount = (clone $effectiveEventsQuery)
            ->whereDate('collected_at', Carbon::today())
            ->count();

        $activeVendorsCount = Vendor::where('is_active', true)->count();
        $totalVendorsCount = Vendor::count();
        $tierCounts = Vendor::where('is_active', true)
            ->selectRaw('tier, COUNT(*) as total')
            ->groupBy('tier')
            ->pluck('total', 'tier')
            ->toArray();

        $expiringMous = Vendor::where('is_active', true)
            ->withExpiringMou(15)
            ->orderBy('mou_expiry_date')
            ->get();

        $expiringIsccs = Vendor::where('is_active', true)
            ->withExpiringIscc(15)
            ->orderBy('iscc_expiry_date')
            ->get();

        $expiringDocsCount = VendorDocument::where('status', 'expired')
            ->orWhere(function ($q) {
                $q->where('status', 'active')
                    ->whereNotNull('expiry_date')
                    ->whereDate('expiry_date', '<=', now()->addDays(15));
            })
            ->count();

        $flaggedCount = (clone $effectiveEventsQuery)
            ->where(function ($q) {
                $q->where('gps_mismatch_flag', true)
                    ->orWhere('gps_low_accuracy_flag', true)
                    ->orWhere('scan_method', 'manual_fallback')
                    ->orWhere('container_mismatch_flag', true)
                    ->orWhere('container_overload_flag', true)
                    ->orWhere('inactive_container_flag', true)
                    ->orWhere('inactive_vendor_flag', true)
                    ->orWhere('volume_above_expected_flag', true)
                    ->orWhere('weighbridge_mismatch_flag', true)
                    ->orWhere('gps_is_mocked', true)
                    ->orWhereHas('confirmation', fn ($cq) => $cq->where('status', 'disputed'));
            })
            ->count();

        $dailyChart = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $dayVolume = (float) (clone $effectiveEventsQuery)
                ->whereDate('collected_at', $day)
                ->sum('volume_liters');

            $dailyChart[] = [
                'label' => $day->format('D'),
                'date' => $day->format('d M'),
                'liters' => round($dayVolume, 1),
            ];
        }

        $collectorsHealth = User::where('role', User::ROLE_COLLECTOR)
            ->withCount('collectionEvents')
            ->orderByDesc('last_synced_at')
            ->get();

        $latestEvents = CollectionEvent::with([
            'vendor:id,vendor_code,name,tier',
            'collector:id,name',
            'container:id,qr_code',
            'photos:id,collection_event_id',
        ])
            ->orderByDesc('synced_at')
            ->limit(8)
            ->get();

        $activeContainersCount = Container::where('status', 'active')->count();

        return view('admin.dashboard', compact(
            'totalLiters',
            'todayPickupsCount',
            'activeVendorsCount',
            'totalVendorsCount',
            'tierCounts',
            'expiringMous',
            'expiringIsccs',
            'expiringDocsCount',
            'flaggedCount',
            'dailyChart',
            'collectorsHealth',
            'latestEvents',
            'activeContainersCount'
        ));
    }
}
