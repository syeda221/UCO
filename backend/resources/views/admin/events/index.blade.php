@extends('layouts.admin')

@section('title', 'Collection Events')
@section('heading', 'Collection Events')

@section('header_actions')
    <a href="{{ route('admin.events.export', request()->only(['search', 'vendor_id', 'collector_id', 'device', 'flag', 'date_from', 'date_to', 'sort', 'dir'])) }}"
       class="px-4 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold flex items-center gap-2 hover:opacity-90 transition">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
        </svg>
        <span>Export CSV</span>
    </a>
@endsection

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

    <!-- Search & Balanced Full Scope Filters -->
    @php
        $hasAdvancedEventFilter = request()->hasAny(['vendor_id', 'collector_id', 'device', 'flag', 'date_from', 'date_to']);
    @endphp
    <form method="GET" action="{{ route('admin.events.index') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="flex flex-wrap gap-2.5 sm:gap-3 items-center">
            <div class="relative w-full sm:flex-1 sm:min-w-[220px]">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search event ID, UUID, vendor name/code, collector, or QR..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-full bg-[#F5F5F3] border border-transparent focus:border-[#B6F500] focus:bg-white text-xs focus:outline-none transition">
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end shrink-0">
                <button type="button"
                        onclick="document.getElementById('event-filters-grid').classList.toggle('hidden'); document.getElementById('event-filters-grid').classList.toggle('grid');"
                        class="md:hidden inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold border border-[#E6E7E3]">
                    <span>{{ $hasAdvancedEventFilter ? 'Filters (Active)' : 'More Filters' }}</span>
                </button>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 transition">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                        <span>Apply Filters</span>
                    </button>
                    @if(request()->hasAny(['search', 'vendor_id', 'collector_id', 'device', 'flag', 'date_from', 'date_to']))
                        <a href="{{ route('admin.events.index') }}" class="px-2.5 py-2 text-xs font-bold text-[#5D5F5B] hover:text-[#141513] underline">Reset</a>
                    @endif
                </div>
            </div>
        </div>

        <div id="event-filters-grid" class="{{ $hasAdvancedEventFilter ? 'grid' : 'hidden md:grid' }} grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2.5 border-t border-[#F0F1EE]">
            <select name="vendor_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Vendors</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected((string) request('vendor_id') === (string) $v->id)>{{ $v->vendor_code }} — {{ $v->name }}</option>
                @endforeach
            </select>

            <select name="collector_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Collectors</option>
                @foreach($collectors as $c)
                    <option value="{{ $c->id }}" @selected((string) request('collector_id') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>

            <select name="device" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Devices</option>
                @foreach(\App\Models\CollectionEvent::DEVICE_TYPES as $dev)
                    <option value="{{ $dev }}" @selected(request('device') === $dev)>{{ ucwords(str_replace('_', ' ', $dev)) }}</option>
                @endforeach
            </select>

            <select name="flag" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Flags &amp; Confirmations</option>
                <option value="disputed" @selected(request('flag') === 'disputed')>Vendor Disputed</option>
                <option value="confirmed" @selected(request('flag') === 'confirmed')>Vendor Confirmed</option>
                <option value="pending_confirm" @selected(request('flag') === 'pending_confirm')>Awaiting Vendor Reply</option>
                <option value="gps_mismatch" @selected(request('flag') === 'gps_mismatch')>GPS Mismatch</option>
                <option value="gps_low_accuracy" @selected(request('flag') === 'gps_low_accuracy')>Low GPS Accuracy (&gt;100m)</option>
                <option value="weighbridge_mismatch" @selected(request('flag') === 'weighbridge_mismatch')>Weighbridge Mismatch (&gt;5%)</option>
                <option value="inactive_vendor" @selected(request('flag') === 'inactive_vendor')>Inactive Vendor (Offline)</option>
                <option value="above_expected" @selected(request('flag') === 'above_expected')>Above Expected Volume</option>
                <option value="manual_fallback" @selected(request('flag') === 'manual_fallback')>Manual QR Fallback</option>
                <option value="container_mismatch" @selected(request('flag') === 'container_mismatch')>Container Mismatch</option>
                <option value="container_overload" @selected(request('flag') === 'container_overload')>Over Container Capacity</option>
                <option value="inactive_container" @selected(request('flag') === 'inactive_container')>Damaged / Retired QR</option>
                <option value="mock_gps" @selected(request('flag') === 'mock_gps')>Mock GPS Detected</option>
            </select>
            @if(request('sort'))
                <input type="hidden" name="sort" value="{{ request('sort') }}">
                <input type="hidden" name="dir" value="{{ request('dir', 'desc') }}">
            @endif

            <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70">
                <span class="text-[11px] font-semibold text-[#7A7D78] shrink-0">From</span>
                <input type="date" name="date_from" value="{{ request('date_from') }}"
                       class="w-full bg-transparent text-xs text-[#141513] focus:outline-none min-w-0">
            </div>

            <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70">
                <span class="text-[11px] font-semibold text-[#7A7D78] shrink-0">To</span>
                <input type="date" name="date_to" value="{{ request('date_to') }}"
                       class="w-full bg-transparent text-xs text-[#141513] focus:outline-none min-w-0">
            </div>
        </div>
    </form>

    <x-admin.panel>
        @if($events->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No collection events recorded yet. Events synced from the Collector App will appear here.
            </div>
        @else
            @php
                $currentSort = request('sort', 'collected_at');
                $currentDir = strtolower((string) request('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
                $nextTimeDir = ($currentSort === 'collected_at' && $currentDir === 'desc') ? 'asc' : 'desc';
                $nextVolDir = ($currentSort === 'volume_liters' && $currentDir === 'desc') ? 'asc' : 'desc';
            @endphp

            <div class="md:hidden space-y-3">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-[#F0F1EE]">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#7A7D78]">Sort By</span>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.events.index', array_merge(request()->query(), ['sort' => 'collected_at', 'dir' => $nextTimeDir])) }}"
                           class="px-3 py-1 rounded-full text-xs font-bold {{ $currentSort === 'collected_at' ? 'bg-[#1A1C19] text-[#B6F500]' : 'bg-[#F5F5F3] text-[#141513]' }}">
                            Date {{ $currentSort === 'collected_at' ? ($currentDir === 'asc' ? '▲' : '▼') : '' }}
                        </a>
                        <a href="{{ route('admin.events.index', array_merge(request()->query(), ['sort' => 'volume_liters', 'dir' => $nextVolDir])) }}"
                           class="px-3 py-1 rounded-full text-xs font-bold {{ $currentSort === 'volume_liters' ? 'bg-[#1A1C19] text-[#B6F500]' : 'bg-[#F5F5F3] text-[#141513]' }}">
                            Volume {{ $currentSort === 'volume_liters' ? ($currentDir === 'asc' ? '▲' : '▼') : '' }}
                        </a>
                    </div>
                </div>

                @foreach($events as $evt)
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-3 {{ $evt->supersededBy ? 'opacity-65' : '' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-bold text-[#141513]">#{{ $evt->id }}</span>
                                    <span class="font-mono text-[10px] text-[#7A7D78] bg-white px-1.5 py-0.5 rounded border border-[#E6E7E3]">{{ substr($evt->client_event_uuid, 0, 8) }}</span>
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-[#1A1C19] text-[#B6F500]">{{ $evt->container?->qr_code }}</span>
                                </div>
                                <div class="font-display font-bold text-sm text-[#141513] mt-1 truncate">{{ $evt->vendor?->name }}</div>
                                <div class="text-[11px] text-[#7A7D78]">
                                    {{ $evt->collector?->name ?? 'Collector' }} &bull; {{ $evt->collected_at?->format('d M Y, H:i') }}
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs bg-white rounded-xl p-2.5 border border-[#EBECE8]">
                            <div>
                                <div class="text-[10px] uppercase font-bold text-[#7A7D78]">Volume</div>
                                <div class="font-bold text-[#141513]">{{ number_format($evt->volume_liters, 1) }} L</div>
                                <div class="text-[10px] text-[#7A7D78]">~{{ number_format($evt->computedKg(), 1) }} kg</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase font-bold text-[#7A7D78]">FFA / Test</div>
                                <div class="font-bold text-[#141513]">{{ $evt->field_ffa_percent !== null ? $evt->field_ffa_percent . '%' : 'N/A' }}</div>
                                <div class="text-[10px] text-[#7A7D78] truncate">{{ str_replace('_', ' ', $evt->field_device_type) }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase font-bold text-[#7A7D78]">Payout</div>
                                <div class="font-bold text-[#141513]">{{ number_format($evt->payment_amount, 2) }}</div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">{{ $evt->payment_method }}</div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($evt->supersededBy)
                                <x-admin.badge tone="neutral">Superseded</x-admin.badge>
                            @elseif($evt->supersedes_event_id)
                                <x-admin.badge tone="dark">Correction</x-admin.badge>
                            @endif
                            @if($evt->gps_mismatch_flag)
                                <x-admin.badge tone="amber">GPS {{ number_format($evt->gps_distance_meters ?? 0, 0) }}m</x-admin.badge>
                            @endif
                            @if($evt->weighbridge_mismatch_flag)
                                <x-admin.badge tone="red">Weighbridge &gt;5%</x-admin.badge>
                            @endif
                            @if($evt->volume_above_expected_flag)
                                <x-admin.badge tone="amber">Over Expected</x-admin.badge>
                            @endif
                            @if($evt->confirmation?->status === 'disputed')
                                <x-admin.badge tone="red" :dot="true">Disputed</x-admin.badge>
                            @elseif($evt->confirmation?->status === 'confirmed')
                                <x-admin.badge tone="volt-soft" :dot="true">Confirmed</x-admin.badge>
                            @elseif($evt->confirmation?->status === 'pending')
                                <x-admin.badge tone="neutral">Awaiting Reply</x-admin.badge>
                            @endif
                        </div>

                        <a href="{{ route('admin.events.show', $evt) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                            <span>Inspect Full Record &amp; Photos ({{ $evt->photos->count() }})</span>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl whitespace-nowrap">
                                <a href="{{ route('admin.events.index', array_merge(request()->query(), ['sort' => 'collected_at', 'dir' => $nextTimeDir])) }}"
                                   class="inline-flex items-center gap-1 hover:text-[#141513]">
                                    <span>Event &amp; Time</span>
                                    <span>{{ $currentSort === 'collected_at' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                                </a>
                            </th>
                            <th class="py-3 px-3 whitespace-nowrap">Vendor</th>
                            <th class="py-3 px-3 whitespace-nowrap">Collector</th>
                            <th class="py-3 px-3 whitespace-nowrap">Container QR</th>
                            <th class="py-3 px-3 whitespace-nowrap">
                                <a href="{{ route('admin.events.index', array_merge(request()->query(), ['sort' => 'volume_liters', 'dir' => $nextVolDir])) }}"
                                   class="inline-flex items-center gap-1 hover:text-[#141513]">
                                    <span>Volume</span>
                                    <span>{{ $currentSort === 'volume_liters' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                                </a>
                            </th>
                            <th class="py-3 px-3 whitespace-nowrap">FFA / Device</th>
                            <th class="py-3 px-3 whitespace-nowrap">Payment</th>
                            <th class="py-3 px-3 whitespace-nowrap">Flags &amp; Confirm</th>
                            <th class="py-3 px-3 rounded-r-xl text-right whitespace-nowrap">Inspect</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($events as $evt)
                            <tr class="hover:bg-[#F5F5F3]/60 transition align-middle {{ $evt->supersededBy ? 'opacity-60 bg-[#F9F9F7]' : '' }}">
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono text-xs font-bold text-[#141513]">#{{ $evt->id }}</span>
                                        <span class="font-mono text-[10px] text-[#7A7D78] bg-[#F5F5F3] px-1.5 py-0.5 rounded-md"
                                              title="{{ $evt->client_event_uuid }}">
                                            {{ substr($evt->client_event_uuid, 0, 8) }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-[#5D5F5B] mt-1">
                                        {{ $evt->collected_at?->format('d M Y, H:i') }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <div class="font-bold text-xs text-[#141513]">{{ $evt->vendor?->name }}</div>
                                    <div class="text-[11px] font-mono text-[#7A7D78]">{{ $evt->vendor?->vendor_code }}</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-semibold text-[#141513]">{{ $evt->collector?->name }}</div>
                                    @if($evt->collector?->assigned_area)
                                        <div class="text-[11px] text-[#7A7D78]">{{ $evt->collector->assigned_area }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 font-mono text-xs whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-1 rounded-lg bg-[#F5F5F3] border border-[#E6E7E3] font-bold text-[#141513]">
                                        {{ $evt->container?->qr_code }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <div class="font-bold text-[#141513]">{{ number_format($evt->volume_liters, 1) }} L</div>
                                    <div class="text-[11px] text-[#7A7D78]">~{{ number_format($evt->computedKg(), 1) }} kg</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-semibold text-[#141513]">
                                        {{ $evt->field_ffa_percent !== null ? $evt->field_ffa_percent . '% FFA' : 'N/A' }}
                                    </div>
                                    <div class="text-[11px] text-[#7A7D78] capitalize">{{ str_replace('_', ' ', $evt->field_device_type) }}</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-bold text-[#141513]">{{ number_format($evt->payment_amount, 2) }}</div>
                                    <div class="text-[10px] font-bold text-[#7A7D78] uppercase">{{ $evt->payment_method }}</div>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if($evt->supersededBy)
                                            <x-admin.badge tone="neutral">Superseded</x-admin.badge>
                                        @elseif($evt->supersedes_event_id)
                                            <x-admin.badge tone="dark">Correction</x-admin.badge>
                                        @endif
                                        @if($evt->gps_mismatch_flag)
                                            <x-admin.badge tone="amber">GPS {{ number_format($evt->gps_distance_meters ?? 0, 0) }}m</x-admin.badge>
                                        @endif
                                        @if($evt->gps_low_accuracy_flag)
                                            <x-admin.badge tone="amber">Low GPS Acc.</x-admin.badge>
                                        @endif
                                        @if($evt->weighbridge_mismatch_flag)
                                            <x-admin.badge tone="red">Weighbridge &gt;5%</x-admin.badge>
                                        @endif
                                        @if($evt->inactive_vendor_flag)
                                            <x-admin.badge tone="red">Inactive Vendor</x-admin.badge>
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
                                        @if($evt->container_overload_flag)
                                            <x-admin.badge tone="amber">Over Capacity</x-admin.badge>
                                        @endif
                                        @if($evt->inactive_container_flag)
                                            <x-admin.badge tone="red">Damaged / Retired QR</x-admin.badge>
                                        @endif
                                        @if($evt->gps_is_mocked)
                                            <x-admin.badge tone="red">Mock GPS</x-admin.badge>
                                        @endif
                                        @if($evt->confirmation?->status === 'disputed')
                                            <x-admin.badge tone="red" :dot="true">Vendor Disputed</x-admin.badge>
                                        @elseif($evt->confirmation?->status === 'confirmed')
                                            <x-admin.badge tone="volt-soft" :dot="true">Vendor Confirmed</x-admin.badge>
                                        @elseif($evt->confirmation?->status === 'pending')
                                            <x-admin.badge tone="neutral">Awaiting Reply</x-admin.badge>
                                        @endif
                                        @if(!$evt->supersededBy && !$evt->gps_mismatch_flag && !$evt->gps_low_accuracy_flag && !$evt->weighbridge_mismatch_flag && !$evt->inactive_vendor_flag && !$evt->volume_above_expected_flag && !$evt->container_mismatch_flag && !$evt->container_overload_flag && !$evt->inactive_container_flag && !$evt->gps_is_mocked && $evt->scan_method === 'qr_scan' && $evt->confirmation?->status !== 'disputed')
                                            <x-admin.badge tone="volt" :dot="true">Verified</x-admin.badge>
                                        @endif
                                        @if($evt->handling_mode)
                                            <x-admin.badge tone="neutral" class="uppercase">{{ $evt->handling_mode }}</x-admin.badge>
                                        @endif
                                        @if($evt->receipt_channel && $evt->receipt_channel !== 'none')
                                            <x-admin.badge tone="neutral" class="uppercase">{{ $evt->receipt_channel }}</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.events.show', $evt) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                                        <span>Inspect</span>
                                        <span class="px-1.5 py-0.5 rounded-full bg-white/15 text-[10px]">{{ $evt->photos->count() }}</span>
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
