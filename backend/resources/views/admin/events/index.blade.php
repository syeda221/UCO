@extends('layouts.admin')

@section('title', 'Collection Events')
@section('heading', 'Collection Events')

@section('content')
    <!-- Stitch KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Verified Pickups" :value="$summary['effective_count']">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Effective Volume" :value="number_format($summary['total_liters'], 1) . ' L'" :sub="'~' . number_format($summary['total_kg'], 0) . ' kg net'" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Vendor Payouts" :value="number_format($summary['total_payout'], 2)" sub="Total recorded payments">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Review Flags" :value="$summary['flagged_count']" :alert="$summary['flagged_count'] > 0" sub="GPS, QR fallback or volume">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <!-- Search & Full Scope Filters -->
    <form method="GET" action="{{ route('admin.events.index') }}" class="bg-white rounded-[22px] p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="grid grid-cols-1 md:grid-cols-6 gap-3">
            <div class="relative md:col-span-2">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="UUID, vendor, QR..."
                       class="w-full pl-10 pr-4 py-2 rounded-full bg-[#F5F5F3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
            </div>

            <select name="vendor_id" class="px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
                <option value="">All Vendors</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected((string) request('vendor_id') === (string) $v->id)>{{ $v->vendor_code }} — {{ $v->name }}</option>
                @endforeach
            </select>

            <select name="collector_id" class="px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
                <option value="">All Collectors</option>
                @foreach($collectors as $c)
                    <option value="{{ $c->id }}" @selected((string) request('collector_id') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>

            <select name="device" class="px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
                <option value="">All Testing Devices</option>
                @foreach(\App\Models\CollectionEvent::DEVICE_TYPES as $dev)
                    <option value="{{ $dev }}" @selected(request('device') === $dev)>{{ ucwords(str_replace('_', ' ', $dev)) }}</option>
                @endforeach
            </select>

            <select name="flag" class="px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
                <option value="">All Flags</option>
                <option value="gps_mismatch" @selected(request('flag') === 'gps_mismatch')>GPS Mismatch (200m+)</option>
                <option value="above_expected" @selected(request('flag') === 'above_expected')>Above Expected Volume</option>
                <option value="manual_fallback" @selected(request('flag') === 'manual_fallback')>Manual QR Fallback</option>
                <option value="container_mismatch" @selected(request('flag') === 'container_mismatch')>Container Mismatch</option>
                <option value="mock_gps" @selected(request('flag') === 'mock_gps')>Mock GPS Detected</option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2 text-xs text-[#7A7D78]">
                <span class="font-semibold">From:</span>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="px-3 py-1.5 rounded-full bg-[#F5F5F3] text-xs text-[#141513]">
            </div>
            <div class="flex items-center gap-2 text-xs text-[#7A7D78]">
                <span class="font-semibold">To:</span>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="px-3 py-1.5 rounded-full bg-[#F5F5F3] text-xs text-[#141513]">
            </div>
            <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95">
                <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                <span>Apply Filters</span>
            </button>
            @if(request()->hasAny(['search', 'vendor_id', 'collector_id', 'device', 'flag', 'date_from', 'date_to']))
                <a href="{{ route('admin.events.index') }}" class="text-xs font-bold text-[#5D5F5B] underline">Reset</a>
            @endif
        </div>
    </form>

    <x-admin.panel>
        @if($events->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No collection events recorded yet. Events synced from the Collector App will appear here.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl">ID / UUID</th>
                            <th class="py-3 px-3">Collected At</th>
                            <th class="py-3 px-3">Collector</th>
                            <th class="py-3 px-3">Vendor</th>
                            <th class="py-3 px-3">Container QR</th>
                            <th class="py-3 px-3">Volume (L / kg)</th>
                            <th class="py-3 px-3">FFA / Device</th>
                            <th class="py-3 px-3">Payment</th>
                            <th class="py-3 px-3">Flags &amp; Status</th>
                            <th class="py-3 px-3 rounded-r-xl text-right">Inspect</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($events as $evt)
                            <tr class="hover:bg-[#F5F5F3]/60 transition {{ $evt->supersededBy ? 'opacity-60 bg-[#F9F9F7]' : '' }}">
                                <td class="py-3.5 px-3">
                                    <div class="font-mono text-xs font-bold">#{{ $evt->id }}</div>
                                    <div class="font-mono text-[10px] text-[#7A7D78]">{{ \Illuminate\Support\Str::limit($evt->client_event_uuid, 12) }}</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">{{ $evt->collected_at?->format('d M Y, H:i') }}</td>
                                <td class="py-3.5 px-3 text-xs font-semibold">{{ $evt->collector?->name }}</td>
                                <td class="py-3.5 px-3">
                                    <div class="font-bold text-xs text-[#141513]">{{ $evt->vendor?->name }}</div>
                                    <div class="text-[11px] text-[#7A7D78]">{{ $evt->vendor?->vendor_code }}</div>
                                </td>
                                <td class="py-3.5 px-3 font-mono text-xs">
                                    <span class="px-2 py-1 rounded-lg bg-[#F5F5F3] font-semibold">{{ $evt->container?->qr_code }}</span>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="font-bold text-[#141513]">{{ number_format($evt->volume_liters, 1) }} L</div>
                                    <div class="text-[11px] text-[#7A7D78]">~{{ number_format($evt->computedKg(), 1) }} kg</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    {{ $evt->field_ffa_percent !== null ? $evt->field_ffa_percent . '%' : 'N/A' }}
                                    <div class="text-[11px] text-[#7A7D78]">{{ str_replace('_', ' ', $evt->field_device_type) }}</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    <div class="font-semibold">{{ number_format($evt->payment_amount, 2) }}</div>
                                    <div class="text-[11px] text-[#7A7D78] uppercase">{{ $evt->payment_method }}</div>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex flex-wrap gap-1">
                                        @if($evt->supersededBy)
                                            <x-admin.badge tone="neutral">Superseded</x-admin.badge>
                                        @elseif($evt->supersedes_event_id)
                                            <x-admin.badge tone="dark">Correction</x-admin.badge>
                                        @endif
                                        @if($evt->gps_mismatch_flag)
                                            <x-admin.badge tone="amber">GPS {{ number_format($evt->gps_distance_meters ?? 0, 0) }}m</x-admin.badge>
                                        @endif
                                        @if($evt->volume_above_expected_flag)
                                            <x-admin.badge tone="amber">Over Expected</x-admin.badge>
                                        @endif
                                        @if($evt->scan_method === 'manual_fallback')
                                            <x-admin.badge tone="orange">QR Fallback</x-admin.badge>
                                        @endif
                                        @if($evt->container_mismatch_flag)
                                            <x-admin.badge tone="red">Container Mismatch</x-admin.badge>
                                        @endif
                                        @if($evt->gps_is_mocked)
                                            <x-admin.badge tone="red">Mock GPS</x-admin.badge>
                                        @endif
                                        @if(!$evt->supersededBy && !$evt->gps_mismatch_flag && !$evt->volume_above_expected_flag && !$evt->container_mismatch_flag && !$evt->gps_is_mocked && $evt->scan_method === 'qr_scan')
                                            <x-admin.badge tone="volt" :dot="true">Verified</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.events.show', $evt) }}"
                                       class="inline-flex items-center px-3 py-1.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                                        Inspect ({{ $evt->photos->count() }})
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $events->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
