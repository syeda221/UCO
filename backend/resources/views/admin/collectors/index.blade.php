@extends('layouts.admin')

@section('title', 'Collectors Management')
@section('heading', 'Collectors')

@section('header_actions')
    <a href="{{ route('admin.collectors.create') }}"
       class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold flex items-center gap-2 shadow-sm hover:brightness-95 transition">
        <span class="w-5 h-5 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center">
            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
        </span>
        <span>Add Collector</span>
    </a>
@endsection

@section('content')
    <!-- Stitch Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Total Collectors" :value="$summary['total'] ?? $collectors->total()">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Active in App" :value="$summary['active'] ?? 0" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Assigned Routes" :value="$summary['areas_count'] ?? 0">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Pickups Logged" :value="$summary['total_pickups'] ?? 0">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <!-- Search & Filters -->
    <form method="GET" action="{{ route('admin.collectors.index') }}" class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap gap-2.5 sm:gap-3 items-center shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="relative w-full sm:col-span-2 lg:flex-1 lg:min-w-[220px]">
            <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name, phone, email, ID, area, vehicle..."
                   class="w-full pl-10 pr-4 py-2 rounded-full bg-[#F5F5F3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
        </div>

        @if($areaZones->isNotEmpty())
            <select name="assigned_area" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
                <option value="">All Assigned Areas</option>
                @foreach($areaZones as $zone)
                    <option value="{{ $zone }}" @selected(request('assigned_area') === $zone)>{{ $zone }}</option>
                @endforeach
            </select>
        @endif

        <select name="status" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
            <option value="">All Statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active Only</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Deactivated Only</option>
        </select>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-1 justify-end">
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 flex-1 sm:flex-none">
                <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                <span>Filter</span>
            </button>
            @if(request()->hasAny(['search', 'assigned_area', 'status']))
                <a href="{{ route('admin.collectors.index') }}" class="text-xs font-bold text-[#5D5F5B] underline px-2">Reset</a>
            @endif
        </div>
    </form>

    <!-- Collectors Directory -->
    <x-admin.panel>
        @if($collectors->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No collectors created yet. Click "+ Add Collector" above to create a field collector account.
            </div>
        @else
            <div class="md:hidden space-y-3">
                @foreach($collectors as $col)
                    @php $liters = (float) ($col->collection_events_sum_volume_liters ?? 0); @endphp
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-[#1A1C19] text-[#B6F500] font-display font-bold text-xs flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($col->name, 0, 2)) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="font-display font-bold text-base text-[#141513] truncate">{{ $col->name }}</div>
                                    <div class="text-[11px] font-mono text-[#7A7D78]">{{ $col->collector_id_number ?: 'ID Not Set' }}</div>
                                </div>
                            </div>
                            <div class="shrink-0">
                                @if($col->is_active)
                                    <x-admin.badge tone="volt" :dot="true">Active</x-admin.badge>
                                @else
                                    <x-admin.badge tone="red">Deactivated</x-admin.badge>
                                @endif
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 text-xs bg-white rounded-xl p-3 border border-[#EBECE8]">
                            <div class="min-w-0">
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Contact</div>
                                <div class="font-semibold text-[#141513] truncate">{{ $col->phone }}</div>
                                <div class="text-[11px] text-[#7A7D78] truncate">{{ $col->email }}</div>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Route &amp; Vehicle</div>
                                <div class="font-semibold text-[#141513] truncate">{{ $col->assigned_area ?: 'No area assigned' }}</div>
                                <div class="text-[11px] text-[#7A7D78] truncate">{{ $col->vehicle_details ?: 'No vehicle' }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Pickups</div>
                                <div class="font-bold text-[#141513]">{{ $col->collection_events_count }} ({{ number_format($liters, 1) }} L)</div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Last Sync</div>
                                <div class="font-semibold text-[#141513]">{{ $col->last_synced_at ? $col->last_synced_at->diffForHumans() : 'Never' }}</div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 text-xs font-bold">
                            <a href="{{ route('admin.collectors.edit', $col) }}"
                               class="flex-1 text-center px-3 py-2 rounded-full bg-[#1A1C19] text-white hover:bg-[#B6F500] hover:text-[#141513] transition">
                                Edit Account
                            </a>
                            <a href="{{ route('admin.events.index', ['collector_id' => $col->id]) }}"
                               class="flex-1 text-center px-3 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] hover:bg-[#E6E7E3] transition">
                                View Pickups
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl">Collector &amp; ID</th>
                            <th class="py-3 px-3">Contact Info</th>
                            <th class="py-3 px-3">Assigned Area &amp; Vehicle</th>
                            <th class="py-3 px-3">Pickups &amp; Volume</th>
                            <th class="py-3 px-3">App Access &amp; Sync</th>
                            <th class="py-3 px-3 rounded-r-xl text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($collectors as $col)
                            @php $liters = (float) ($col->collection_events_sum_volume_liters ?? 0); @endphp
                            <tr class="hover:bg-[#F5F5F3]/60 transition">
                                <td class="py-3.5 px-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-[#1A1C19] text-[#B6F500] font-display font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ strtoupper(substr($col->name, 0, 2)) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-[#141513]">{{ $col->name }}</div>
                                            <div class="text-[11px] font-mono text-[#7A7D78]">
                                                {{ $col->collector_id_number ?: 'ID Not Set' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    <div class="font-semibold text-[#141513]">{{ $col->phone }}</div>
                                    <div class="text-[#7A7D78]">{{ $col->email }}</div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    @if($col->assigned_area)
                                        <x-admin.badge tone="volt-soft">{{ $col->assigned_area }}</x-admin.badge>
                                    @else
                                        <span class="text-[#7A7D78]">No area assigned</span>
                                    @endif
                                    <div class="text-[11px] text-[#7A7D78] mt-1">
                                        {{ $col->vehicle_details ?: 'No vehicle details' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    <div class="font-bold text-[#141513]">{{ $col->collection_events_count }} pickups</div>
                                    <div class="text-[11px] text-[#7A7D78]">
                                        {{ number_format($liters, 1) }} L (~{{ number_format($liters * 0.92, 0) }} kg)
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-xs">
                                    @if($col->is_active)
                                        <x-admin.badge tone="volt" :dot="true">Active</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="red">Deactivated</x-admin.badge>
                                    @endif
                                    <div class="text-[11px] text-[#7A7D78] mt-1">
                                        Sync: {{ $col->last_synced_at ? $col->last_synced_at->diffForHumans() : 'Never' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-2 text-xs font-bold">
                                        <a href="{{ route('admin.collectors.edit', $col) }}"
                                           class="px-3 py-1.5 rounded-full bg-[#1A1C19] text-white hover:bg-[#B6F500] hover:text-[#141513] transition">
                                            Edit
                                        </a>
                                        <a href="{{ route('admin.events.index', ['collector_id' => $col->id]) }}"
                                           class="px-3 py-1.5 rounded-full bg-[#F5F5F3] text-[#141513] hover:bg-[#E6E7E3] transition">
                                            Pickups
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $collectors->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
