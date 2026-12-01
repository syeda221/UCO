@extends('layouts.admin')

@section('title', 'Daily Trips & Proportional Costs')
@section('heading', 'Daily Trips')

@section('content')
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Recorded Trips" :value="$summary['trips_count']" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Total Distance" :value="number_format($summary['total_distance'], 1) . ' km'" sub="Logged daily mileage">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Total Fuel Spend" :value="number_format($summary['total_fuel'], 2)" sub="Allocated by liters collected">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 22h12"/><path d="M4 9h10"/><path d="M14 22V4a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v18"/><path d="M14 13h2a2 2 0 0 1 2 2v2a2 2 0 0 0 2 2h0a2 2 0 0 0 2-2V9.83a2 2 0 0 0-.59-1.42L18 5"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Total Collector Pay" :value="number_format($summary['total_pay'], 2)" sub="Field logistics wages">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <form method="GET" action="{{ route('admin.trips.index') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap gap-2.5 sm:gap-3 items-center shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <select name="collector_id" class="w-full lg:w-auto px-4 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium">
            <option value="">All Collectors</option>
            @foreach($collectors as $c)
                <option value="{{ $c->id }}" @selected((string) request('collector_id') === (string) $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>

        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3]">
            <span class="text-[11px] font-semibold text-[#7A7D78]">From</span>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full bg-transparent text-xs focus:outline-none min-w-0">
        </div>

        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3]">
            <span class="text-[11px] font-semibold text-[#7A7D78]">To</span>
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full bg-transparent text-xs focus:outline-none min-w-0">
        </div>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-1 justify-end">
            <button type="submit" class="px-5 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 flex-1 sm:flex-none">Filter</button>
            @if(request()->hasAny(['collector_id', 'date_from', 'date_to']))
                <a href="{{ route('admin.trips.index') }}" class="text-xs font-bold text-[#5D5F5B] underline px-2">Reset</a>
            @endif
        </div>
    </form>

    <x-admin.panel>
        @if($trips->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No daily trips logged yet. Trips auto-create when collectors sync collections or log daily trip costs from the app.
            </div>
        @else
            <div class="md:hidden space-y-3">
                @foreach($trips as $trip)
                    @php
                        $liters = (float) ($trip->total_liters ?? 0);
                        $costPerLiter = $liters > 0 ? (($trip->fuel_trip_cost + $trip->collector_pay) / $liters) : 0;
                    @endphp
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-mono text-xs font-bold text-[#5D5F5B]">{{ $trip->trip_date?->format('d M Y') }}</div>
                                <div class="font-display font-bold text-base text-[#141513] truncate">{{ $trip->collector?->name ?? 'Unknown' }}</div>
                                @if($trip->collector?->assigned_area)
                                    <div class="text-[11px] text-[#7A7D78]">{{ $trip->collector->assigned_area }}</div>
                                @endif
                            </div>
                            <div class="text-right shrink-0">
                                @if($liters > 0)
                                    <span class="px-2.5 py-1 rounded-full bg-[#B6F500]/45 font-mono text-xs font-bold text-[#141513]">
                                        {{ number_format($costPerLiter, 2) }}/L
                                    </span>
                                @else
                                    <span class="text-xs text-[#7A7D78]">&mdash;</span>
                                @endif
                                <div class="text-[11px] text-[#5D5F5B] mt-1">{{ $trip->effective_events_count }} pickups &bull; {{ number_format($liters, 1) }} L</div>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.trips.update', $trip) }}" class="space-y-2.5 pt-2 border-t border-[#EBECE8]">
                            @csrf
                            @method('PUT')
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-[#7A7D78] mb-1">Dist (km)</label>
                                    <input type="number" step="0.1" min="0" name="total_distance_km" value="{{ $trip->total_distance_km }}"
                                           class="w-full px-2.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-[#7A7D78] mb-1">Fuel Cost</label>
                                    <input type="number" step="0.01" min="0" name="fuel_trip_cost" value="{{ $trip->fuel_trip_cost }}"
                                           class="w-full px-2.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-[#7A7D78] mb-1">Col. Pay</label>
                                    <input type="number" step="0.01" min="0" name="collector_pay" value="{{ $trip->collector_pay }}"
                                           class="w-full px-2.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                </div>
                            </div>
                            <button type="submit" class="w-full py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-90 cursor-pointer">
                                Save Trip Costs
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl">Trip Date</th>
                            <th class="py-3 px-3">Collector</th>
                            <th class="py-3 px-3">Pickups / Liters</th>
                            <th class="py-3 px-3">Distance (km)</th>
                            <th class="py-3 px-3">Fuel Cost</th>
                            <th class="py-3 px-3">Collector Pay</th>
                            <th class="py-3 px-3">Logistics / L</th>
                            <th class="py-3 px-3 rounded-r-xl text-right">Update Trip Costs</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($trips as $trip)
                            @php
                                $liters = (float) ($trip->total_liters ?? 0);
                                $costPerLiter = $liters > 0 ? (($trip->fuel_trip_cost + $trip->collector_pay) / $liters) : 0;
                            @endphp
                            <tr class="hover:bg-[#F5F5F3]/60 transition align-middle">
                                <td class="py-3.5 px-3 font-mono text-xs font-bold whitespace-nowrap">
                                    {{ $trip->trip_date?->format('d M Y') }}
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-bold text-[#141513]">{{ $trip->collector?->name ?? 'Unknown' }}</div>
                                    @if($trip->collector?->assigned_area)
                                        <div class="text-[11px] text-[#7A7D78]">{{ $trip->collector->assigned_area }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-bold text-[#141513]">{{ $trip->effective_events_count }} pickups</div>
                                    <div class="text-[11px] text-[#5D5F5B]">{{ number_format($liters, 1) }} L total</div>
                                </td>
                                <td class="py-3.5 px-3 font-mono text-xs whitespace-nowrap">{{ number_format($trip->total_distance_km, 1) }} km</td>
                                <td class="py-3.5 px-3 font-mono text-xs whitespace-nowrap">{{ number_format($trip->fuel_trip_cost, 2) }}</td>
                                <td class="py-3.5 px-3 font-mono text-xs whitespace-nowrap">{{ number_format($trip->collector_pay, 2) }}</td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    @if($liters > 0)
                                        <span class="px-2.5 py-1 rounded-full bg-[#B6F500]/35 font-mono font-bold text-[#141513]">
                                            {{ number_format($costPerLiter, 2) }}/L
                                        </span>
                                    @else
                                        <span class="text-[#7A7D78]">&mdash;</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 text-right">
                                    <form method="POST" action="{{ route('admin.trips.update', $trip) }}" class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @csrf
                                        @method('PUT')
                                        <input type="number" step="0.1" min="0" name="total_distance_km" value="{{ $trip->total_distance_km }}"
                                               title="Distance km" class="w-16 px-2 py-1 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono">
                                        <input type="number" step="0.01" min="0" name="fuel_trip_cost" value="{{ $trip->fuel_trip_cost }}"
                                               title="Fuel cost" class="w-20 px-2 py-1 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono">
                                        <input type="number" step="0.01" min="0" name="collector_pay" value="{{ $trip->collector_pay }}"
                                               title="Collector pay" class="w-20 px-2 py-1 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono">
                                        <button type="submit"
                                                class="px-3 py-1 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-90 cursor-pointer">
                                            Save
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $trips->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
